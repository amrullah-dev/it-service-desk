<?php

namespace Tests\Feature\Employee;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\EmployeeDashboardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian dashboard Employee: ringkasan per status dan tiket terbaru.
 */
class EmployeeDashboardTest extends TestCase
{
    use DatabaseTransactions;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->employee = User::factory()->create();
    }

    public function test_status_counts_only_include_own_tickets_and_fill_missing_statuses(): void
    {
        Ticket::factory()->count(2)->create(['reporter_id' => $this->employee->id]);
        Ticket::factory()->create(['reporter_id' => $this->employee->id, 'status' => TicketStatus::Cancelled]);
        // Tiket Employee lain tidak boleh ikut terhitung
        Ticket::factory()->count(3)->create();

        $counts = app(EmployeeDashboardService::class)->statusCounts($this->employee);

        $this->assertSame([
            'open' => 2,
            'assigned' => 0,
            'in_progress' => 0,
            'resolved' => 0,
            'cancelled' => 1,
        ], $counts);
    }

    public function test_dashboard_shows_counts_and_five_latest_own_tickets(): void
    {
        $this->travelTo(now()->setDate(2031, 6, 1)->setTime(8, 0));
        $oldest = Ticket::factory()->create(['reporter_id' => $this->employee->id]);

        // Lima tiket yang lebih baru, masing-masing selisih satu jam
        $newer = collect(range(1, 5))->map(function (int $hour) {
            $this->travelTo(now()->setDate(2031, 6, 1)->setTime(8 + $hour, 0));

            return Ticket::factory()->create(['reporter_id' => $this->employee->id]);
        });

        $other = Ticket::factory()->create();

        $response = $this->actingAs($this->employee)->get(route('employee.dashboard'));

        $response->assertOk()
            ->assertViewHas('total', 6)
            ->assertSee('Tiket terbaru')
            ->assertDontSee($oldest->ticket_number)
            ->assertDontSee($other->ticket_number);

        // Urutan terbaru dulu
        $response->assertSeeInOrder($newer->reverse()->pluck('ticket_number')->all());
    }

    public function test_dashboard_with_no_tickets_shows_empty_state(): void
    {
        $this->actingAs($this->employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertViewHas('total', 0)
            ->assertSee('Anda belum punya tiket.');
    }

    public function test_stat_cards_link_to_filtered_ticket_list(): void
    {
        $this->actingAs($this->employee)
            ->get(route('employee.dashboard'))
            ->assertSee(route('employee.tickets.index', ['status' => 'in_progress']), false);
    }

    public function test_login_redirects_employee_to_real_dashboard(): void
    {
        $this->actingAs($this->employee)
            ->get(route('dashboard'))
            ->assertRedirect(route('employee.dashboard'));
    }

    public function test_technician_and_manager_cannot_open_employee_dashboard(): void
    {
        foreach ([User::factory()->technician()->create(), User::factory()->manager()->create()] as $user) {
            $this->actingAs($user)->get(route('employee.dashboard'))->assertForbidden();
        }
    }
}
