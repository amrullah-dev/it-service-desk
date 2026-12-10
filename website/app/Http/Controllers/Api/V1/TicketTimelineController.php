<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Resources\TicketActivityResource;
use App\Http\Resources\TicketCommentResource;
use App\Services\TicketCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint shared (semua role) untuk komentar dan riwayat satu tiket:
 * - GET /tickets/{id}/comments
 * - GET /tickets/{id}/activities
 *
 * Akses ke tiket tetap dicek per role lewat findVisibleTicket (di luar hak lihat: 404).
 */
class TicketTimelineController extends ApiController
{
    /**
     * Employee hanya mendapat komentar publik; Technician yang ditugaskan dan Manager
     * mendapat komentar publik dan catatan internal.
     */
    public function comments(Request $request, int $ticket, TicketCommentService $comments): JsonResponse
    {
        $user = $request->user();
        $ticket = $this->findVisibleTicket($user, $ticket);

        $list = $user->hasRole(UserRole::Employee)
            ? $comments->publicComments($ticket)
            : $comments->allComments($ticket);

        return $this->respond(
            TicketCommentResource::collection($list),
            "Komentar tiket {$ticket->ticket_number}.",
        );
    }

    /**
     * Riwayat aktivitas terbaru dulu. Catatan penugasan disembunyikan untuk Employee
     * oleh TicketActivityResource.
     */
    public function activities(Request $request, int $ticket): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        $activities = $ticket->activities()->with('user')->latest('id')->get();

        return $this->respond(
            TicketActivityResource::collection($activities),
            "Riwayat aktivitas tiket {$ticket->ticket_number}.",
        );
    }
}
