<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Technician\HandlingRequest;
use App\Http\Requests\Technician\ResolveTicketRequest;
use App\Http\Resources\TicketCommentResource;
use App\Http\Resources\TicketResource;
use App\Services\TicketCommentService;
use App\Services\TicketHandlingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * REST API aksi penanganan oleh Technician.
 *
 * - PATCH /technician/tickets/{id}/handling : MCP tool update_penanganan_tiket
 * - POST  /technician/tickets/{id}/resolve  : MCP tool selesaikan_tiket
 *
 * Aturan workflow tetap di TicketHandlingService (mengunci baris tiket dan cek ulang status).
 */
class TicketHandlingController extends ApiController
{
    public function __construct(
        private readonly TicketHandlingService $handling,
        private readonly TicketCommentService $comments,
    ) {}

    /**
     * action=start : assigned -> in_progress, dibalas tiket terbaru (200).
     * action=note  : catatan internal progres, dibalas catatan yang dibuat (201).
     */
    public function update(HandlingRequest $request, int $ticket): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        if ($request->isStart()) {
            // Hanya saat status assigned (TicketPolicy::startHandling); selain itu 403
            Gate::authorize('startHandling', $ticket);

            $this->handling->startHandling($ticket, $request->user());
            $ticket->load(['category', 'reporter', 'technician']);

            return $this->respond(new TicketResource($ticket), "Penanganan tiket {$ticket->ticket_number} dimulai.");
        }

        // Catatan internal hanya selama tiket belum berstatus akhir (TicketPolicy::writeInternalNote)
        Gate::authorize('writeInternalNote', $ticket);

        $note = $this->comments->addInternalNote($ticket, $request->user(), $request->validated('note'));
        $note->load('user');

        return $this->respond(new TicketCommentResource($note), 'Catatan penanganan berhasil disimpan.', Response::HTTP_CREATED);
    }

    /**
     * in_progress -> resolved, dengan catatan penyelesaian wajib (validasi sama dengan website).
     */
    public function resolve(ResolveTicketRequest $request, int $ticket): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        Gate::authorize('resolve', $ticket);

        $this->handling->resolve($ticket, $request->user(), $request->validated('resolution_note'));
        $ticket->load(['category', 'reporter', 'technician']);

        return $this->respond(new TicketResource($ticket), "Tiket {$ticket->ticket_number} berhasil diselesaikan.");
    }
}
