<?php

namespace App\Enums;

/**
 * Role pengguna yang didukung aplikasi.
 *
 * Disimpan di kolom users.role sebagai string (VARCHAR).
 * Nilai yang sah dijaga di sini, bukan oleh kolom ENUM database.
 */
enum UserRole: string
{
    // Membuat tiket dan memantau tiket miliknya sendiri
    case Employee = 'employee';

    // Menangani tiket yang ditugaskan kepadanya
    case Technician = 'technician';

    // Memantau seluruh tiket, menugaskan Technician, mengelola kategori dan akun
    case Manager = 'manager';

    /**
     * Daftar semua nilai string, misalnya untuk aturan validasi `in:`.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
