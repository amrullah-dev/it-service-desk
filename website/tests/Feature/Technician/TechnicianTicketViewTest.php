<?php

namespace Tests\Feature\Technician;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\TechnicianDashboardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian dashboard, daftar, dan detail tiket untuk Technician (Task 06 Tahap 1).
 * Tiket "ditugaskan" disiapkan lewat factory karena fitur assignment baru ada di Task 08.
 */
class TechnicianTicketViewTest extends TestCase
{
    use DatabaseTransactions;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->technician = User::factory()->technician()->create();
    }

    public function test_status_counts_only_include_own_assigned_tickets(): void
    {
        Ticket::factory()->count(2)->assignedTo($this->technician)->create();
        Ticket::factory()->assignedTo($this->technician, TicketStatus::InProgress)->create();
        Ticket::factory()->assignedTo($this->technician, TicketStatus::Resolved)->create();
        // Tiket Technician lain dan tiket open tidak ikut terhitung
        Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();
        Ticket::factory()->create();

        $counts = app(TechnicianDashboardService::class)->statusCounts($this->technician);

        $this->assertSame(['assigned' => 2, 'in_progress' => 1, 'resolved' => 1], $counts);
    }

    public function test_active_queue_is_sorted_by_priority_then_oldest_and_excludes_resolved(): void
    {
        $make = function (TicketPriority $priority, int $day, TicketStatus $status = TicketStatus::Assigned) {
            $this->travelTo(now()->setDate(2031, 7, $day)->setTime(8, 0));

            return Ticket::factory()->assignedTo($this->technician, $status)->create(['priority' => $priority]);
        };

        $mediumOld = $make(TicketPriority::Medium, 1);
        $criticalNew = $make(TicketPriority::Critical, 5, TicketStatus::InProgress);
        $highOld = $make(TicketPriority::High, 2);
        $highNew = $make(TicketPriority::High, 4);
        $resolved = $make(TicketPriority::Critical, 3, TicketStatus::Resolved);

        $queue = app(TechnicianDashboardService::class)->activeQueue($this->technician);

        $this->assertSame(
            [$criticalNew->id, $highOld->id, $highNew->id, $mediumOld->id],
            $queue->pluck('id')->all()
        );
        $this->assertNotContains($resolved->id, $queue->pluck('id'));
    }

    public function test_dashboard_shows_active_queue(): void
    {
        $active = Ticket::factory()->assignedTo($this->technician)->create();
        $other = Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();

        $this->actingAs($this->technician)
            ->get(route('technician.dashboard'))
            ->assertOk()
            ->assertSee('Antrean tiket aktif')
            ->assertSee($active->ticket_number)
            ->assertDontSee($other->ticket_number);
    }

    public function test_login_redirects_technician_to_real_dashboard(): void
    {
        $this->actingAs($this->technician)
            ->get(route('dashboard'))
            ->assertRedirect(route('technician.dashboard'));
    }

    public function test_list_only_shows_own_tickets_and_can_filter(): void
    {
        $assigned = Ticket::factory()->assignedTo($this->technician)->create();
        $resolved = Ticket::factory()->assignedTo($this->technician, TicketStatus::Resolved)->create();
        $other = Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();

        $this->actingAs($this->technician);

        $this->get(route('technician.tickets.index'))
            ->assertOk()
            ->assertSee($assigned->ticket_number)
            ->assertSee($resolved->ticket_number)
            ->assertDontSee($other->ticket_number);

        $this->get(route('technician.tickets.index', ['status' => 'resolved']))
            ->assertOk()
            ->assertSee($resolved->ticket_number)
            ->assertDontSee($assigned->ticket_number);

        // Status yang tidak relevan untuk Technician ditolak validasi
        $this->get(route('technician.tickets.index', ['status' => 'open']))->assertSessionHasErrors('status');
    }

    public function test_detail_shows_public_comments_and_internal_notes(): void
    {
        $ticket = Ticket::factory()->assignedTo($this->technician, TicketStatus::InProgress)->create();

        TicketComment::create(['ticket_id' => $ticket->id, 'user_id' => $ticket->reporter_id, 'message' => 'Komentar publik pelapor', 'is_internal' => false]);
        TicketComment::create(['ticket_id' => $ticket->id, 'user_id' => $this->technician->id, 'message' => 'Catatan troubleshooting', 'is_internal' => true]);

        $this->actingAs($this->technician)
            ->get(route('technician.tickets.show', $ticket))
            ->assertOk()
            ->assertSee($ticket->reporter->name)
            ->assertSee('Komentar publik pelapor')
            ->assertSee('Catatan troubleshooting')
            ->assertSee('Catatan internal');
    }

    public function test_technician_cannot_view_unassigned_or_other_technicians_ticket(): void
    {
        $open = Ticket::factory()->create();
        $other = Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();

        $this->actingAs($this->technician);

        $this->get(route('technician.tickets.show', $open))->assertForbidden();
        $this->get(route('technician.tickets.show', $other))->assertForbidden();
    }

    public function test_employee_and_manager_cannot_open_technician_pages(): void
    {
        $ticket = Ticket::factory()->assignedTo($this->technician)->create();

        foreach ([User::factory()->create(), User::factory()->manager()->create()] as $user) {
            $this->actingAs($user)->get(route('technician.dashboard'))->assertForbidden();
            $this->actingAs($user)->get(route('technician.tickets.index'))->assertForbidden();
            $this->actingAs($user)->get(route('technician.tickets.show', $ticket))->assertForbidden();
        }
    }
}
