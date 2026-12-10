<?php

namespace App\Services;

use App\Models\Ticket;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pencarian dan filter seluruh tiket untuk halaman monitoring Manager.
 *
 * Input sudah divalidasi oleh Manager\TicketFilterRequest; semua nilai dikirim
 * sebagai binding parameter, tidak dirangkai ke SQL.
 */
class ManagerTicketSearch
{
    public const PER_PAGE = 15;

    // Nilai khusus filter Technician: tiket yang belum ditugaskan
    public const UNASSIGNED = 'none';

    /**
     * @param  array{q?: string|null, status?: string|null, priority?: string|null, category_id?: int|string|null, technician?: string|null}  $filters
     * @param  int  $perPage  jumlah per halaman (website memakai bawaan; API bisa mengirim ?per_page=)
     * @return LengthAwarePaginator<int, Ticket>
     */
    public function search(array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return Ticket::query()
            ->with(['category', 'reporter:id,name', 'technician:id,name'])
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $this->applyKeyword($query, $q))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn (Builder $query, string $priority) => $query->where('priority', $priority))
            ->when($filters['category_id'] ?? null, fn (Builder $query, $categoryId) => $query->where('category_id', $categoryId))
            ->when($filters['technician'] ?? null, function (Builder $query, string $technician) {
                $technician === self::UNASSIGNED
                    ? $query->whereNull('technician_id')
                    : $query->where('technician_id', (int) $technician);
            })
            ->latest()
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Cari di nomor tiket atau judul. Karakter wildcard LIKE (% dan _) di input di-escape
     * agar dicari sebagai teks biasa.
     *
     * @param  Builder<Ticket>  $query
     */
    private function applyKeyword(Builder $query, string $keyword): void
    {
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        $query->where(fn (Builder $q) => $q
            ->where('ticket_number', 'like', $like)
            ->orWhere('title', 'like', $like));
    }
}
