<?php

namespace App\Enums;

/**
 * Tingkat prioritas tiket.
 *
 * Disimpan di kolom tickets.priority sebagai string (VARCHAR).
 */
enum TicketPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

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
            self::Low => 'Low',
            self::Medium => 'Medium',
            self::High => 'High',
            self::Critical => 'Critical',
        };
    }

    /**
     * Urutan tingkat kepentingan: makin besar makin penting.
     * Dipakai untuk mengurutkan antrean tiket (Critical paling atas).
     */
    public function rank(): int
    {
        return match ($this) {
            self::Low => 1,
            self::Medium => 2,
            self::High => 3,
            self::Critical => 4,
        };
    }
}
