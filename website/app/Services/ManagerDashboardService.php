<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data ringkasan untuk dashboard Manager (seluruh tiket).
 */
class ManagerDashboardService
{
    // Batas baris tabel "Perlu penugasan" di dashboard
    public const UNASSIGNED_LIMIT = 10;

    /**
     * Jumlah seluruh tiket per status, termasuk status yang belum punya tiket (nilai 0).
     *
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        $counts = Ticket::query()
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $result = [];
        foreach (TicketStatus::cases() as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result;
    }

    /**
     * Tiket open yang belum ditugaskan: prioritas tertinggi dulu, lalu yang paling lama menunggu.
     *
     * @return Collection<int, Ticket>
     */
    public function unassignedQueue(int $limit = self::UNASSIGNED_LIMIT): Collection
    {
        return Ticket::query()
            ->with(['category', 'reporter:id,name'])
            ->where('status', TicketStatus::Open)
            ->whereNull('technician_id')
            ->orderByPriority()
            ->oldest()
            ->oldest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Beban kerja tiap Technician: jumlah tiket assigned dan in_progress.
     * Technician nonaktif tetap ditampilkan jika masih memegang tiket aktif.
     *
     * @return Collection<int, User> dengan atribut assigned_count dan in_progress_count
     */
    public function technicianWorkload(): Collection
    {
        return User::query()
            ->where('role', UserRole::Technician)
            ->withCount([
                'assignedTickets as assigned_count' => fn ($q) => $q->where('status', TicketStatus::Assigned),
                'assignedTickets as in_progress_count' => fn ($q) => $q->where('status', TicketStatus::InProgress),
            ])
            ->get(['id', 'name', 'is_active'])
            ->filter(fn (User $tech) => $tech->is_active || $tech->assigned_count + $tech->in_progress_count > 0)
            // Paling sibuk di atas agar Manager mudah melihat penumpukan
            ->sortBy([
                fn (User $a, User $b) => ($b->assigned_count + $b->in_progress_count) <=> ($a->assigned_count + $a->in_progress_count),
                fn (User $a, User $b) => $a->name <=> $b->name,
            ])
            ->values();
    }
}
