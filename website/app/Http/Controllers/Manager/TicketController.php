<?php

namespace App\Http\Controllers\Manager;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manager\TicketFilterRequest;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ManagerTicketSearch;
use App\Services\TicketAssignmentService;
use App\Services\TicketCommentService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Monitoring seluruh tiket oleh Manager: daftar (filter dan cari) serta detail (baca saja).
 * Penugasan Technician dan ubah prioritas ditambahkan di Task 08.
 */
class TicketController extends Controller
{
    public function index(TicketFilterRequest $request, ManagerTicketSearch $search): View
    {
        $filters = $request->validated();

        return view('manager.tickets.index', [
            'tickets' => $search->search($filters),
            'filters' => $filters,
            'statuses' => TicketStatus::cases(),
            'priorities' => TicketPriority::cases(),
            // Semua kategori (termasuk nonaktif) agar tiket lama tetap bisa difilter
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'technicians' => User::query()->where('role', UserRole::Technician)->orderBy('name')->get(['id', 'name', 'is_active']),
            'unassignedValue' => ManagerTicketSearch::UNASSIGNED,
        ]);
    }

    /**
     * Detail tiket beserta komentar publik, catatan internal, dan riwayat aktivitas.
     */
    public function show(Ticket $ticket, TicketCommentService $comments, TicketAssignmentService $assignments): View
    {
        // Manager boleh melihat semua tiket (TicketPolicy::view)
        Gate::authorize('view', $ticket);

        $ticket->load([
            'category',
            'reporter:id,name,email',
            'technician:id,name',
            'activities' => fn ($query) => $query->with('user')->latest('id'),
            // Riwayat penugasan Technician, terbaru di atas
            'assignments' => fn ($query) => $query->with(['technician:id,name', 'assignedBy:id,name'])->latest('id'),
        ]);

        return view('manager.tickets.show', [
            'ticket' => $ticket,
            'comments' => $comments->allComments($ticket),
            // Pilihan form penugasan dan prioritas (form hanya tampil jika TicketPolicy mengizinkan)
            'technicians' => $assignments->technicianOptions(),
            'priorities' => TicketPriority::cases(),
        ]);
    }
}
