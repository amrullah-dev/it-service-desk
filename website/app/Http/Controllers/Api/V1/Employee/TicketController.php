<?php

namespace App\Http\Controllers\Api\V1\Employee;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Employee\TicketRequest;
use App\Http\Requests\Api\V1\TicketListRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\TicketCommentService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * REST API tiket milik Employee (/api/v1/employee/tickets).
 *
 * Dipakai MCP tools buat_tiket, daftar_tiket_saya, dan kelola_tiket_saya.
 * Logika bisnis tetap di TicketService (sama dengan website); controller ini hanya
 * mengambil tiket, memeriksa izin, memanggil service, dan membentuk JSON.
 */
class TicketController extends ApiController
{
    public function __construct(
        private readonly TicketService $tickets,
    ) {}

    /**
     * GET /employee/tickets — daftar tiket milik sendiri, terbaru dulu.
     */
    public function index(TicketListRequest $request): JsonResponse
    {
        // Query selalu dimulai dari relasi user sendiri: tiket orang lain tidak pernah ikut
        $tickets = $request->user()->reportedTickets()
            ->with(['category', 'technician'])
            ->when($request->status(), fn ($query, $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate($request->perPage());

        return $this->respondPaginated($tickets, TicketResource::class, 'Daftar tiket Anda.');
    }

    /**
     * POST /employee/tickets — buat tiket baru (status open).
     */
    public function store(TicketRequest $request): JsonResponse
    {
        Gate::authorize('create', Ticket::class);

        $ticket = $this->tickets->create(
            $request->user(),
            $request->safe()->only(['title', 'description', 'category_id', 'priority']),
        );

        $ticket->load(['category', 'technician']);

        return $this->respond(
            new TicketResource($ticket),
            "Tiket {$ticket->ticket_number} berhasil dibuat.",
            Response::HTTP_CREATED,
        );
    }

    /**
     * GET /employee/tickets/{id} — detail tiket sendiri + komentar publik + riwayat.
     */
    public function show(Request $request, int $ticket, TicketCommentService $comments): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        $ticket->load(['category', 'technician', 'activities' => fn ($query) => $query->with('user')->latest('id')]);

        $resource = (new TicketResource($ticket))
            // Hanya komentar publik: catatan internal tidak pernah diambil dari database
            ->withComments($comments->publicComments($ticket))
            ->withActivities($ticket->activities);

        return $this->respond($resource, "Detail tiket {$ticket->ticket_number}.");
    }

    /**
     * PUT /employee/tickets/{id} — ubah judul, deskripsi, kategori, prioritas (hanya saat open).
     */
    public function update(TicketRequest $request, int $ticket): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        // Pemilik dan status open (TicketPolicy::update); selain open dibalas 403
        Gate::authorize('update', $ticket);

        // Tanpa file baru dan tanpa hapus: lampiran yang ada tetap dipertahankan
        $this->tickets->update(
            $ticket,
            $request->user(),
            $request->safe()->only(['title', 'description', 'category_id', 'priority']),
        );

        $ticket->load(['category', 'technician']);

        return $this->respond(new TicketResource($ticket), "Tiket {$ticket->ticket_number} berhasil diperbarui.");
    }

    /**
     * POST /employee/tickets/{id}/cancel — batalkan tiket (hanya saat open).
     */
    public function cancel(Request $request, int $ticket): JsonResponse
    {
        $ticket = $this->findVisibleTicket($request->user(), $ticket);

        Gate::authorize('cancel', $ticket);

        $this->tickets->cancel($ticket, $request->user());

        $ticket->load(['category', 'technician']);

        return $this->respond(new TicketResource($ticket), "Tiket {$ticket->ticket_number} berhasil dibatalkan.");
    }
}
