<?php

namespace App\Enums;

/**
 * Status tiket sesuai workflow yang disepakati.
 *
 * Alur: open -> assigned -> in_progress -> resolved
 *       open -> cancelled (dibatalkan Employee)
 * Jika Technician diganti saat in_progress, status kembali ke assigned.
 */
enum TicketStatus: string
{
    // Tiket baru dibuat Employee, belum ada Technician
    case Open = 'open';

    // Manager sudah menetapkan Technician
    case Assigned = 'assigned';

    // Technician sedang menangani tiket
    case InProgress = 'in_progress';

    // Masalah selesai (status akhir)
    case Resolved = 'resolved';

    // Dibatalkan Employee saat masih open (status akhir)
    case Cancelled = 'cancelled';

    /**
     * Daftar semua nilai string, misalnya untuk aturan validasi `in:`.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Label untuk ditampilkan di UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Assigned => 'Assigned',
            self::InProgress => 'In Progress',
            self::Resolved => 'Resolved',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Status akhir tidak boleh berubah lagi (MVP tidak punya fitur reopen).
     */
    public function isTerminal(): bool
    {
        return $this === self::Resolved || $this === self::Cancelled;
    }
}
