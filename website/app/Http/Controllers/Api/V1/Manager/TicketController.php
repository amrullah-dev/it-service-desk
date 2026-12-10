<?php

namespace App\Http\Controllers\Api\V1\Manager;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Manager\AssignTicketRequest;
use App\Http\Requests\Api\V1\Manager\TicketFilterRequest;
use App\Http\Resources\TicketResource;
use App\Models\User;
use App\Services\ManagerTicketSearch;
use App\Services\TicketAssignmentService;
use App\Services\TicketCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * REST API monitoring dan penugasan tiket oleh Manager.
 *
 * - GET  /manager/tickets              : MCP tool monitoring_tiket
 * - GET  /manager/tickets/{id}         : detail lengkap
 * - POST /manager/tickets/{id}/assign  : MCP tool kelola_penugasan_tiket
 *
 * Pencarian memakai ManagerTicketSearch dan penugasan memakai TicketAssignmentService,
 * keduanya sama dengan halaman website Manager.
 */
class TicketController extends ApiController
{
    public function index(TicketFilterRequest $request, ManagerTicketSearch $search): JsonResponse
    {
        $tickets = $search->search($request->filters(), $request->perPage());

        return $this->respondPaginated($tickets, TicketResource::class, 'Daftar seluruh tiket.');
    }

    /**
     * Detail tiket + komentar (publik dan internal) + riwayat aktivitas + riwayat penugasan.
     */
    public function show(Request $request, int $ticket, TicketCommentService $comments): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        $ticket->load([
            'category',
            'reporter',
            'technician',
            'activities' => fn ($query) => $query->with('user')->latest('id'),
            'assignments' => fn ($query) => $query->with(['technician', 'assignedBy'])->latest('id'),
        ]);

        $resource = (new TicketResource($ticket))
            ->withComments($comments->allComments($ticket))
            ->withActivities($ticket->activities);

        return $this->respond($resource, "Detail tiket {$ticket->ticket_number}.");
    }

    /**
     * Tugaskan Technician pertama kali (open -> assigned) atau ganti Technician
     * (in_progress kembali ke assigned, catatan wajib).
     */
    public function assign(AssignTicketRequest $request, int $ticket, TicketAssignmentService $assignments): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        // Tiket resolved/cancelled tidak bisa ditugaskan lagi (TicketPolicy::assign): 403
        Gate::authorize('assign', $ticket);

        $technician = User::query()->findOrFail($request->validated('technician_id'));
        $isReassign = $ticket->technician_id !== null;

        // Pelanggaran aturan di service (misalnya catatan kosong saat ganti) menjadi 422
        $assignments->assign($ticket, $request->user(), $technician, $request->validated('note'));

        $ticket->load([
            'category',
            'reporter',
            'technician',
            'assignments' => fn ($query) => $query->with(['technician', 'assignedBy'])->latest('id'),
        ]);

        $message = $isReassign
            ? "Technician tiket {$ticket->ticket_number} diganti ke {$technician->name}."
            : "Tiket {$ticket->ticket_number} ditugaskan ke {$technician->name}.";

        return $this->respond(new TicketResource($ticket), $message);
    }
}
