<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data ringkasan untuk dashboard Technician.
 *
 * Semua query dibatasi ke tiket yang sedang ditugaskan ke Technician yang login (technician_id).
 */
class TechnicianDashboardService
{
    // Status yang ditampilkan sebagai kartu angka di dashboard
    public const COUNTED_STATUSES = [
        TicketStatus::Assigned,
        TicketStatus::InProgress,
        TicketStatus::Resolved,
    ];

    // Status yang termasuk antrean kerja aktif
    public const ACTIVE_STATUSES = [
        TicketStatus::Assigned,
        TicketStatus::InProgress,
    ];

    /**
     * Jumlah tiket per status (assigned, in_progress, resolved), nilai 0 jika kosong.
     *
     * @return array<string, int> key = nilai status, value = jumlah
     */
    public function statusCounts(User $technician): array
    {
        // Satu query GROUP BY: [status => jumlah]
        $counts = $technician->assignedTickets()
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $result = [];
        foreach (self::COUNTED_STATUSES as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result;
    }

    /**
     * Antrean tiket aktif: prioritas tertinggi dulu, lalu tiket yang paling lama menunggu.
     *
     * @return Collection<int, Ticket>
     */
    public function activeQueue(User $technician): Collection
    {
        return $technician->assignedTickets()
            ->with(['category', 'reporter:id,name'])
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderByPriority()
            ->oldest()
            ->oldest('id')
            ->get();
    }
}
