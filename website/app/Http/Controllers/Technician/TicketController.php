<?php

namespace App\Http\Controllers\Technician;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\TechnicianDashboardService;
use App\Services\TicketCommentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Halaman tiket yang ditugaskan ke Technician: daftar dan detail.
 * Aksi (mulai penanganan, komentar, selesaikan) menyusul di Task 06 Tahap 2.
 */
class TicketController extends Controller
{
    /**
     * Daftar tiket yang sedang ditugaskan ke Technician yang login, bisa difilter per status.
     */
    public function index(Request $request): View
    {
        // Filter hanya status yang mungkin dimiliki tiket Technician
        $statusValues = array_map(fn ($status) => $status->value, TechnicianDashboardService::COUNTED_STATUSES);

        $validated = $request->validate([
            'status' => ['nullable', Rule::in($statusValues)],
        ]);

        // Query selalu dibatasi ke tiket milik Technician sendiri (technician_id)
        $tickets = $request->user()->assignedTickets()
            ->with(['category', 'reporter:id,name'])
            ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest('updated_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('technician.tickets.index', [
            'tickets' => $tickets,
            'statuses' => TechnicianDashboardService::COUNTED_STATUSES,
            'currentStatus' => $validated['status'] ?? null,
        ]);
    }

    /**
     * Detail tiket beserta komentar (publik dan internal) serta riwayat aktivitas.
     */
    public function show(Ticket $ticket, TicketCommentService $comments): View
    {
        // Hanya Technician yang sedang ditugaskan (lihat TicketPolicy::view)
        Gate::authorize('view', $ticket);

        $ticket->load([
            'category',
            'reporter:id,name,email',
            'activities' => fn ($query) => $query->with('user')->latest('id'),
        ]);

        return view('technician.tickets.show', [
            'ticket' => $ticket,
            'comments' => $comments->allComments($ticket),
        ]);
    }
}
