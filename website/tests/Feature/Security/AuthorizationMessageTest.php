<?php

namespace Tests\Feature\Security;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pesan penolakan (403) berbahasa Indonesia dan menjelaskan alasannya (Task 13, Tahap B).
 *
 * Pesan ini dibaca langsung oleh pengguna website, klien API, dan AI lewat MCP tool,
 * jadi tidak boleh lagi berupa pesan bawaan "This action is unauthorized.".
 */
class AuthorizationMessageTest extends TestCase
{
    use DatabaseTransactions;

    private const DEFAULT_ENGLISH = 'This action is unauthorized.';

    private User $employee;
    private User $technician;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = User::factory()->create();
        $this->technician = User::factory()->technician()->create();
        $this->manager = User::factory()->manager()->create();
    }

    private function ticket(TicketStatus $status): Ticket
    {
        return Ticket::factory()->assignedTo($this->technician, $status)->create([
            'reporter_id' => $this->employee->id,
            'category_id' => Category::factory()->create()->id,
        ]);
    }

    public function test_api_status_denials_explain_the_current_status_in_indonesian(): void
    {
        $assigned = $this->ticket(TicketStatus::Assigned);
        $inProgress = $this->ticket(TicketStatus::InProgress);
        $resolved = $this->ticket(TicketStatus::Resolved);

        Sanctum::actingAs($this->technician);
        $this->postJson("/api/v1/technician/tickets/{$assigned->id}/resolve", ['resolution_note' => 'x'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Tiket hanya bisa diselesaikan saat statusnya In Progress (saat ini: Assigned).');
        $this->patchJson("/api/v1/technician/tickets/{$inProgress->id}/handling", ['action' => 'start'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Penanganan hanya bisa dimulai saat status tiket Assigned (saat ini: In Progress).');
        $this->patchJson("/api/v1/technician/tickets/{$resolved->id}/handling", ['action' => 'note', 'note' => 'x'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Tiket sudah Resolved; catatan internal tidak bisa ditambahkan.');

        Sanctum::actingAs($this->employee);
        $this->putJson("/api/v1/employee/tickets/{$inProgress->id}", [])
            ->assertForbidden()
            ->assertJsonPath('message', 'Tiket hanya bisa diubah selama statusnya masih Open (saat ini: In Progress).');
        $this->postJson("/api/v1/employee/tickets/{$inProgress->id}/cancel")
            ->assertForbidden()
            ->assertJsonPath('message', 'Tiket hanya bisa dibatalkan selama statusnya masih Open (saat ini: In Progress).');
        $this->postJson("/api/v1/employee/tickets/{$resolved->id}/comments", ['message' => 'x'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Komentar ditutup karena tiket sudah Resolved.');

        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/manager/tickets/{$resolved->id}/assign", [])
            ->assertForbidden()
            ->assertJsonPath('message', 'Tiket yang sudah Resolved tidak bisa ditugaskan ulang.');
    }

    public function test_web_ownership_and_user_management_denials_are_indonesian(): void
    {
        $open = $this->ticket(TicketStatus::Assigned);

        $this->actingAs(User::factory()->create())
            ->get(route('employee.tickets.show', $open))
            ->assertForbidden()
            ->assertSee('Tiket ini bukan milik Anda.');

        $this->actingAs(User::factory()->technician()->create())
            ->get(route('technician.tickets.show', $open))
            ->assertForbidden()
            ->assertSee('Tiket ini tidak ditugaskan kepada Anda.');

        // Manager tidak boleh mengelola akun Manager lain
        $this->actingAs($this->manager)
            ->get(route('manager.users.edit', User::factory()->manager()->create()))
            ->assertForbidden()
            ->assertSee('Akun Manager tidak bisa dikelola dari halaman ini.');
    }

    public function test_remaining_default_english_message_is_replaced_by_indonesian_fallback(): void
    {
        // Gate tanpa pesan khusus (misalnya Gate baru di masa depan) tetap berbahasa Indonesia
        Gate::define('uji-tanpa-pesan', fn () => false);
        Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/__uji-gate', function () {
            Gate::authorize('uji-tanpa-pesan');
        });
        Route::middleware(['web', 'auth'])->get('/__uji-gate', function () {
            Gate::authorize('uji-tanpa-pesan');
        });

        Sanctum::actingAs($this->employee);
        $this->getJson('/api/v1/__uji-gate')
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak memiliki izin untuk melakukan aksi ini.');

        $this->actingAs($this->employee)->get('/__uji-gate')
            ->assertForbidden()
            ->assertSee('Anda tidak memiliki izin untuk melakukan aksi ini.')
            ->assertDontSee(self::DEFAULT_ENGLISH);
    }
}
