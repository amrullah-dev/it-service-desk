<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Komentar publik dan catatan internal pada tiket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_comments', function (Blueprint $table) {
            $table->id();

            // Riwayat tiket tidak boleh hilang, jadi tiket/penulis tidak bisa dihapus permanen
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();

            $table->text('message');

            // true = catatan internal: hanya Manager dan Technician berwenang yang boleh melihat
            $table->boolean('is_internal')->default(false);

            // Sesuai rancangan: hanya created_at (komentar tidak diedit)
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_comments');
    }
};
