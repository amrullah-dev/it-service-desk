<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data ringkasan untuk dashboard Employee.
 *
 * Semua query dibatasi ke tiket milik Employee yang login (reporter_id).
 */
class EmployeeDashboardService
{
    // Jumlah tiket terbaru yang ditampilkan di dashboard
    public const RECENT_LIMIT = 5;

    /**
     * Jumlah tiket per status, termasuk status yang belum punya tiket (nilai 0).
     *
     * @return array<string, int> key = nilai status (open, assigned, ...), value = jumlah
     */
    public function statusCounts(User $employee): array
    {
        // Satu query GROUP BY: [status => jumlah]
        $counts = $employee->reportedTickets()
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        // Pastikan semua status muncul walaupun jumlahnya 0, urut sesuai enum
        $result = [];
        foreach (TicketStatus::cases() as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result;
    }

    /**
     * Tiket terbaru milik Employee beserta kategorinya.
     *
     * @return Collection<int, Ticket>
     */
    public function recentTickets(User $employee, int $limit = self::RECENT_LIMIT): Collection
    {
        return $employee->reportedTickets()
            ->with('category')
            ->latest()
            ->latest('id') // tiket dengan created_at sama tetap urut konsisten
            ->limit($limit)
            ->get();
    }
}
