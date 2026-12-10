<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel kategori kendala IT (Hardware, Software, Network, Account & Access).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();

            // Nama kategori harus unik
            $table->string('name', 100)->unique();

            $table->text('description')->nullable();

            // Kategori yang sudah dipakai tiket dinonaktifkan, bukan dihapus
            $table->boolean('is_active')->default(true)->index();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
