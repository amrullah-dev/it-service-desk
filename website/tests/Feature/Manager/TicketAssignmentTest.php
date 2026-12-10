<?php

namespace Tests\Feature\Manager;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Exceptions\TicketActionNotAllowedException;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketAssignment;
use App\Models\User;
use App\Services\TicketAssignmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian penugasan Technician dan ubah prioritas oleh Manager (Task 08 Tahap 1).
 */
class TicketAssignmentTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
        $this->technician = User::factory()->technician()->create(['name' => 'Teknisi Pertama']);
    }

    // ---- Tugaskan pertama kali ----

    public function test_manager_can_assign_open_ticket(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $this->technician->id])
            ->assertRedirect(route('manager.tickets.show', $ticket))
            ->assertSessionHas('success');

        $ticket->refresh();
        $this->assertSame(TicketStatus::Assigned, $ticket->status);
        $this->assertSame($this->technician->id, $ticket->technician_id);

        $assignment = TicketAssignment::where('ticket_id', $ticket->id)->sole();
        $this->assertSame($this->manager->id, $assignment->assigned_by);
        $this->assertNull($assignment->unassigned_at);
        $this->assertNull($assignment->note);

        $activity = TicketActivity::where('ticket_id', $ticket->id)->where('action', 'assigned')->sole();
        $this->assertSame('open', $activity->old_values['status']);
        $this->assertSame('Teknisi Pertama', $activity->new_values['technician_name']);
    }

    public function test_assigned_ticket_appears_for_technician(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $this->technician->id]);

        $this->actingAs($this->technician)
            ->get(route('technician.dashboard'))
            ->assertSee($ticket->ticket_number);
        $this->get(route('technician.tickets.show', $ticket))->assertOk()->assertSee('Mulai penanganan');
    }

    public function test_only_active_technicians_can_be_chosen(): void
    {
        $ticket = Ticket::factory()->create();
        $inactive = User::factory()->technician()->inactive()->create();
        $employee = User::factory()->create();

        $this->actingAs($this->manager);

        foreach ([$inactive, $employee] as $candidate) {
            $this->post(route('manager.tickets.assign', $ticket), ['technician_id' => $candidate->id])
                ->assertSessionHasErrors(['technician_id' => 'Technician tidak valid atau sudah nonaktif.']);
        }

        $this->assertSame(TicketStatus::Open, $ticket->refresh()->status);
    }

    // ---- Ganti Technician ----

    public function test_reassign_requires_note_and_resets_status_to_assigned(): void
    {
        $newTechnician = User::factory()->technician()->create(['name' => 'Teknisi Kedua']);
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $this->technician->id]);
        $ticket->update(['status' => TicketStatus::InProgress]);

        // Tanpa catatan: ditolak
        $this->post(route('manager.tickets.assign', $ticket), ['technician_id' => $newTechnician->id])
            ->assertSessionHasErrors(['note' => 'Catatan wajib diisi saat mengganti Technician.']);

        $this->post(route('manager.tickets.assign', $ticket), [
            'technician_id' => $newTechnician->id,
            'note' => 'Teknisi pertama sedang cuti.',
        ])->assertSessionHas('success');

        $ticket->refresh();
        $this->assertSame(TicketStatus::Assigned, $ticket->status);
        $this->assertSame($newTechnician->id, $ticket->technician_id);

        $assignments = TicketAssignment::where('ticket_id', $ticket->id)->orderBy('id')->get();
        $this->assertCount(2, $assignments);
        $this->assertNotNull($assignments[0]->unassigned_at);
        $this->assertNull($assignments[1]->unassigned_at);
        $this->assertSame('Teknisi pertama sedang cuti.', $assignments[1]->note);

        $activity = TicketActivity::where('ticket_id', $ticket->id)->where('action', 'reassigned')->sole();
        $this->assertSame('in_progress', $activity->old_values['status']);
        $this->assertSame('Teknisi Pertama', $activity->old_values['technician_name']);
        $this->assertSame('Teknisi Kedua', $activity->new_values['technician_name']);

        // Technician lama kehilangan akses, yang baru mendapat akses
        $this->actingAs($this->technician)->get(route('technician.tickets.show', $ticket))->assertForbidden();
        $this->actingAs($newTechnician)->get(route('technician.tickets.show', $ticket))->assertOk();
    }

    public function test_cannot_reassign_to_same_technician(): void
    {
        $ticket = Ticket::factory()->assignedTo($this->technician)->create();

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $this->technician->id, 'note' => 'Ulang'])
            ->assertSessionHas('error', "Tiket {$ticket->ticket_number} sudah ditugaskan ke Teknisi Pertama.");
    }

    public function test_terminal_tickets_cannot_be_assigned_or_reprioritised(): void
    {
        $this->actingAs($this->manager);

        foreach ([TicketStatus::Resolved, TicketStatus::Cancelled] as $status) {
            $ticket = Ticket::factory()->create(['status' => $status]);

            $this->post(route('manager.tickets.assign', $ticket), ['technician_id' => $this->technician->id])->assertForbidden();
            $this->patch(route('manager.tickets.priority', $ticket), ['priority' => 'critical'])->assertForbidden();

            // Form tidak tampil di halaman detail
            $this->get(route('manager.tickets.show', $ticket))
                ->assertOk()
                ->assertDontSee('Tugaskan Technician')
                ->assertDontSee('Ganti Technician');
        }
    }

    public function test_service_rechecks_rules(): void
    {
        $service = app(TicketAssignmentService::class);

        // Bukan Manager
        try {
            $service->assign(Ticket::factory()->create(), $this->technician, $this->technician);
            $this->fail('Seharusnya ditolak: pelaku bukan Manager.');
        } catch (TicketActionNotAllowedException) {
        }

        // Ganti Technician tanpa catatan lewat Service langsung
        $ticket = Ticket::factory()->assignedTo($this->technician)->create();
        $this->expectException(TicketActionNotAllowedException::class);
        $service->assign($ticket, $this->manager, User::factory()->technician()->create());
    }

    // ---- Prioritas ----

    public function test_manager_can_change_priority_and_it_is_logged(): void
    {
        $ticket = Ticket::factory()->assignedTo($this->technician, TicketStatus::InProgress)->create(['priority' => TicketPriority::Low]);

        $this->actingAs($this->manager)
            ->patch(route('manager.tickets.priority', $ticket), ['priority' => 'critical'])
            ->assertRedirect(route('manager.tickets.show', $ticket));

        $this->assertSame(TicketPriority::Critical, $ticket->refresh()->priority);

        $activity = TicketActivity::where('ticket_id', $ticket->id)->where('action', 'priority_changed')->sole();
        $this->assertSame(['priority' => 'low'], $activity->old_values);
        $this->assertSame(['priority' => 'critical'], $activity->new_values);
    }

    public function test_same_priority_is_not_logged(): void
    {
        $ticket = Ticket::factory()->create(['priority' => TicketPriority::High]);

        $this->actingAs($this->manager)->patch(route('manager.tickets.priority', $ticket), ['priority' => 'high']);

        $this->assertSame(0, TicketActivity::where('ticket_id', $ticket->id)->count());
    }

    public function test_invalid_priority_is_rejected(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->manager)
            ->patch(route('manager.tickets.priority', $ticket), ['priority' => 'darurat'])
            ->assertSessionHasErrors('priority');
    }

    // ---- Tampilan dan kewenangan ----

    public function test_detail_and_lists_show_assignment_controls(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->manager);

        $this->get(route('manager.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Tugaskan Technician')
            ->assertSee('Teknisi Pertama (0 tiket aktif)');

        $this->get(route('manager.dashboard'))->assertSee(route('manager.tickets.show', $ticket).'#penugasan', false);
        $this->get(route('manager.tickets.index'))->assertSee(route('manager.tickets.show', $ticket).'#penugasan', false);
    }

    public function test_employee_and_technician_cannot_assign_or_change_priority(): void
    {
        $ticket = Ticket::factory()->create();

        foreach ([$ticket->reporter, $this->technician] as $user) {
            $this->actingAs($user)
                ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $this->technician->id])
                ->assertForbidden();
            $this->actingAs($user)
                ->patch(route('manager.tickets.priority', $ticket), ['priority' => 'critical'])
                ->assertForbidden();
        }

        $ticket->refresh();
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->technician_id);
    }
}
