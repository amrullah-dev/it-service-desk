<?php

namespace Tests\Feature\Employee;

use App\Enums\TicketStatus;
use App\Exceptions\TicketActionNotAllowedException;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\TicketCommentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian komentar publik Employee pada tiket miliknya.
 */
class EmployeeTicketCommentTest extends TestCase
{
    use DatabaseTransactions;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->employee = User::factory()->create();
    }

    private function ownTicket(TicketStatus $status = TicketStatus::Open): Ticket
    {
        return Ticket::factory()->create([
            'reporter_id' => $this->employee->id,
            'status' => $status,
        ]);
    }

    public function test_employee_can_comment_on_own_open_assigned_and_in_progress_tickets(): void
    {
        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress] as $status) {
            $ticket = $this->ownTicket($status);

            $this->actingAs($this->employee)
                ->post(route('employee.tickets.comments.store', $ticket), ['message' => "Komentar saat {$status->value}"])
                ->assertRedirect(route('employee.tickets.show', $ticket).'#komentar');

            $comment = TicketComment::where('ticket_id', $ticket->id)->sole();
            $this->assertSame($this->employee->id, $comment->user_id);
            $this->assertFalse($comment->is_internal);
            $this->assertSame("Komentar saat {$status->value}", $comment->message);
        }
    }

    public function test_comment_is_rejected_on_resolved_and_cancelled_tickets(): void
    {
        foreach ([TicketStatus::Resolved, TicketStatus::Cancelled] as $status) {
            $ticket = $this->ownTicket($status);

            $this->actingAs($this->employee)
                ->post(route('employee.tickets.comments.store', $ticket), ['message' => 'Halo'])
                ->assertForbidden();

            // Form tidak tampil, diganti keterangan komentar ditutup
            $this->get(route('employee.tickets.show', $ticket))
                ->assertOk()
                ->assertDontSee('Kirim komentar')
                ->assertSee('Komentar ditutup');
        }

        $this->assertSame(0, TicketComment::whereIn('ticket_id', Ticket::where('reporter_id', $this->employee->id)->pluck('id'))->count());
    }

    public function test_service_also_rejects_comment_on_terminal_ticket(): void
    {
        // Pengaman kedua jika Service dipanggil tanpa Policy (misalnya dari API nanti)
        $this->expectException(TicketActionNotAllowedException::class);

        app(TicketCommentService::class)->addPublicComment($this->ownTicket(TicketStatus::Resolved), $this->employee, 'Halo');
    }

    public function test_employee_cannot_comment_on_other_employees_ticket(): void
    {
        $other = Ticket::factory()->create();

        $this->actingAs($this->employee)
            ->post(route('employee.tickets.comments.store', $other), ['message' => 'Halo'])
            ->assertForbidden();

        $this->assertSame(0, TicketComment::where('ticket_id', $other->id)->count());
    }

    public function test_message_is_required_and_limited(): void
    {
        $ticket = $this->ownTicket();
        $this->actingAs($this->employee);

        $this->post(route('employee.tickets.comments.store', $ticket), ['message' => ''])
            ->assertSessionHasErrors(['message' => 'Komentar wajib diisi.']);

        $this->post(route('employee.tickets.comments.store', $ticket), ['message' => str_repeat('a', 2001)])
            ->assertSessionHasErrors('message');

        $this->assertSame(0, TicketComment::where('ticket_id', $ticket->id)->count());
    }

    public function test_detail_shows_public_comments_but_never_internal_notes(): void
    {
        $ticket = $this->ownTicket(TicketStatus::InProgress);
        $technician = User::factory()->technician()->create();

        TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $technician->id,
            'message' => 'Sedang saya cek kabelnya.',
            'is_internal' => false,
        ]);
        TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $technician->id,
            'message' => 'CATATAN-INTERNAL-RAHASIA',
            'is_internal' => true,
        ]);

        $this->actingAs($this->employee)
            ->get(route('employee.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Sedang saya cek kabelnya.')
            ->assertDontSee('CATATAN-INTERNAL-RAHASIA');
    }

    public function test_comment_html_is_escaped(): void
    {
        $ticket = $this->ownTicket();

        $this->actingAs($this->employee)
            ->post(route('employee.tickets.comments.store', $ticket), ['message' => '<script>alert(1)</script>']);

        $this->get(route('employee.tickets.show', $ticket))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_technician_and_manager_cannot_use_employee_comment_route(): void
    {
        $ticket = $this->ownTicket();

        foreach ([User::factory()->technician()->create(), User::factory()->manager()->create()] as $user) {
            $this->actingAs($user)
                ->post(route('employee.tickets.comments.store', $ticket), ['message' => 'Halo'])
                ->assertForbidden();
        }
    }
}
