<?php

namespace App\Http\Controllers\Api\V1\Employee;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Employee\TicketCommentRequest;
use App\Http\Resources\TicketCommentResource;
use App\Services\TicketCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/employee/tickets/{id}/comments — Employee menambah komentar publik.
 *
 * Validasi memakai TicketCommentRequest yang sama dengan website (message wajib, maks 2000).
 */
class TicketCommentController extends ApiController
{
    public function __construct(
        private readonly TicketCommentService $comments,
    ) {}

    public function store(TicketCommentRequest $request, int $ticket): JsonResponse
    {
        // Tiket orang lain: 404 (lihat keputusan Task 09)
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        // Pemilik dan status belum akhir (TicketPolicy::comment); resolved/cancelled dibalas 403
        Gate::authorize('comment', $ticket);

        $comment = $this->comments->addPublicComment($ticket, $request->user(), $request->validated('message'));
        $comment->load('user');

        return $this->respond(new TicketCommentResource($comment), 'Komentar berhasil dikirim.', Response::HTTP_CREATED);
    }
}
