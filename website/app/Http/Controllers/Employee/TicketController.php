<?php

namespace App\Http\Controllers\Employee;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\TicketRequest;
use App\Models\Category;
use App\Models\Ticket;
use App\Services\TicketCommentService;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Halaman tiket milik Employee: daftar, buat, detail, edit, batalkan.
 */
class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $tickets,
    ) {}

    /**
     * Daftar tiket milik Employee yang login, bisa difilter per status.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
        ]);

        // Query selalu dibatasi ke tiket milik user sendiri
        $tickets = $request->user()->reportedTickets()
            ->with('category')
            ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('employee.tickets.index', [
            'tickets' => $tickets,
            'statuses' => TicketStatus::cases(),
            'currentStatus' => $validated['status'] ?? null,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Ticket::class);

        return view('employee.tickets.create', [
            'ticket' => new Ticket(),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function store(TicketRequest $request): RedirectResponse
    {
        Gate::authorize('create', Ticket::class);

        $ticket = $this->tickets->create(
            $request->user(),
            $request->safe()->only(['title', 'description', 'category_id', 'priority']),
            $request->file('attachment'),
        );

        return redirect()
            ->route('employee.tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} berhasil dibuat.");
    }

    /**
     * Detail tiket beserta komentar publik dan riwayat aktivitas.
     */
    public function show(Ticket $ticket, TicketCommentService $comments): View
    {
        Gate::authorize('view', $ticket);

        $ticket->load(['category', 'technician', 'activities' => fn ($query) => $query->with('user')->latest('id')]);

        return view('employee.tickets.show', [
            'ticket' => $ticket,
            // Hanya komentar publik; catatan internal tidak pernah dikirim ke view Employee
            'comments' => $comments->publicComments($ticket),
        ]);
    }

    public function edit(Ticket $ticket): View
    {
        Gate::authorize('update', $ticket);

        return view('employee.tickets.edit', [
            'ticket' => $ticket,
            'categories' => $this->categoryOptions($ticket->category_id),
        ]);
    }

    public function update(TicketRequest $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('update', $ticket);

        $this->tickets->update(
            $ticket,
            $request->user(),
            $request->safe()->only(['title', 'description', 'category_id', 'priority']),
            $request->file('attachment'),
            $request->boolean('remove_attachment'),
        );

        return redirect()
            ->route('employee.tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} berhasil diperbarui.");
    }

    public function cancel(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('cancel', $ticket);

        $this->tickets->cancel($ticket, $request->user());

        return redirect()
            ->route('employee.tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} berhasil dibatalkan.");
    }

    /**
     * Kategori aktif untuk dropdown; saat edit, kategori lama tetap ditampilkan.
     *
     * @return \Illuminate\Support\Collection<int, Category>
     */
    private function categoryOptions(?int $includeId = null)
    {
        return Category::query()
            ->where('is_active', true)
            ->when($includeId, fn ($query) => $query->orWhere('id', $includeId))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
