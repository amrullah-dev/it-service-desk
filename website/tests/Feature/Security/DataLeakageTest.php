<?php

namespace Tests\Feature\Security;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketAssignmentService;
use App\Services\TicketCommentService;
use App\Services\TicketHandlingService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pengujian kebocoran data lintas fitur (Task 10, Tahap B).
 *
 * Test per fitur sudah memeriksa satu halaman pada satu waktu. Test ini menyapu SEMUA
 * permukaan yang bisa dibuka Employee (website, API, notifikasi) sekaligus, memakai
 * penanda unik, sehingga kebocoran dari halaman mana pun langsung ketahuan.
 */
class DataLeakageTest extends TestCase
{
    use DatabaseTransactions;

    private User $employee;
    private User $technician;
    private User $manager;
    private Category $category;

    /** Penanda unik per test supaya tidak bentrok dengan data dev yang sudah ada. */
    private string $internalNote;
    private string $assignmentNote;
    private string $publicComment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = User::factory()->create();
        $this->technician = User::factory()->technician()->create();
        $this->manager = User::factory()->manager()->create();
        $this->category = Category::factory()->create();

        $suffix = Str::upper(Str::random(8));
        $this->internalNote = "RAHASIA-INTERNAL-{$suffix}";
        $this->assignmentNote = "CATATAN-PENUGASAN-{$suffix}";
        $this->publicComment = "KOMENTAR-PUBLIK-{$suffix}";
    }

    public function test_internal_and_assignment_notes_never_reach_any_employee_surface(): void
    {
        $ticket = $this->ticketWithSecrets();

        // Kontrol positif: penanda rahasia memang tampil untuk Technician dan Manager,
        // jadi kalau Employee tidak melihatnya, itu karena disaring, bukan karena tidak dirender.
        $this->actingAs($this->technician)->get(route('technician.tickets.show', $ticket))
            ->assertOk()->assertSee($this->internalNote)->assertSee($this->assignmentNote);
        $this->actingAs($this->manager)->get(route('manager.tickets.show', $ticket))
            ->assertOk()->assertSee($this->internalNote)->assertSee($this->assignmentNote);

        // Semua halaman website yang bisa dibuka Employee
        $this->actingAs($this->employee);
        // (/dashboard hanya redirect ke dashboard sesuai role, jadi yang dicek langsung tujuannya)
        $webPages = [
            route('employee.dashboard'),
            route('employee.tickets.index'),
            route('employee.tickets.show', $ticket),
            route('notifications.index'),
            route('notifications.feed'),
        ];
        foreach ($webPages as $url) {
            $response = $this->get($url);
            $this->assertNoSecrets($response, "web {$url}");
        }

        // Kontrol positif untuk Employee: komentar publik tetap terlihat
        $this->get(route('employee.tickets.show', $ticket))->assertSee($this->publicComment);

        // Semua endpoint API yang bisa dibuka Employee
        Sanctum::actingAs($this->employee);
        $apiEndpoints = [
            '/api/v1/auth/me',
            '/api/v1/employee/tickets',
            "/api/v1/employee/tickets/{$ticket->id}",
            "/api/v1/tickets/{$ticket->id}/comments",
            "/api/v1/tickets/{$ticket->id}/activities",
        ];
        foreach ($apiEndpoints as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertNoSecrets($response, "api {$url}");
        }

        // Isi notifikasi yang tersimpan di database untuk Employee
        $stored = $this->employee->notifications()->get()->toJson();
        $this->assertNotSame('[]', $stored, 'Employee seharusnya menerima notifikasi alur tiket.');
        $this->assertStringNotContainsString($this->internalNote, $stored);
        $this->assertStringNotContainsString($this->assignmentNote, $stored);
    }

    public function test_api_responses_never_expose_passwords_tokens_or_file_paths(): void
    {
        $path = 'ticket-attachments/2026/12/'.Str::random(20).'.pdf';
        $ticket = Ticket::factory()->assignedTo($this->technician)->create([
            'reporter_id' => $this->employee->id,
            'category_id' => $this->category->id,
            'attachment_path' => $path,
        ]);

        $requests = [
            [$this->employee, '/api/v1/auth/me'],
            [$this->employee, "/api/v1/employee/tickets/{$ticket->id}"],
            [$this->employee, '/api/v1/employee/tickets'],
            [$this->technician, "/api/v1/technician/tickets/{$ticket->id}"],
            [$this->manager, "/api/v1/manager/tickets/{$ticket->id}"],
            [$this->manager, '/api/v1/manager/tickets'],
            [$this->manager, '/api/v1/manager/users'],
            [$this->manager, "/api/v1/manager/users/{$this->employee->id}"],
            [$this->manager, '/api/v1/manager/technicians'],
        ];

        foreach ($requests as [$user, $url]) {
            Sanctum::actingAs($user);
            $body = $this->getJson($url)->assertOk()->getContent();

            foreach (['"password"', 'remember_token', 'attachment_path', $path, $user->password] as $needle) {
                $this->assertStringNotContainsString($needle, $body, "{$url} membocorkan {$needle}");
            }
        }

        // Yang boleh dikirim hanya penanda ada/tidaknya lampiran
        Sanctum::actingAs($this->employee);
        $this->getJson("/api/v1/employee/tickets/{$ticket->id}")->assertJsonPath('data.has_attachment', true);
    }

    public function test_private_attachments_cannot_be_downloaded_through_the_storage_route(): void
    {
        $disk = Storage::disk(TicketService::ATTACHMENT_DISK);
        $path = 'ticket-attachments/security-test/'.Str::uuid().'.txt';
        $disk->put($path, 'ISI-LAMPIRAN-RAHASIA');

        try {
            $guest = $this->get('/storage/'.$path);
            $manager = $this->actingAs($this->manager)->get('/storage/'.$path);

            // Tanpa signed URL, route bawaan storage/{path} menolak (403 di local, 404 di production)
            foreach ([$guest, $manager] as $response) {
                $this->assertContains($response->status(), [403, 404]);
                $this->assertStringNotContainsString('ISI-LAMPIRAN-RAHASIA', (string) $response->getContent());
            }
        } finally {
            $disk->delete($path);
            $disk->deleteDirectory('ticket-attachments/security-test');
        }
    }

    public function test_employee_cannot_mass_assign_protected_ticket_fields(): void
    {
        $forged = [
            'status' => TicketStatus::Resolved->value,
            'reporter_id' => $this->manager->id,
            'technician_id' => $this->technician->id,
            'ticket_number' => 'TKT-PALSU-0001',
            'resolution_note' => 'diselesaikan sendiri',
            'attachment_path' => '../../.env',
        ];
        $payload = [
            'title' => 'Uji mass assignment',
            'description' => 'Field terlarang harus diabaikan.',
            'category_id' => $this->category->id,
            'priority' => 'low',
        ];

        // Lewat website
        $this->actingAs($this->employee)->post(route('employee.tickets.store'), $payload + $forged);
        // Lewat API
        Sanctum::actingAs($this->employee);
        $this->postJson('/api/v1/employee/tickets', $payload + $forged)->assertCreated();

        $tickets = Ticket::query()->where('title', 'Uji mass assignment')->where('reporter_id', $this->employee->id)->get();
        $this->assertCount(2, $tickets);

        foreach ($tickets as $ticket) {
            $this->assertSame(TicketStatus::Open, $ticket->status);
            $this->assertNull($ticket->technician_id);
            $this->assertNull($ticket->resolution_note);
            $this->assertNull($ticket->attachment_path);
            $this->assertMatchesRegularExpression('/^TKT-\d{8}-\d{4}$/', $ticket->ticket_number);
        }

        // Ubah tiket juga tidak bisa memindahkan status, pelapor, atau Technician
        $ticket = $tickets->first();
        $this->putJson("/api/v1/employee/tickets/{$ticket->id}", $payload + $forged)->assertOk();
        $ticket->refresh();
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertSame($this->employee->id, $ticket->reporter_id);
        $this->assertNull($ticket->technician_id);
    }

    // ---------------------------------------------------------------------

    /**
     * Tiket milik $employee yang sudah melewati alur nyata lewat Service:
     * ditugaskan dengan catatan, dialihkan dengan catatan, mulai ditangani,
     * diberi catatan internal dan komentar publik.
     */
    private function ticketWithSecrets(): Ticket
    {
        $ticket = app(TicketService::class)->create($this->employee, [
            'title' => 'Tiket uji kebocoran',
            'description' => 'Uji kebocoran data.',
            'category_id' => $this->category->id,
            'priority' => 'high',
        ]);

        $other = User::factory()->technician()->create();
        $assignments = app(TicketAssignmentService::class);
        $assignments->assign($ticket, $this->manager, $other, $this->assignmentNote);
        $assignments->assign($ticket->refresh(), $this->manager, $this->technician, $this->assignmentNote);

        app(TicketHandlingService::class)->startHandling($ticket->refresh(), $this->technician);

        $comments = app(TicketCommentService::class);
        $comments->addInternalNote($ticket, $this->technician, $this->internalNote);
        $comments->addPublicComment($ticket, $this->technician, $this->publicComment);

        return $ticket->refresh();
    }

    private function assertNoSecrets(TestResponse $response, string $where): void
    {
        $this->assertSame(200, $response->status(), "{$where} tidak bisa dibuka (status {$response->status()})");

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($this->internalNote, $body, "Catatan internal bocor di {$where}");
        $this->assertStringNotContainsString($this->assignmentNote, $body, "Catatan penugasan bocor di {$where}");
    }
}
