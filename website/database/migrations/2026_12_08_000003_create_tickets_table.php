<?php

use App\Enums\TicketStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel utama tiket beserta Technician yang sedang ditugaskan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();

            // Nomor tiket unik. Format final masih terbuka (dibahas di Task 04)
            $table->string('ticket_number', 30)->unique();

            // Employee pelapor. restrictOnDelete: user yang punya tiket tidak bisa
            // dihapus permanen (sesuai aturan: nonaktifkan, jangan hapus)
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();

            // Kategori tiket; kategori yang sudah dipakai tidak bisa dihapus
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();

            // Technician aktif saat ini; null selama tiket masih open.
            // Riwayat pergantian Technician ada di tabel ticket_assignments
            $table->foreignId('technician_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->string('title', 150);
            $table->text('description');

            // Nilai dijaga App\Enums\TicketPriority: low, medium, high, critical
            $table->string('priority', 20)->index();

            // Nilai dijaga App\Enums\TicketStatus; tiket baru selalu open
            $table->string('status', 20)->default(TicketStatus::Open->value)->index();

            // Path file lampiran opsional (aturan ukuran/jenis file masih terbuka)
            $table->string('attachment_path')->nullable();

            // Detail penyelesaian dari Technician, diisi saat status menjadi resolved
            $table->text('resolution_note')->nullable();

            // Waktu tiket mencapai status akhir
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
