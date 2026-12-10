<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\TicketCommentRequest;
use App\Models\Ticket;
use App\Services\TicketCommentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Employee menambahkan komentar publik pada tiket miliknya.
 */
class TicketCommentController extends Controller
{
    public function __construct(
        private readonly TicketCommentService $comments,
    ) {}

    public function store(TicketCommentRequest $request, Ticket $ticket): RedirectResponse
    {
        // Pemilik tiket dan status belum akhir (lihat TicketPolicy::comment)
        Gate::authorize('comment', $ticket);

        $this->comments->addPublicComment($ticket, $request->user(), $request->validated('message'));

        return redirect()
            ->to(route('employee.tickets.show', $ticket).'#komentar')
            ->with('success', 'Komentar berhasil dikirim.');
    }
}
