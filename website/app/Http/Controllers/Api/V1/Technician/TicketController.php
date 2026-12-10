<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\TicketListRequest;
use App\Http\Resources\TicketResource;
use App\Services\TicketCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REST API tiket yang ditugaskan ke Technician: daftar dan detail.
 *
 * Dipakai MCP tool daftar_tiket_teknisi. Tiket yang tidak (lagi) ditugaskan
 * ke Technician ini dibalas 404.
 */
class TicketController extends ApiController
{
    /**
     * GET /technician/tickets — tiket yang sedang ditugaskan, yang terakhir berubah dulu.
     */
    public function index(TicketListRequest $request): JsonResponse
    {
        // Query selalu dimulai dari relasi user sendiri (technician_id = user ini)
        $tickets = $request->user()->assignedTickets()
            ->with(['category', 'reporter', 'technician'])
            ->when($request->status(), fn ($query, $status) => $query->where('status', $status))
            ->latest('updated_at')
            ->latest('id')
            ->paginate($request->perPage());

        return $this->respondPaginated($tickets, TicketResource::class, 'Daftar tiket yang ditugaskan kepada Anda.');
    }

    /**
     * GET /technician/tickets/{id} — detail + komentar publik dan catatan internal + riwayat.
     */
    public function show(Request $request, int $ticket, TicketCommentService $comments): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        $ticket->load([
            'category',
            'reporter',
            'technician',
            'activities' => fn ($query) => $query->with('user')->latest('id'),
        ]);

        $resource = (new TicketResource($ticket))
            // Technician yang ditugaskan boleh melihat catatan internal
            ->withComments($comments->allComments($ticket))
            ->withActivities($ticket->activities);

        return $this->respond($resource, "Detail tiket {$ticket->ticket_number}.");
    }
}
