<?php

namespace App\Http\Controllers\Technician;

use App\Http\Controllers\Controller;
use App\Http\Requests\Technician\ResolveTicketRequest;
use App\Models\Ticket;
use App\Services\TicketHandlingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Aksi penanganan oleh Technician: mulai penanganan dan menyelesaikan tiket.
 */
class TicketHandlingController extends Controller
{
    public function __construct(
        private readonly TicketHandlingService $handling,
    ) {}

    /**
     * assigned -> in_progress
     */
    public function start(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('startHandling', $ticket);

        $this->handling->startHandling($ticket, $request->user());

        return redirect()
            ->route('technician.tickets.show', $ticket)
            ->with('success', "Penanganan tiket {$ticket->ticket_number} dimulai.");
    }

    /**
     * in_progress -> resolved
     */
    public function resolve(ResolveTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('resolve', $ticket);

        $this->handling->resolve($ticket, $request->user(), $request->validated('resolution_note'));

        return redirect()
            ->route('technician.tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} berhasil diselesaikan.");
    }
}
