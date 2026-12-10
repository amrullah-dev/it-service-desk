<?php

namespace Tests\Feature\Manager;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Support\TicketActivityFormatter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian tampilan activity log (lama -> baru) dan riwayat penugasan (Task 08 Tahap 2).
 */
class TicketActivityLogDisplayTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
    }

    private function activity(string $action, ?array $old, ?array $new, ?User $actor = null): TicketActivity
    {
        $ticket = Ticket::factory()->create();

        return TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => ($actor ?? $this->manager)->id,
            'action' => $action,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }

    public function test_formatter_describes_reassignment_with_status_and_note(): void
    {
        $activity = $this->activity(
            'reassigned',
            ['status' => 'in_progress', 'technician_id' => 1, 'technician_name' => 'Dimas'],
            ['status' => 'assigned', 'technician_id' => 2, 'technician_name' => 'Agus', 'note' => 'Dimas cuti'],
        );

        $info = app(TicketActivityFormatter::class)->describe($activity, true);

        $this->assertSame('mengganti Technician', $info['summary']);
        $this->assertSame([
            ['Technician', 'Dimas', 'Agus'],
            ['Status', 'In Progress', 'Assigned'],
        ], $info['changes']);
        $this->assertSame('Dimas cuti', $info['note']);

        // Untuk Employee catatan disembunyikan
        $this->assertNull(app(TicketActivityFormatter::class)->describe($activity, false)['note']);
    }

    public function test_formatter_describes_assignment_priority_and_edits(): void
    {
        $formatter = app(TicketActivityFormatter::class);
        $old = Category::factory()->create(['name' => 'Kategori Lama']);
        $new = Category::factory()->create(['name' => 'Kategori Baru']);

        $assigned = $formatter->describe($this->activity('assigned', ['status' => 'open'], ['status' => 'assigned', 'technician_name' => 'Dimas']), true);
        $this->assertSame('menugaskan tiket ke Dimas', $assigned['summary']);
        $this->assertSame([['Status', 'Open', 'Assigned']], $assigned['changes']);

        $priority = $formatter->describe($this->activity('priority_changed', ['priority' => 'medium'], ['priority' => 'critical']), true);
        $this->assertSame([['Prioritas', 'Medium', 'Critical']], $priority['changes']);

        $updated = $formatter->describe($this->activity('updated',
            ['category_id' => $old->id, 'has_attachment' => false, 'description' => 'a'],
            ['category_id' => $new->id, 'has_attachment' => true, 'description' => 'b'],
        ), true);
        $this->assertSame([
            ['Kategori', 'Kategori Lama', 'Kategori Baru'],
            ['Lampiran', 'tidak ada', 'ada'],
            ['Deskripsi', 'versi lama', 'diperbarui'],
        ], $updated['changes']);

        // Tiket dibuat: nilai awal tidak dianggap perubahan
        $created = $formatter->describe($this->activity('created', null, ['status' => 'open', 'title' => 'X']), true);
        $this->assertSame([], $created['changes']);
    }

    public function test_full_flow_shows_readable_history_to_manager(): void
    {
        $first = User::factory()->technician()->create(['name' => 'Teknisi Alfa']);
        $second = User::factory()->technician()->create(['name' => 'Teknisi Beta']);
        $ticket = Ticket::factory()->create(['priority' => TicketPriority::Medium]);

        $this->actingAs($this->manager);
        $this->post(route('manager.tickets.assign', $ticket), ['technician_id' => $first->id, 'note' => 'Mohon cek hari ini']);
        $this->patch(route('manager.tickets.priority', $ticket), ['priority' => 'high']);
        $this->post(route('manager.tickets.assign', $ticket), ['technician_id' => $second->id, 'note' => 'Alfa sedang cuti']);

        $this->get(route('manager.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('menugaskan tiket ke Teknisi Alfa')
            ->assertSee('mengganti Technician')
            ->assertSee('Mohon cek hari ini')
            ->assertSee('Alfa sedang cuti')
            // Riwayat penugasan: yang terbaru aktif, yang lama diganti
            ->assertSee('Riwayat penugasan')
            ->assertSeeInOrder(['Teknisi Beta', 'Aktif', 'Teknisi Alfa', 'Diganti']);
    }

    public function test_employee_sees_history_without_assignment_notes(): void
    {
        $technician = User::factory()->technician()->create(['name' => 'Teknisi Gamma']);
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $technician->id, 'note' => 'CATATAN-RAHASIA-MANAGER']);

        $this->actingAs($ticket->reporter)
            ->get(route('employee.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('menugaskan tiket ke Teknisi Gamma')
            ->assertDontSee('CATATAN-RAHASIA-MANAGER')
            ->assertDontSee('Riwayat penugasan');
    }

    public function test_technician_sees_assignment_note(): void
    {
        $technician = User::factory()->technician()->create();
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $technician->id, 'note' => 'Bawa unit cadangan']);

        $this->actingAs($technician)
            ->get(route('technician.tickets.show', $ticket))
            ->assertSee('Bawa unit cadangan');
    }
}
