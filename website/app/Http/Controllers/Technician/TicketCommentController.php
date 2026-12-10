<?php

namespace App\Http\Controllers\Technician;

use App\Http\Controllers\Controller;
use App\Http\Requests\Technician\TicketCommentRequest;
use App\Models\Ticket;
use App\Services\TicketCommentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Technician menambahkan komentar publik atau catatan internal.
 */
class TicketCommentController extends Controller
{
    public function __construct(
        private readonly TicketCommentService $comments,
    ) {}

    public function store(TicketCommentRequest $request, Ticket $ticket): RedirectResponse
    {
        $message = $request->validated('message');

        if ($request->boolean('is_internal')) {
            Gate::authorize('writeInternalNote', $ticket);
            $this->comments->addInternalNote($ticket, $request->user(), $message);
            $flash = 'Catatan internal berhasil disimpan.';
        } else {
            Gate::authorize('comment', $ticket);
            $this->comments->addPublicComment($ticket, $request->user(), $message);
            $flash = 'Komentar berhasil dikirim.';
        }

        return redirect()
            ->to(route('technician.tickets.show', $ticket).'#komentar')
            ->with('success', $flash);
    }
}
