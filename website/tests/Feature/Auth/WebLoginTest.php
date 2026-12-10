<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Pengujian login/logout website, akun nonaktif, dan pembatasan role.
 *
 * Memakai DatabaseTransactions (bukan RefreshDatabase): setiap test dibungkus
 * transaksi yang di-rollback, sehingga data pengembangan tidak terhapus.
 */
class WebLoginTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Test tidak butuh hasil build Vite (CSS/JS)
        $this->withoutVite();

        // Pastikan hitungan rate limit dari test lain tidak terbawa
        RateLimiter::clear('salah@example.test|127.0.0.1');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_login_page_can_be_rendered(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk');
    }

    public function test_active_user_can_login_and_is_sent_to_role_dashboard(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-test']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'rahasia-test',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        // /dashboard mengarahkan Employee ke dashboard Employee
        $this->get(route('dashboard'))->assertRedirect(route('employee.dashboard'));
    }

    public function test_login_page_shows_new_layout_elements(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk ke akun Anda')
            ->assertSee('images/login-mascot.svg', false)
            ->assertSee('name="remember"', false)
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('Hubungi Manager IT');
    }

    public function test_remember_me_sets_remember_cookie_only_when_checked(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-test']);
        $cookieName = auth()->guard('web')->getRecallerName();

        // Tanpa centang: tidak ada cookie remember
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'rahasia-test'])
            ->assertCookieMissing($cookieName);
        $this->post(route('logout'));

        // Dengan centang: cookie remember dipasang dan remember_token terisi
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'rahasia-test', 'remember' => '1'])
            ->assertCookie($cookieName);
        $this->assertNotNull($user->refresh()->getRememberToken());
    }

    public function test_password_reset_and_deactivation_rotate_remember_token(): void
    {
        $manager = User::factory()->manager()->create();
        $user = User::factory()->create(['remember_token' => 'token-lama-perangkat-lain']);

        $this->actingAs($manager)->put(route('manager.users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'employee',
            'password' => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ]);
        $afterReset = $user->refresh()->getRememberToken();
        $this->assertNotSame('token-lama-perangkat-lain', $afterReset);

        $this->patch(route('manager.users.status', $user), ['is_active' => 0]);
        $this->assertNotSame($afterReset, $user->refresh()->getRememberToken());
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-test']);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'password-salah',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'rahasia-test']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'rahasia-test',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_deactivated_while_logged_in_is_logged_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        // Manager menonaktifkan akun saat pengguna masih login
        $user->update(['is_active' => false]);

        $this->get(route('employee.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_dashboard_redirects_each_role_to_its_own_dashboard(): void
    {
        $technician = User::factory()->technician()->create();
        $manager = User::factory()->manager()->create();

        $this->actingAs($technician)
            ->get(route('dashboard'))
            ->assertRedirect(route('technician.dashboard'));

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertRedirect(route('manager.dashboard'));
    }

    public function test_role_middleware_blocks_other_roles(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)->get(route('employee.dashboard'))->assertOk();
        $this->actingAs($employee)->get(route('technician.dashboard'))->assertForbidden();
        $this->actingAs($employee)->get(route('manager.dashboard'))->assertForbidden();
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_too_many_failures(): void
    {
        // 5 percobaan gagal diperbolehkan
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'email' => 'salah@example.test',
                'password' => 'password-salah',
            ]);
        }

        // Percobaan ke-6 ditolak dengan pesan rate limit
        $this->post(route('login.store'), [
            'email' => 'salah@example.test',
            'password' => 'password-salah',
        ])->assertSessionHasErrors('email');

        $this->assertStringStartsWith(
            'Terlalu banyak percobaan login',
            session('errors')->first('email'),
        );
    }
}
