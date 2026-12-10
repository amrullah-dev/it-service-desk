<?php

namespace App\Http\Controllers\Manager;

use App\Enums\TicketPriority;
use App\Exceptions\TicketActionNotAllowedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manager\AssignTicketRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Aksi workflow tiket oleh Manager: tugaskan/ganti Technician dan ubah prioritas.
 */
class TicketWorkflowController extends Controller
{
    public function __construct(
        private readonly TicketAssignmentService $assignments,
    ) {}

    /**
     * POST /manager/tickets/{ticket}/assign
     */
    public function assign(AssignTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('assign', $ticket);

        $technician = User::query()->findOrFail($request->validated('technician_id'));
        $isReassign = $ticket->technician_id !== null;

        try {
            $this->assignments->assign($ticket, $request->user(), $technician, $request->validated('note'));
        } catch (TicketActionNotAllowedException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $message = $isReassign
            ? "Technician tiket {$ticket->ticket_number} diganti ke {$technician->name}."
            : "Tiket {$ticket->ticket_number} ditugaskan ke {$technician->name}.";

        return redirect()->route('manager.tickets.show', $ticket)->with('success', $message);
    }

    /**
     * PATCH /manager/tickets/{ticket}/priority
     */
    public function updatePriority(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('changePriority', $ticket);

        $validated = $request->validate(
            ['priority' => ['required', Rule::enum(TicketPriority::class)]],
            ['priority.required' => 'Prioritas wajib dipilih.', 'priority.enum' => 'Prioritas tidak valid.'],
        );

        $priority = TicketPriority::from($validated['priority']);

        try {
            $this->assignments->changePriority($ticket, $request->user(), $priority);
        } catch (TicketActionNotAllowedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('manager.tickets.show', $ticket)
            ->with('success', "Prioritas tiket {$ticket->ticket_number} menjadi {$priority->label()}.");
    }
}
