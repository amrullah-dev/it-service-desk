<?php

namespace Tests\Feature\Manager;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\ManagerDashboardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian dashboard Manager dan monitoring seluruh tiket (Task 07 Tahap 1).
 *
 * Database pengembangan dipakai bersama, jadi assertion berbasis jumlah absolut
 * dihindari; yang dicek adalah selisih atau keberadaan data yang dibuat di test.
 */
class ManagerTicketMonitoringTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
    }

    public function test_status_counts_cover_all_tickets_and_statuses(): void
    {
        $service = app(ManagerDashboardService::class);
        $before = $service->statusCounts();

        Ticket::factory()->count(2)->create();
        Ticket::factory()->assignedTo(User::factory()->technician()->create(), TicketStatus::InProgress)->create();

        $after = $service->statusCounts();

        $this->assertSame(array_keys($before), ['open', 'assigned', 'in_progress', 'resolved', 'cancelled']);
        $this->assertSame(2, $after['open'] - $before['open']);
        $this->assertSame(1, $after['in_progress'] - $before['in_progress']);
        $this->assertSame($before['resolved'], $after['resolved']);
    }

    public function test_unassigned_queue_sorted_by_priority_then_oldest(): void
    {
        $make = function (TicketPriority $priority, int $day) {
            $this->travelTo(now()->setDate(2020, 1, $day)->setTime(8, 0));

            return Ticket::factory()->create(['priority' => $priority]);
        };

        $lowOld = $make(TicketPriority::Low, 1);
        $criticalNew = $make(TicketPriority::Critical, 9);
        $criticalOld = $make(TicketPriority::Critical, 2);
        $assigned = Ticket::factory()->assignedTo(User::factory()->technician()->create())->create(['priority' => TicketPriority::Critical]);

        $ids = app(ManagerDashboardService::class)->unassignedQueue(100)->pluck('id');

        // Urutan relatif tiket yang dibuat di test ini
        $ours = $ids->intersect([$lowOld->id, $criticalNew->id, $criticalOld->id])->values()->all();
        $this->assertSame([$criticalOld->id, $criticalNew->id, $lowOld->id], $ours);
        $this->assertNotContains($assigned->id, $ids);
    }

    public function test_workload_counts_active_tickets_per_technician(): void
    {
        $busy = User::factory()->technician()->create(['name' => 'Teknisi Sibuk']);
        Ticket::factory()->count(2)->assignedTo($busy)->create();
        Ticket::factory()->assignedTo($busy, TicketStatus::InProgress)->create();
        Ticket::factory()->assignedTo($busy, TicketStatus::Resolved)->create();

        $idleInactive = User::factory()->technician()->inactive()->create();

        $workload = app(ManagerDashboardService::class)->technicianWorkload();
        $row = $workload->firstWhere('id', $busy->id);

        $this->assertSame(2, $row->assigned_count);
        $this->assertSame(1, $row->in_progress_count);
        // Technician nonaktif tanpa tiket aktif tidak ditampilkan
        $this->assertNull($workload->firstWhere('id', $idleInactive->id));
    }

    public function test_dashboard_page_renders_for_manager(): void
    {
        $ticket = Ticket::factory()->create(['priority' => TicketPriority::Critical]);

        $this->actingAs($this->manager)
            ->get(route('manager.dashboard'))
            ->assertOk()
            ->assertSee('Perlu penugasan')
            ->assertSee('Beban kerja Technician')
            ->assertSee($ticket->ticket_number);
    }

    public function test_login_redirects_manager_to_real_dashboard(): void
    {
        $this->actingAs($this->manager)
            ->get(route('dashboard'))
            ->assertRedirect(route('manager.dashboard'));
    }

    public function test_ticket_list_filters_by_status_priority_category_and_technician(): void
    {
        $technician = User::factory()->technician()->create();
        $category = Category::factory()->create();

        $target = Ticket::factory()->assignedTo($technician, TicketStatus::InProgress)->create([
            'priority' => TicketPriority::High,
            'category_id' => $category->id,
        ]);
        $otherPriority = Ticket::factory()->assignedTo($technician, TicketStatus::InProgress)->create([
            'priority' => TicketPriority::Low,
            'category_id' => $category->id,
        ]);
        $unassigned = Ticket::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->manager);

        $this->get(route('manager.tickets.index', [
            'status' => 'in_progress',
            'priority' => 'high',
            'category_id' => $category->id,
            'technician' => $technician->id,
        ]))
            ->assertOk()
            ->assertSee($target->ticket_number)
            ->assertDontSee($otherPriority->ticket_number)
            ->assertDontSee($unassigned->ticket_number);

        $this->get(route('manager.tickets.index', ['category_id' => $category->id, 'technician' => 'none']))
            ->assertSee($unassigned->ticket_number)
            ->assertDontSee($target->ticket_number);
    }

    public function test_keyword_search_matches_number_or_title_and_escapes_wildcards(): void
    {
        $byTitle = Ticket::factory()->create(['title' => 'Proyektor ruang rapat mati']);
        $byNumber = Ticket::factory()->create(['ticket_number' => 'TKT-TEST-CARIAKU']);
        $other = Ticket::factory()->create(['title' => 'Mouse rusak']);

        $this->actingAs($this->manager);

        $this->get(route('manager.tickets.index', ['q' => 'proyektor']))
            ->assertSee($byTitle->ticket_number)
            ->assertDontSee($other->ticket_number);

        $this->get(route('manager.tickets.index', ['q' => 'CARIAKU']))
            ->assertSee($byNumber->ticket_number)
            ->assertDontSee($byTitle->ticket_number);

        // "%" dicari sebagai teks biasa, bukan wildcard yang mencocokkan semua tiket
        $this->get(route('manager.tickets.index', ['q' => '%']))
            ->assertOk()
            ->assertDontSee($other->ticket_number);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($this->manager)
            ->get(route('manager.tickets.index', ['status' => 'hilang', 'technician' => $employee->id]))
            ->assertSessionHasErrors(['status', 'technician']);
    }

    public function test_detail_shows_everything_including_internal_notes(): void
    {
        $technician = User::factory()->technician()->create();
        $ticket = Ticket::factory()->assignedTo($technician, TicketStatus::InProgress)->create();
        TicketComment::create(['ticket_id' => $ticket->id, 'user_id' => $technician->id, 'message' => 'Catatan teknis internal', 'is_internal' => true]);

        $this->actingAs($this->manager)
            ->get(route('manager.tickets.show', $ticket))
            ->assertOk()
            ->assertSee($ticket->reporter->name)
            ->assertSee($technician->name)
            ->assertSee('Catatan teknis internal');
    }

    public function test_employee_and_technician_cannot_open_manager_ticket_pages(): void
    {
        $ticket = Ticket::factory()->create();

        foreach ([$ticket->reporter, User::factory()->technician()->create()] as $user) {
            $this->actingAs($user)->get(route('manager.dashboard'))->assertForbidden();
            $this->actingAs($user)->get(route('manager.tickets.index'))->assertForbidden();
            $this->actingAs($user)->get(route('manager.tickets.show', $ticket))->assertForbidden();
        }
    }
}
