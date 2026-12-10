<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\User;
use App\Notifications\TicketEventNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Notifikasi lonceng: siapa menerima apa, serta endpoint feed/tandai dibaca.
 */
class NotificationTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    private User $employee;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
        $this->employee = User::factory()->create();
        $this->technician = User::factory()->technician()->create(['name' => 'Teknisi Satu']);
    }

    /**
     * @return list<string>
     */
    private function events(User $user): array
    {
        return $user->notifications()->get()->pluck('data.event')->all();
    }

    public function test_new_ticket_notifies_active_managers_only(): void
    {
        $inactiveManager = User::factory()->manager()->inactive()->create();
        $category = Category::factory()->create();

        $this->actingAs($this->employee)->post(route('employee.tickets.store'), [
            'title' => 'Printer macet',
            'description' => 'Kertas tersangkut di lantai 2.',
            'category_id' => $category->id,
            'priority' => 'medium',
        ])->assertRedirect();

        $ticket = Ticket::where('reporter_id', $this->employee->id)->sole();
        $notification = $this->manager->notifications()->sole();

        $this->assertSame(TicketEventNotification::CREATED, $notification->data['event']);
        $this->assertSame($ticket->ticket_number, $notification->data['ticket_number']);
        $this->assertSame(route('manager.tickets.show', $ticket, absolute: false), $notification->data['url']);
        $this->assertSame([], $this->events($inactiveManager));
        $this->assertSame([], $this->events($this->employee), 'pelaku tidak menerima notifikasi');
    }

    public function test_assign_and_reassign_notify_technicians_and_reporter(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id]);
        $second = User::factory()->technician()->create(['name' => 'Teknisi Dua']);

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $this->technician->id]);

        $techNotification = $this->technician->notifications()->sole();
        $this->assertSame(TicketEventNotification::ASSIGNED, $techNotification->data['event']);
        $this->assertSame(route('technician.tickets.show', $ticket, absolute: false), $techNotification->data['url']);
        $this->assertSame([TicketEventNotification::STATUS_CHANGED], $this->events($this->employee));
        $this->assertSame(route('employee.tickets.show', $ticket, absolute: false), $this->employee->notifications()->sole()->data['url']);
        $this->assertSame([], $this->events($this->manager));

        $this->post(route('manager.tickets.assign', $ticket), ['technician_id' => $second->id, 'note' => 'Pindah shift']);

        $this->assertSame([TicketEventNotification::ASSIGNED], $this->events($second));
        $this->assertContains(TicketEventNotification::UNASSIGNED, $this->events($this->technician));
        $this->assertCount(2, $this->events($this->employee));
    }

    public function test_start_and_resolve_notify_reporter(): void
    {
        $ticket = Ticket::factory()->assignedTo($this->technician)->create(['reporter_id' => $this->employee->id]);

        $this->actingAs($this->technician)->post(route('technician.tickets.start', $ticket));
        $this->post(route('technician.tickets.resolve', $ticket), ['resolution_note' => 'Kabel diganti.']);

        $titles = $this->employee->notifications()->get()->pluck('data.title')->all();
        $this->assertEqualsCanonicalizing(['Tiket Anda sedang ditangani', 'Tiket Anda sudah selesai'], $titles);
        $this->assertSame([], $this->events($this->technician));
    }

    public function test_comment_recipients_and_internal_notes_never_reach_employee(): void
    {
        $ticket = Ticket::factory()->assignedTo($this->technician, TicketStatus::InProgress)->create(['reporter_id' => $this->employee->id]);
        TicketAssignment::create([
            'ticket_id' => $ticket->id,
            'technician_id' => $this->technician->id,
            'assigned_by' => $this->manager->id,
            'assigned_at' => now(),
        ]);

        // Komentar publik Employee -> Technician
        $this->actingAs($this->employee)->post(route('employee.tickets.comments.store', $ticket), ['message' => 'Masih error']);
        $this->assertSame([TicketEventNotification::COMMENTED], $this->events($this->technician));
        $this->assertSame([], $this->events($this->employee));

        // Catatan internal Technician -> Manager yang menugaskan, bukan Employee
        $this->actingAs($this->technician)->post(route('technician.tickets.comments.store', $ticket), [
            'message' => 'Cek PSU', 'is_internal' => '1',
        ]);
        $this->assertSame('Catatan internal baru', $this->manager->notifications()->sole()->data['title']);
        $this->assertSame([], $this->events($this->employee));

        // Isi komentar tidak pernah disalin ke notifikasi
        $this->assertStringNotContainsString('Cek PSU', $this->manager->notifications()->sole()->data['message']);
    }

    public function test_feed_read_and_read_all_only_touch_own_notifications(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id]);
        $notifier = app(\App\Services\TicketNotifier::class);
        $notifier->ticketAssigned($ticket, $this->manager, $this->technician, null);
        $notifier->ticketCreated($ticket, $this->employee);

        $mine = $this->technician->notifications()->sole();
        $others = $this->employee->notifications()->sole();

        $this->actingAs($this->technician)
            ->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'Tiket ditugaskan ke Anda');

        // Notifikasi milik orang lain: 404 dan tidak berubah
        $this->postJson(route('notifications.read', $others->id))->assertNotFound();
        $this->assertNull($others->fresh()->read_at);

        $this->postJson(route('notifications.read', $mine->id))
            ->assertOk()
            ->assertJsonPath('data.url', route('technician.tickets.show', $ticket, absolute: false));
        $this->assertNotNull($mine->fresh()->read_at);

        // Tanpa JavaScript: redirect langsung ke tiket
        $mine->update(['read_at' => null]);
        $this->post(route('notifications.read', $mine->id))
            ->assertRedirect(route('technician.tickets.show', $ticket, absolute: false));

        $mine->update(['read_at' => null]);
        $this->postJson(route('notifications.read-all'))->assertOk();
        $this->assertSame(0, $this->technician->unreadNotifications()->count());
        $this->assertNull($others->fresh()->read_at);
    }

    public function test_bell_and_notification_page_render(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id]);
        app(\App\Services\TicketNotifier::class)->ticketAssigned($ticket, $this->manager, $this->technician, null);

        $this->actingAs($this->technician)
            ->get(route('technician.dashboard'))
            ->assertOk()
            ->assertSee('data-notifications', false)
            ->assertSee('Notifikasi, 1 belum dibaca')
            ->assertSee('name="csrf-token"', false);

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Tiket ditugaskan ke Anda')
            ->assertSee($ticket->ticket_number);
    }

    public function test_guest_cannot_use_notification_endpoints(): void
    {
        $this->getJson(route('notifications.feed'))->assertUnauthorized();
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }
}
