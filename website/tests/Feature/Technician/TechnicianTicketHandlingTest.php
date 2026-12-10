<?php

namespace Tests\Feature\Technician;

use App\Enums\TicketStatus;
use App\Exceptions\TicketActionNotAllowedException;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\TicketCommentService;
use App\Services\TicketHandlingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian aksi Technician (Task 06 Tahap 2): mulai penanganan, komentar/catatan internal, selesaikan.
 */
class TechnicianTicketHandlingTest extends TestCase
{
    use DatabaseTransactions;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->technician = User::factory()->technician()->create();
    }

    private function assigned(TicketStatus $status = TicketStatus::Assigned): Ticket
    {
        return Ticket::factory()->assignedTo($this->technician, $status)->create();
    }

    // ---- Mulai penanganan ----

    public function test_technician_can_start_handling_assigned_ticket(): void
    {
        $ticket = $this->assigned();

        $this->actingAs($this->technician)
            ->post(route('technician.tickets.start', $ticket))
            ->assertRedirect(route('technician.tickets.show', $ticket));

        $this->assertSame(TicketStatus::InProgress, $ticket->refresh()->status);

        $activity = TicketActivity::where('ticket_id', $ticket->id)->where('action', 'started')->sole();
        $this->assertSame($this->technician->id, $activity->user_id);
        $this->assertSame(['status' => 'assigned'], $activity->old_values);
        $this->assertSame(['status' => 'in_progress'], $activity->new_values);
    }

    public function test_start_handling_is_rejected_when_not_assigned_status_or_not_own_ticket(): void
    {
        $this->actingAs($this->technician);

        foreach ([TicketStatus::InProgress, TicketStatus::Resolved] as $status) {
            $this->post(route('technician.tickets.start', $this->assigned($status)))->assertForbidden();
        }

        $other = Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();
        $this->post(route('technician.tickets.start', $other))->assertForbidden();
        $this->assertSame(TicketStatus::Assigned, $other->refresh()->status);
    }

    public function test_service_rechecks_status_and_technician(): void
    {
        $service = app(TicketHandlingService::class);

        // Status sudah berubah (misalnya request ganda): ditolak di Service
        $ticket = $this->assigned(TicketStatus::InProgress);
        try {
            $service->startHandling($ticket, $this->technician);
            $this->fail('Seharusnya ditolak karena status sudah in_progress.');
        } catch (TicketActionNotAllowedException) {
            $this->assertSame(0, TicketActivity::where('ticket_id', $ticket->id)->count());
        }

        // Technician lain memanggil Service langsung tanpa Policy
        $this->expectException(TicketActionNotAllowedException::class);
        $service->resolve($ticket, User::factory()->technician()->create(), 'Selesai');
    }

    // ---- Selesaikan ----

    public function test_technician_can_resolve_in_progress_ticket_with_note(): void
    {
        $this->travelTo(now()->setDate(2031, 8, 1)->setTime(14, 30));
        $ticket = $this->assigned(TicketStatus::InProgress);

        $this->actingAs($this->technician)
            ->post(route('technician.tickets.resolve', $ticket), ['resolution_note' => 'Kabel power diganti.'])
            ->assertRedirect(route('technician.tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame(TicketStatus::Resolved, $ticket->status);
        $this->assertSame('Kabel power diganti.', $ticket->resolution_note);
        $this->assertSame('2031-08-01 14:30', $ticket->resolved_at->format('Y-m-d H:i'));
        $this->assertTrue(TicketActivity::where('ticket_id', $ticket->id)->where('action', 'resolved')->exists());
    }

    public function test_resolve_requires_note(): void
    {
        $ticket = $this->assigned(TicketStatus::InProgress);

        $this->actingAs($this->technician)
            ->post(route('technician.tickets.resolve', $ticket), ['resolution_note' => ''])
            ->assertSessionHasErrors(['resolution_note' => 'Catatan penyelesaian wajib diisi.']);

        $this->post(route('technician.tickets.resolve', $ticket), ['resolution_note' => str_repeat('a', 5001)])
            ->assertSessionHasErrors('resolution_note');

        $this->assertSame(TicketStatus::InProgress, $ticket->refresh()->status);
    }

    public function test_resolve_is_rejected_from_assigned_status(): void
    {
        $ticket = $this->assigned();

        $this->actingAs($this->technician)
            ->post(route('technician.tickets.resolve', $ticket), ['resolution_note' => 'Selesai'])
            ->assertForbidden();

        $this->assertSame(TicketStatus::Assigned, $ticket->refresh()->status);
    }

    public function test_resolved_ticket_is_visible_to_reporter_with_resolution_note(): void
    {
        $ticket = $this->assigned(TicketStatus::InProgress);

        $this->actingAs($this->technician)
            ->post(route('technician.tickets.resolve', $ticket), ['resolution_note' => 'Driver printer diperbarui.']);

        $this->actingAs($ticket->reporter)
            ->get(route('employee.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Driver printer diperbarui.')
            ->assertSee('menyelesaikan tiket');
    }

    // ---- Tampilan tombol ----

    public function test_detail_shows_buttons_matching_status(): void
    {
        $this->actingAs($this->technician);

        $this->get(route('technician.tickets.show', $this->assigned()))
            ->assertSee('Mulai penanganan')
            ->assertDontSee('Catatan penyelesaian');

        $this->get(route('technician.tickets.show', $this->assigned(TicketStatus::InProgress)))
            ->assertDontSee('Mulai penanganan')
            ->assertSee('Catatan penyelesaian');

        $this->get(route('technician.tickets.show', $this->assigned(TicketStatus::Resolved)))
            ->assertDontSee('Mulai penanganan')
            ->assertDontSee('Catatan penyelesaian')
            ->assertSee('Komentar ditutup');
    }

    public function test_dashboard_and_list_show_action_buttons_per_status(): void
    {
        // Regresi: tombol Mulai penanganan sebelumnya hanya ada di halaman detail
        $assigned = $this->assigned();
        $inProgress = $this->assigned(TicketStatus::InProgress);

        $this->actingAs($this->technician);

        foreach ([route('technician.dashboard'), route('technician.tickets.index')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee(route('technician.tickets.start', $assigned), false)
                ->assertSee('Mulai penanganan')
                ->assertDontSee(route('technician.tickets.start', $inProgress), false)
                ->assertSee(route('technician.tickets.show', $inProgress).'#selesaikan', false);
        }

        // Tombol di dashboard benar-benar memulai penanganan
        $this->post(route('technician.tickets.start', $assigned))
            ->assertRedirect(route('technician.tickets.show', $assigned));
        $this->assertSame(TicketStatus::InProgress, $assigned->refresh()->status);
    }

    // ---- Komentar dan catatan internal ----

    public function test_technician_can_post_public_comment_and_internal_note(): void
    {
        $ticket = $this->assigned();
        $this->actingAs($this->technician);

        $this->post(route('technician.tickets.comments.store', $ticket), ['message' => 'Saya akan datang jam 10.'])
            ->assertRedirect(route('technician.tickets.show', $ticket).'#komentar');
        $this->post(route('technician.tickets.comments.store', $ticket), ['message' => 'Kemungkinan PSU rusak.', 'is_internal' => '1']);

        $comments = TicketComment::where('ticket_id', $ticket->id)->orderBy('id')->get();
        $this->assertSame([false, true], $comments->pluck('is_internal')->all());

        // Pelapor hanya melihat komentar publik
        $this->actingAs($ticket->reporter)
            ->get(route('employee.tickets.show', $ticket))
            ->assertSee('Saya akan datang jam 10.')
            ->assertDontSee('Kemungkinan PSU rusak.');
    }

    public function test_comment_is_rejected_on_resolved_ticket_and_other_technicians_ticket(): void
    {
        $this->actingAs($this->technician);

        $resolved = $this->assigned(TicketStatus::Resolved);
        $this->post(route('technician.tickets.comments.store', $resolved), ['message' => 'Halo'])->assertForbidden();
        $this->post(route('technician.tickets.comments.store', $resolved), ['message' => 'Halo', 'is_internal' => '1'])->assertForbidden();

        $other = Ticket::factory()->assignedTo(User::factory()->technician()->create())->create();
        $this->post(route('technician.tickets.comments.store', $other), ['message' => 'Halo', 'is_internal' => '1'])->assertForbidden();

        $this->assertSame(0, TicketComment::whereIn('ticket_id', [$resolved->id, $other->id])->count());
    }

    public function test_employee_cannot_write_internal_note_even_via_service(): void
    {
        $ticket = Ticket::factory()->create();

        $this->expectException(TicketActionNotAllowedException::class);
        app(TicketCommentService::class)->addInternalNote($ticket, $ticket->reporter, 'Rahasia');
    }

    public function test_employee_comment_route_ignores_is_internal_flag(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($ticket->reporter)
            ->post(route('employee.tickets.comments.store', $ticket), ['message' => 'Halo', 'is_internal' => '1']);

        $this->assertFalse(TicketComment::where('ticket_id', $ticket->id)->sole()->is_internal);
    }

    public function test_employee_and_manager_cannot_use_technician_actions(): void
    {
        $ticket = $this->assigned();

        foreach ([$ticket->reporter, User::factory()->manager()->create()] as $user) {
            $this->actingAs($user)->post(route('technician.tickets.start', $ticket))->assertForbidden();
            $this->actingAs($user)->post(route('technician.tickets.resolve', $ticket), ['resolution_note' => 'x'])->assertForbidden();
            $this->actingAs($user)->post(route('technician.tickets.comments.store', $ticket), ['message' => 'x'])->assertForbidden();
        }

        $this->assertSame(TicketStatus::Assigned, $ticket->refresh()->status);
    }
}
