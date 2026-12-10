<?php

namespace Tests\Feature\Security;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Urutan pemeriksaan: hak akses tiket dicek SEBELUM isian divalidasi (Task 10, Tahap B).
 *
 * Semua request di sini sengaja dikirim dengan body KOSONG (tidak valid).
 * - Orang luar tetap harus ditolak (web 403, API 404), bukan menerima pesan validasi.
 * - Pemilik pada status yang tidak mengizinkan aksi tetap harus mendapat 403.
 * - Pemilik pada status yang mengizinkan aksi tetap mendapat error validasi biasa.
 */
class AuthorizationOrderTest extends TestCase
{
    use DatabaseTransactions;

    private User $employee;
    private User $technician;
    private User $manager;
    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = User::factory()->create();
        $this->technician = User::factory()->technician()->create();
        $this->manager = User::factory()->manager()->create();

        // Tiket milik $employee, sedang ditangani $technician
        $this->ticket = Ticket::factory()->assignedTo($this->technician, TicketStatus::InProgress)->create([
            'reporter_id' => $this->employee->id,
            'category_id' => Category::factory()->create()->id,
        ]);
    }

    public function test_web_outsiders_get_403_before_validation(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put(route('employee.tickets.update', $this->ticket))->assertForbidden();
        $this->post(route('employee.tickets.comments.store', $this->ticket))->assertForbidden();

        $this->actingAs(User::factory()->technician()->create());
        $this->post(route('technician.tickets.resolve', $this->ticket))->assertForbidden();
        $this->post(route('technician.tickets.comments.store', $this->ticket))->assertForbidden();
        $this->post(route('technician.tickets.comments.store', $this->ticket), ['is_internal' => '1'])->assertForbidden();
    }

    public function test_api_outsiders_get_404_before_validation(): void
    {
        $id = $this->ticket->id;

        Sanctum::actingAs(User::factory()->create());
        $this->putJson("/api/v1/employee/tickets/{$id}")->assertNotFound()->assertJsonMissingPath('errors');
        $this->postJson("/api/v1/employee/tickets/{$id}/comments")->assertNotFound()->assertJsonMissingPath('errors');

        Sanctum::actingAs(User::factory()->technician()->create());
        $this->patchJson("/api/v1/technician/tickets/{$id}/handling")->assertNotFound()->assertJsonMissingPath('errors');
        $this->postJson("/api/v1/technician/tickets/{$id}/resolve")->assertNotFound()->assertJsonMissingPath('errors');
        $this->postJson("/api/v1/technician/tickets/{$id}/comments")->assertNotFound()->assertJsonMissingPath('errors');
    }

    public function test_owner_gets_403_when_status_does_not_allow_the_action(): void
    {
        // Tiket sudah in_progress: Employee tidak boleh mengubahnya
        $this->actingAs($this->employee)->put(route('employee.tickets.update', $this->ticket))->assertForbidden();
        Sanctum::actingAs($this->employee);
        $this->putJson("/api/v1/employee/tickets/{$this->ticket->id}")->assertForbidden();

        // Tiket assigned (belum dimulai): Technician belum boleh menyelesaikan
        $assigned = Ticket::factory()->assignedTo($this->technician)->create(['reporter_id' => $this->employee->id]);
        $this->actingAs($this->technician)->post(route('technician.tickets.resolve', $assigned))->assertForbidden();
        Sanctum::actingAs($this->technician);
        $this->postJson("/api/v1/technician/tickets/{$assigned->id}/resolve")->assertForbidden();

        // Tiket in_progress: aksi start tidak diizinkan lagi
        $this->patchJson("/api/v1/technician/tickets/{$this->ticket->id}/handling", ['action' => 'start'])->assertForbidden();

        // Tiket resolved: Manager tidak bisa menugaskan ulang
        $resolved = Ticket::factory()->assignedTo($this->technician, TicketStatus::Resolved)->create(['reporter_id' => $this->employee->id]);
        $this->actingAs($this->manager)->post(route('manager.tickets.assign', $resolved))->assertForbidden();
        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/manager/tickets/{$resolved->id}/assign")->assertForbidden();
    }

    public function test_authorized_users_still_receive_validation_errors(): void
    {
        $open = Ticket::factory()->create(['reporter_id' => $this->employee->id]);

        Sanctum::actingAs($this->employee);
        $this->putJson("/api/v1/employee/tickets/{$open->id}")->assertUnprocessable()->assertJsonValidationErrors(['title', 'category_id']);
        $this->postJson("/api/v1/employee/tickets/{$this->ticket->id}/comments")->assertUnprocessable()->assertJsonValidationErrors('message');

        Sanctum::actingAs($this->technician);
        $this->postJson("/api/v1/technician/tickets/{$this->ticket->id}/resolve")->assertUnprocessable()->assertJsonValidationErrors('resolution_note');
        $this->patchJson("/api/v1/technician/tickets/{$this->ticket->id}/handling")->assertUnprocessable()->assertJsonValidationErrors('action');

        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/manager/tickets/{$this->ticket->id}/assign")->assertUnprocessable()->assertJsonValidationErrors(['technician_id', 'note']);

        // Website: error validasi dikembalikan lewat session
        $this->actingAs($this->technician)
            ->post(route('technician.tickets.resolve', $this->ticket))
            ->assertSessionHasErrors('resolution_note');
    }
}
