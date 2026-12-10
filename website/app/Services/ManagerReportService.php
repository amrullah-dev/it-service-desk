<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan layanan untuk Manager.
 *
 * Dasar perhitungan: tiket yang DIBUAT dalam rentang tanggal (inklusif, timezone aplikasi).
 * - Jumlah per status, kategori, dan prioritas.
 * - Per Technician (Technician yang tercatat di tiket saat ini): jumlah ditugaskan,
 *   jumlah resolved, dan rata-rata waktu dari tiket dibuat sampai resolved.
 */
class ManagerReportService
{
    // Rentang bawaan: 30 hari terakhir termasuk hari ini
    public const DEFAULT_DAYS = 30;

    /**
     * Rentang tanggal dari input (Y-m-d), atau bawaan 30 hari terakhir.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} awal hari "dari" dan akhir hari "sampai"
     */
    public function resolveRange(?string $from, ?string $to): array
    {
        $end = $to ? CarbonImmutable::parse($to)->endOfDay() : CarbonImmutable::now()->endOfDay();
        $start = $from ? CarbonImmutable::parse($from)->startOfDay() : $end->subDays(self::DEFAULT_DAYS - 1)->startOfDay();

        return [$start, $end];
    }

    /**
     * @return array{
     *     total: int,
     *     byStatus: array<string, int>,
     *     byPriority: array<string, int>,
     *     byCategory: Collection<int, array{name: string, is_active: bool, count: int}>,
     *     technicians: Collection<int, array{id: int, name: string, is_active: bool, assigned: int, resolved: int, avg_resolution_minutes: int|null}>
     * }
     */
    public function build(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $byStatus = $this->countBy('status', $start, $end, TicketStatus::cases());

        return [
            'total' => array_sum($byStatus),
            'byStatus' => $byStatus,
            'byPriority' => $this->countBy('priority', $start, $end, TicketPriority::cases()),
            'byCategory' => $this->byCategory($start, $end),
            'technicians' => $this->technicianPerformance($start, $end),
        ];
    }

    /**
     * Query dasar: tiket yang dibuat dalam rentang.
     *
     * @return Builder<Ticket>
     */
    private function ticketsInRange(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return Ticket::query()->whereBetween('tickets.created_at', [$start, $end]);
    }

    /**
     * Jumlah tiket per nilai enum (status/prioritas); nilai tanpa tiket tetap muncul dengan 0.
     *
     * @param  'status'|'priority'  $column  nama kolom tetap (bukan input pengguna)
     * @param  list<\BackedEnum>  $cases
     * @return array<string, int>
     */
    private function countBy(string $column, CarbonImmutable $start, CarbonImmutable $end, array $cases): array
    {
        $counts = $this->ticketsInRange($start, $end)
            ->toBase()
            ->selectRaw("{$column} as grp, COUNT(*) as aggregate")
            ->groupBy($column)
            ->pluck('aggregate', 'grp');

        $result = [];
        foreach ($cases as $case) {
            $result[$case->value] = (int) ($counts[$case->value] ?? 0);
        }

        return $result;
    }

    /**
     * Jumlah tiket per kategori. Kategori nonaktif hanya muncul jika punya tiket di rentang ini.
     *
     * @return Collection<int, array{name: string, is_active: bool, count: int}>
     */
    private function byCategory(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $counts = $this->ticketsInRange($start, $end)
            ->toBase()
            ->selectRaw('category_id, COUNT(*) as aggregate')
            ->groupBy('category_id')
            ->pluck('aggregate', 'category_id');

        return Category::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->map(fn (Category $category) => [
                'name' => $category->name,
                'is_active' => $category->is_active,
                'count' => (int) ($counts[$category->id] ?? 0),
            ])
            ->filter(fn (array $row) => $row['is_active'] || $row['count'] > 0)
            ->sortByDesc('count')
            ->values();
    }

    /**
     * Performa Technician untuk tiket yang dibuat dalam rentang.
     * Technician nonaktif hanya muncul jika punya tiket di rentang ini.
     *
     * @return Collection<int, array{id: int, name: string, is_active: bool, assigned: int, resolved: int, avg_resolution_minutes: int|null}>
     */
    private function technicianPerformance(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        // Satu query agregat per technician_id; TIMESTAMPDIFF dihitung oleh MySQL/MariaDB
        $stats = $this->ticketsInRange($start, $end)
            ->whereNotNull('technician_id')
            ->toBase()
            ->selectRaw('technician_id')
            ->selectRaw('COUNT(*) as assigned')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as resolved', [TicketStatus::Resolved->value])
            ->selectRaw(
                'AVG(CASE WHEN status = ? AND resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_at, resolved_at) END) as avg_minutes',
                [TicketStatus::Resolved->value]
            )
            ->groupBy('technician_id')
            ->get()
            ->keyBy('technician_id');

        // withTrashed: Technician yang sudah dihapus tetap dihitung jika menangani tiket di rentang ini
        return User::query()
            ->withTrashed()
            ->where('role', UserRole::Technician)
            ->orderBy('name')
            ->get(['id', 'name', 'is_active', 'deleted_at'])
            ->map(function (User $technician) use ($stats) {
                $row = $stats->get($technician->id);

                return [
                    'id' => $technician->id,
                    'name' => $technician->name,
                    'is_active' => $technician->is_active,
                    'is_deleted' => $technician->trashed(),
                    'assigned' => (int) ($row->assigned ?? 0),
                    'resolved' => (int) ($row->resolved ?? 0),
                    'avg_resolution_minutes' => isset($row->avg_minutes) ? (int) round((float) $row->avg_minutes) : null,
                ];
            })
            ->filter(fn (array $row) => $row['is_active'] || $row['assigned'] > 0)
            ->values();
    }
}
