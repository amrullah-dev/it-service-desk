<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Activity log (audit) untuk setiap perubahan penting pada tiket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_activities', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();

            // Pelaku perubahan
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();

            // Nama aksi, misalnya created, assigned, status_changed, resolved
            $table->string('action', 50)->index();

            // Nilai sebelum dan sesudah perubahan dalam bentuk JSON
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            // Log tidak pernah diubah, jadi cukup created_at
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_activities');
    }
};
