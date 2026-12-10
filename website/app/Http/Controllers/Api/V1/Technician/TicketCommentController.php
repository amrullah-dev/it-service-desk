<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Technician\TicketCommentRequest;
use App\Http\Resources\TicketCommentResource;
use App\Services\TicketCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/technician/tickets/{id}/comments — komentar publik atau catatan internal.
 *
 * Body: {"message": "...", "is_internal": false}. Validasi sama dengan form website.
 */
class TicketCommentController extends ApiController
{
    public function __construct(
        private readonly TicketCommentService $comments,
    ) {}

    public function store(TicketCommentRequest $request, int $ticket): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);
        $message = $request->validated('message');

        if ($request->boolean('is_internal')) {
            Gate::authorize('writeInternalNote', $ticket);
            $comment = $this->comments->addInternalNote($ticket, $request->user(), $message);
            $flash = 'Catatan internal berhasil disimpan.';
        } else {
            Gate::authorize('comment', $ticket);
            $comment = $this->comments->addPublicComment($ticket, $request->user(), $message);
            $flash = 'Komentar berhasil dikirim.';
        }

        $comment->load('user');

        return $this->respond(new TicketCommentResource($comment), $flash, Response::HTTP_CREATED);
    }
}
