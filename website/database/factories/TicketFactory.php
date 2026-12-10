<?php

namespace Database\Factories;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Pembuat data Ticket palsu untuk test.
 *
 * Catatan: factory menulis langsung ke database tanpa melewati Service,
 * jadi hanya untuk menyiapkan kondisi test, bukan contoh alur yang benar.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Ticket>
 */
class TicketFactory extends Factory
{
    /**
     * State bawaan: tiket open milik Employee baru, tanpa Technician.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Nomor acak unik khusus test (format asli dibuat oleh TicketNumberGenerator)
            'ticket_number' => 'TKT-TEST-'.Str::upper(Str::random(10)),
            'reporter_id' => User::factory(),
            'category_id' => Category::factory(),
            'technician_id' => null,
            'title' => fake()->sentence(5),
            'description' => fake()->paragraph(),
            'priority' => TicketPriority::Medium,
            'status' => TicketStatus::Open,
        ];
    }

    /**
     * State: tiket sudah ditugaskan ke Technician tertentu.
     * Dipakai untuk test alur Technician sebelum fitur assignment (Task 08) ada.
     */
    public function assignedTo(User $technician, TicketStatus $status = TicketStatus::Assigned): static
    {
        return $this->state(fn () => [
            'technician_id' => $technician->id,
            'status' => $status,
        ]);
    }
}
