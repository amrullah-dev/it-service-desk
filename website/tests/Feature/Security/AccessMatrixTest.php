<?php

namespace Tests\Feature\Security;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Matriks akses antar-role untuk SEMUA route website dan REST API.
 *
 * Daftar route dibaca langsung dari router, bukan ditulis tangan, sehingga route baru
 * yang lupa diberi middleware auth/role otomatis membuat test ini gagal.
 *
 * Yang diuji:
 *  1. Setiap route non-publik memakai middleware auth (web) atau auth:sanctum + active.api (API).
 *  2. Setiap route berawalan employee/, technician/, manager/ memakai role:<awalan>.
 *  3. Tamu: website diarahkan ke /login, API dibalas 401.
 *  4. Role yang salah: 403 di website maupun API.
 *  5. Role benar tetapi tiket milik/tugas orang lain: website 403, API 404.
 */
class AccessMatrixTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Route yang memang boleh dibuka tanpa login. Tambahkan ke sini HANYA jika disengaja.
     * Format: "METHOD uri".
     */
    private const PUBLIC_ROUTES = [
        'GET /',                       // redirect ke /dashboard (lalu auth mengarahkan tamu ke login)
        'GET login',
        'POST login',
        'POST api/v1/auth/login',
        'GET up',                      // health check bawaan Laravel
        'GET sanctum/csrf-cookie',     // bawaan Sanctum, hanya mengeset cookie XSRF
        'GET storage/{path}',          // bawaan Laravel (disk local "serve"), dilindungi signed URL
        'PUT storage/{path}',
    ];

    /** Awalan URI yang dibatasi role tertentu (website dan API). */
    private const ROLE_PREFIXES = ['employee', 'technician', 'manager'];

    private User $employee;
    private User $technician;
    private User $manager;
    private Ticket $ticket;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = User::factory()->create();
        $this->technician = User::factory()->technician()->create();
        $this->manager = User::factory()->manager()->create();
        $this->category = Category::factory()->create();

        // Tiket milik $employee yang sedang ditugaskan ke $technician
        $this->ticket = Ticket::factory()->assignedTo($this->technician)->create([
            'reporter_id' => $this->employee->id,
            'category_id' => $this->category->id,
        ]);
    }

    public function test_every_non_public_route_requires_authentication(): void
    {
        $missing = [];

        foreach ($this->protectedRoutes() as $route) {
            $middleware = $route->gatherMiddleware();

            if ($this->isApi($route)) {
                // API wajib Bearer Token dan menolak akun nonaktif
                if (! in_array('auth:sanctum', $middleware, true) || ! in_array('active.api', $middleware, true)) {
                    $missing[] = $this->label($route).' (butuh auth:sanctum + active.api)';
                }
            } elseif (! in_array('auth', $middleware, true)) {
                $missing[] = $this->label($route).' (butuh auth)';
            }
        }

        $this->assertSame([], $missing, "Route tanpa middleware autentikasi:\n".implode("\n", $missing));
    }

    public function test_every_role_prefixed_route_is_restricted_to_its_role(): void
    {
        $missing = [];

        foreach ($this->protectedRoutes() as $route) {
            $role = $this->requiredRole($route);

            if ($role !== null && ! in_array("role:{$role}", $route->gatherMiddleware(), true)) {
                $missing[] = $this->label($route)." (butuh role:{$role})";
            }
        }

        $this->assertSame([], $missing, "Route tanpa pembatasan role:\n".implode("\n", $missing));
    }

    public function test_guests_are_redirected_on_web_and_get_401_on_api(): void
    {
        $failures = [];

        foreach ($this->protectedRoutes() as $route) {
            $response = $this->hit($route);

            $ok = $this->isApi($route)
                ? $response->status() === 401
                : $response->isRedirect(route('login'));

            if (! $ok) {
                $failures[] = $this->label($route).' → '.$response->status();
            }
        }

        $this->assertSame([], $failures, "Tamu tidak ditolak dengan benar:\n".implode("\n", $failures));
    }

    public function test_wrong_roles_receive_403_on_every_role_prefixed_route(): void
    {
        $failures = [];
        $checked = 0;

        foreach ($this->protectedRoutes() as $route) {
            $role = $this->requiredRole($route);
            if ($role === null) {
                continue;
            }

            foreach ($this->users() as $userRole => $user) {
                if ($userRole === $role) {
                    continue;
                }

                $response = $this->actingAsFor($route, $user)->hit($route);
                $checked++;

                if ($response->status() !== 403) {
                    $failures[] = $this->label($route)." sebagai {$userRole} → ".$response->status();
                }
            }
        }

        $this->assertGreaterThan(100, $checked, 'Jumlah kombinasi yang dicek terlalu sedikit; daftar route mungkin tidak terbaca.');
        $this->assertSame([], $failures, "Role yang salah tidak ditolak 403:\n".implode("\n", $failures));
    }

    public function test_users_cannot_reach_tickets_they_do_not_own_or_handle(): void
    {
        $outsiders = [
            'employee' => User::factory()->create(),
            'technician' => User::factory()->technician()->create(),
        ];

        $failures = [];
        $checked = 0;

        foreach ($this->protectedRoutes() as $route) {
            if (! in_array('ticket', $route->parameterNames(), true)) {
                continue;
            }

            $role = $this->requiredRole($route);
            if ($role === 'manager') {
                continue; // Manager memang boleh melihat semua tiket
            }

            // Route shared (tanpa awalan role) dicoba oleh Employee dan Technician luar
            $candidates = $role === null ? $outsiders : [$role => $outsiders[$role]];

            foreach ($candidates as $userRole => $outsider) {
                $response = $this->actingAsFor($route, $outsider)->hit($route);
                $checked++;

                // Website menolak lewat Policy (403); API menyembunyikan keberadaan tiket (404)
                $expected = $this->isApi($route) ? 404 : 403;

                if ($response->status() !== $expected) {
                    $failures[] = $this->label($route)." sebagai {$userRole} luar → ".$response->status()." (harusnya {$expected})";
                }
            }
        }

        $this->assertGreaterThan(15, $checked, 'Jumlah route tiket yang dicek terlalu sedikit.');
        $this->assertSame([], $failures, "Akses ke tiket orang lain tidak ditolak:\n".implode("\n", $failures));
    }

    // ---------------------------------------------------------------------
    // Helper
    // ---------------------------------------------------------------------

    /**
     * Semua route aplikasi yang tidak termasuk PUBLIC_ROUTES.
     *
     * @return list<Route>
     */
    private function protectedRoutes(): array
    {
        $routes = array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route) => ! in_array($this->label($route), self::PUBLIC_ROUTES, true),
        );

        return array_values($routes);
    }

    /** "METHOD uri" memakai method pertama selain HEAD. */
    private function label(Route $route): string
    {
        return $this->method($route).' '.$route->uri();
    }

    private function method(Route $route): string
    {
        return collect($route->methods())->reject(fn (string $m) => $m === 'HEAD')->first();
    }

    private function isApi(Route $route): bool
    {
        return str_starts_with($route->uri(), 'api/');
    }

    /** Role yang diwajibkan dari awalan URI (employee/, api/v1/employee/, ...), atau null jika route shared. */
    private function requiredRole(Route $route): ?string
    {
        $path = Str::after($route->uri(), 'api/v1/');
        $prefix = Str::before($path, '/');

        return in_array($prefix, self::ROLE_PREFIXES, true) && $prefix !== $path ? $prefix : null;
    }

    /** @return array<string, User> */
    private function users(): array
    {
        return [
            'employee' => $this->employee,
            'technician' => $this->technician,
            'manager' => $this->manager,
        ];
    }

    /** Login lewat session untuk website, lewat token Sanctum untuk API. */
    private function actingAsFor(Route $route, User $user): static
    {
        if ($this->isApi($route)) {
            Sanctum::actingAs($user);

            return $this;
        }

        return $this->actingAs($user);
    }

    /** Kirim request ke route dengan parameter URL yang terisi data uji dan body yang valid. */
    private function hit(Route $route): TestResponse
    {
        $uri = '/'.ltrim(strtr($route->uri(), [
            '{ticket}' => (string) $this->ticket->id,
            '{category}' => (string) $this->category->id,
            '{user}' => (string) $this->employee->id,
            '{notification}' => (string) Str::uuid(),
        ]), '/');

        $method = $this->method($route);
        $payload = $this->payloadFor($route);

        return $this->isApi($route)
            ? $this->json($method, $uri, $payload)
            : $this->call($method, $uri, $payload);
    }

    /**
     * Body valid per route, supaya request yang lolos role benar-benar sampai ke
     * pengecekan kepemilikan (FormRequest dijalankan sebelum Policy/findVisibleTicket).
     *
     * @return array<string, mixed>
     */
    private function payloadFor(Route $route): array
    {
        $ticketPayload = [
            'title' => 'Uji matriks akses',
            'description' => 'Deskripsi uji matriks akses.',
            'category_id' => $this->category->id,
            'priority' => 'medium',
        ];

        return match ($route->getName()) {
            'employee.tickets.update', 'api.v1.employee.tickets.update' => $ticketPayload,
            'employee.tickets.comments.store', 'api.v1.employee.tickets.comments.store',
            'technician.tickets.comments.store', 'api.v1.technician.tickets.comments.store' => ['message' => 'Komentar uji'],
            'technician.tickets.resolve', 'api.v1.technician.tickets.resolve' => ['resolution_note' => 'Catatan uji'],
            'api.v1.technician.tickets.handling' => ['action' => 'start'],
            default => [],
        };
    }
}
