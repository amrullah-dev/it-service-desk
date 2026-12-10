<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat penugasan dan pergantian Technician pada tiket.
 *
 * Technician yang sedang aktif tetap disimpan di tickets.technician_id;
 * tabel ini menyimpan seluruh jejaknya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_assignments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();

            // Technician yang ditugaskan
            $table->foreignId('technician_id')->constrained('users')->restrictOnDelete();

            // Manager yang melakukan penugasan
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();

            $table->timestamp('assigned_at')->useCurrent();

            // Diisi saat Technician ini diganti; null berarti penugasan masih aktif
            $table->timestamp('unassigned_at')->nullable();

            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_assignments');
    }
};
