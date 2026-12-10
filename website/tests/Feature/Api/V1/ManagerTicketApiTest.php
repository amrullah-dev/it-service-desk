<?php

namespace Tests\Feature\Api\V1;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketActivityLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pengujian REST API Manager: monitoring tiket, penugasan, daftar Technician, laporan.
 */
class ManagerTicketApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->manager()->create();
    }

    public function test_only_manager_can_use_manager_endpoints(): void
    {
        foreach ([User::factory()->create(), User::factory()->technician()->create()] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/manager/tickets')->assertForbidden();
            $this->getJson('/api/v1/manager/reports')->assertForbidden();
            $this->getJson('/api/v1/manager/technicians')->assertForbidden();
        }
    }

    public function test_index_filters_and_paginates_all_tickets(): void
    {
        $technician = User::factory()->technician()->create();
        $marker = 'ZZAPI'.uniqid();
        Ticket::factory()->create(['title' => "{$marker} satu"]);
        Ticket::factory()->create(['title' => "{$marker} dua", 'priority' => TicketPriority::Critical]);
        Ticket::factory()->assignedTo($technician)->create(['title' => "{$marker} tiga"]);

        Sanctum::actingAs($this->manager);

        $this->getJson("/api/v1/manager/tickets?q={$marker}&per_page=2")
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonCount(2, 'data');

        $this->getJson("/api/v1/manager/tickets?q={$marker}&priority=critical")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/api/v1/manager/tickets?q={$marker}&technician=none")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/manager/tickets?q={$marker}&technician={$technician->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.technician.id', $technician->id);

        $this->getJson('/api/v1/manager/tickets?status=salah&technician=abc&per_page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'technician', 'per_page']);
    }

    public function test_show_contains_internal_notes_and_assignment_history(): void
    {
        $technician = User::factory()->technician()->create();
        $ticket = Ticket::factory()->create();

        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/manager/tickets/{$ticket->id}/assign", ['technician_id' => $technician->id])->assertOk();
        $ticket->comments()->create(['user_id' => $technician->id, 'message' => 'Catatan internal', 'is_internal' => true]);

        $this->getJson("/api/v1/manager/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.comments.0.is_internal', true)
            ->assertJsonPath('data.assignments.0.technician.id', $technician->id)
            ->assertJsonPath('data.assignments.0.assigned_by.id', $this->manager->id)
            ->assertJsonPath('data.assignments.0.unassigned_at', null);

        $this->getJson('/api/v1/manager/tickets/999999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Data tidak ditemukan.']);
    }

    public function test_assign_then_reassign_requires_note_and_resets_status(): void
    {
        $first = User::factory()->technician()->create();
        $second = User::factory()->technician()->create();
        $ticket = Ticket::factory()->create();

        Sanctum::actingAs($this->manager);

        $this->postJson("/api/v1/manager/tickets/{$ticket->id}/assign", ['technician_id' => $first->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.technician.id', $first->id);

        $ticket->update(['status' => TicketStatus::InProgress]);

        // Mengganti Technician: catatan wajib (divalidasi sebelum service)
        $this->postJson("/api/v1/manager/tickets/{$ticket->id}/assign", ['technician_id' => $second->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');

        $this->postJson("/api/v1/manager/tickets/{$ticket->id}/assign", [
            'technician_id' => $second->id,
            'note' => 'Technician pertama cuti.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.technician.id', $second->id)
            ->assertJsonCount(2, 'data.assignments');

        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivityLogger::REASSIGNED,
        ]);
    }

    public function test_assign_rejects_invalid_technician_same_technician_and_terminal_ticket(): void
    {
        $technician = User::factory()->technician()->create();
        $inactive = User::factory()->technician()->inactive()->create();
        $ticket = Ticket::factory()->assignedTo($technician)->create();
        $resolved = Ticket::factory()->create(['status' => TicketStatus::Resolved]);

        Sanctum::actingAs($this->manager);

        $this->postJson("/api/v1/manager/tickets/{$ticket->id}/assign", ['technician_id' => $inactive->id, 'note' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('technician_id');

        // Aturan bisnis dari service (Technician sama) dibalas 422 {"message"}
        $this->postJson("/api/v1/manager/tickets/{$ticket->id}/assign", ['technician_id' => $technician->id, 'note' => 'x'])
            ->assertUnprocessable()
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('message', "Tiket {$ticket->ticket_number} sudah ditugaskan ke {$technician->name}.");

        $this->postJson("/api/v1/manager/tickets/{$resolved->id}/assign", ['technician_id' => $technician->id])
            ->assertForbidden();
    }

    public function test_technicians_list_shows_workload_and_active_filter(): void
    {
        $busy = User::factory()->technician()->create();
        $inactive = User::factory()->technician()->inactive()->create();
        Ticket::factory()->assignedTo($busy)->create();
        Ticket::factory()->assignedTo($busy, TicketStatus::InProgress)->create();
        Ticket::factory()->assignedTo($busy, TicketStatus::Resolved)->create();

        Sanctum::actingAs($this->manager);

        $all = collect($this->getJson('/api/v1/manager/technicians')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(2, $all[$busy->id]['active_tickets_count']);
        $this->assertTrue($all->has($inactive->id));
        $this->assertArrayNotHasKey('password', $all[$busy->id]);

        $active = collect($this->getJson('/api/v1/manager/technicians?active=1')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($active->contains($busy->id));
        $this->assertFalse($active->contains($inactive->id));
    }

    public function test_reports_return_counts_for_range_and_validate_dates(): void
    {
        Sanctum::actingAs($this->manager);

        $before = $this->getJson('/api/v1/manager/reports?from=2026-01-01&to=2026-01-31')
            ->assertOk()
            ->assertJsonPath('data.period.from', '2026-01-01')
            ->assertJsonPath('data.period.to', '2026-01-31')
            ->assertJsonStructure(['data' => ['total', 'by_status' => ['open', 'resolved'], 'by_priority', 'by_category', 'technicians']])
            ->json('data.total');

        Ticket::factory()->create(['created_at' => '2026-01-15 10:00:00']);

        $this->getJson('/api/v1/manager/reports?from=2026-01-01&to=2026-01-31')
            ->assertOk()
            ->assertJsonPath('data.total', $before + 1);

        $this->getJson('/api/v1/manager/reports?from=2026-02-10&to=2026-02-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
