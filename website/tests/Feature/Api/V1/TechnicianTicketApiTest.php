<?php

namespace Tests\Feature\Api\V1;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketActivityLogger;
use App\Services\TicketHandlingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pengujian REST API Technician (/api/v1/technician/tickets).
 */
class TechnicianTicketApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->technician = User::factory()->technician()->create();
    }

    private function ticket(TicketStatus $status = TicketStatus::Assigned): Ticket
    {
        return Ticket::factory()->assignedTo($this->technician, $status)->create();
    }

    public function test_employee_cannot_use_technician_endpoints(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/technician/tickets')->assertForbidden();
    }

    public function test_index_lists_only_tickets_assigned_to_the_token_owner(): void
    {
        $this->ticket();
        $this->ticket(TicketStatus::InProgress);
        Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();

        Sanctum::actingAs($this->technician);

        $this->getJson('/api/v1/technician/tickets')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data' => [['reporter' => ['id', 'name'], 'technician' => ['id', 'name']]]]);

        $this->getJson('/api/v1/technician/tickets?status=in_progress')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'in_progress');
    }

    public function test_show_includes_internal_notes_and_other_tickets_return_404(): void
    {
        $ticket = $this->ticket();
        $ticket->comments()->create(['user_id' => $this->technician->id, 'message' => 'Catatan internal', 'is_internal' => true]);
        $foreign = Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();

        Sanctum::actingAs($this->technician);

        $this->getJson("/api/v1/technician/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.comments.0.message', 'Catatan internal')
            ->assertJsonPath('data.comments.0.is_internal', true);

        $this->getJson("/api/v1/technician/tickets/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/v1/technician/tickets/{$foreign->id}/handling", ['action' => 'start'])->assertNotFound();
        $this->assertSame(TicketStatus::Assigned, $foreign->fresh()->status);
    }

    public function test_handling_start_moves_ticket_to_in_progress_once(): void
    {
        $ticket = $this->ticket();

        Sanctum::actingAs($this->technician);

        $this->patchJson("/api/v1/technician/tickets/{$ticket->id}/handling", ['action' => 'start'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivityLogger::STARTED,
        ]);

        // Sudah in_progress: mulai lagi ditolak oleh policy
        $this->patchJson("/api/v1/technician/tickets/{$ticket->id}/handling", ['action' => 'start'])->assertForbidden();
    }

    public function test_handling_note_adds_internal_note(): void
    {
        $ticket = $this->ticket(TicketStatus::InProgress);

        Sanctum::actingAs($this->technician);

        $this->patchJson("/api/v1/technician/tickets/{$ticket->id}/handling", [
            'action' => 'note',
            'note' => 'Sudah ganti kabel LAN.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true)
            ->assertJsonPath('data.message', 'Sudah ganti kabel LAN.');

        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
    }

    public function test_handling_validates_action_and_note(): void
    {
        $ticket = $this->ticket();

        Sanctum::actingAs($this->technician);

        $this->patchJson("/api/v1/technician/tickets/{$ticket->id}/handling", ['action' => 'hapus'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('action');

        $this->patchJson("/api/v1/technician/tickets/{$ticket->id}/handling", ['action' => 'note'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');
    }

    public function test_resolve_requires_note_and_in_progress_status(): void
    {
        $assigned = $this->ticket();
        $inProgress = $this->ticket(TicketStatus::InProgress);

        Sanctum::actingAs($this->technician);

        $this->postJson("/api/v1/technician/tickets/{$inProgress->id}/resolve", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('resolution_note');

        $this->postJson("/api/v1/technician/tickets/{$assigned->id}/resolve", ['resolution_note' => 'Selesai'])
            ->assertForbidden();

        $this->postJson("/api/v1/technician/tickets/{$inProgress->id}/resolve", ['resolution_note' => 'Driver diperbarui.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.resolution_note', 'Driver diperbarui.');

        $this->assertNotNull($inProgress->fresh()->resolved_at);
    }

    public function test_comments_can_be_public_or_internal(): void
    {
        $ticket = $this->ticket();

        Sanctum::actingAs($this->technician);

        $this->postJson("/api/v1/technician/tickets/{$ticket->id}/comments", ['message' => 'Halo, saya cek ya.'])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', false);

        $this->postJson("/api/v1/technician/tickets/{$ticket->id}/comments", ['message' => 'Butuh suku cadang.', 'is_internal' => true])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true);

        $this->assertSame(2, $ticket->comments()->count());
    }

    public function test_service_rule_violations_are_returned_as_422_json(): void
    {
        // Pengaman kedua di service (misalnya request bersamaan) dirender sebagai 422 {"message"}
        $this->mock(TicketHandlingService::class)
            ->shouldReceive('startHandling')
            ->andThrow(new \App\Exceptions\TicketActionNotAllowedException('Tiket sudah dimulai oleh request lain.'));

        $ticket = $this->ticket();

        Sanctum::actingAs($this->technician);

        $this->patchJson("/api/v1/technician/tickets/{$ticket->id}/handling", ['action' => 'start'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Tiket sudah dimulai oleh request lain.']);
    }
}
