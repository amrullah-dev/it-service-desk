<?php

namespace App\Services;

use App\Models\Ticket;
use Carbon\CarbonInterface;

/**
 * Membuat nomor tiket dengan format TKT-YYYYMMDD-NNNN.
 *
 * Contoh: TKT-20261208-0001. Urutan 4 digit dihitung ulang setiap hari
 * (berdasarkan timezone aplikasi, Asia/Jakarta).
 *
 * Wajib dipanggil di dalam DB transaction: query memakai lockForUpdate
 * agar dua tiket yang dibuat bersamaan tidak mendapat nomor yang sama.
 */
class TicketNumberGenerator
{
    private const PREFIX = 'TKT';

    public function next(?CarbonInterface $date = null): string
    {
        $date ??= now();
        $dayPrefix = self::PREFIX.'-'.$date->format('Ymd').'-';

        // Ambil nomor terbesar hari ini dan kunci barisnya sampai transaksi selesai
        $lastNumber = Ticket::query()
            ->where('ticket_number', 'like', $dayPrefix.'%')
            ->lockForUpdate()
            ->orderByDesc('ticket_number')
            ->value('ticket_number');

        // "TKT-20261208-0007" -> 7; belum ada tiket hari ini -> 0
        $lastSequence = $lastNumber === null ? 0 : (int) substr($lastNumber, strlen($dayPrefix));

        return $dayPrefix.str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);
    }
}
