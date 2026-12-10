<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan role dan status aktif ke tabel users bawaan Laravel.
 *
 * Dibuat sebagai migration terpisah agar migration bawaan tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Role pengguna: employee, technician, manager (dijaga App\Enums\UserRole).
            // Default employee = hak akses paling rendah.
            $table->string('role', 20)
                ->default(UserRole::Employee->value)
                ->after('password')
                ->index();

            // Pengguna dinonaktifkan, bukan dihapus, agar riwayat tiket tetap utuh
            $table->boolean('is_active')
                ->default(true)
                ->after('role')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Index ikut dihapus bersama kolomnya
            $table->dropIndex(['role']);
            $table->dropIndex(['is_active']);
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
