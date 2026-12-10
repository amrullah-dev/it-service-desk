<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Support\TicketActivityFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk data satu baris riwayat aktivitas tiket di REST API.
 *
 * Isi old_values/new_values mentah TIDAK dikirim, karena bisa memuat catatan penugasan
 * yang tidak boleh dilihat Employee. Teksnya disusun TicketActivityFormatter, yaitu
 * formatter yang sama dengan halaman website, sehingga aturan tampil tetap satu sumber.
 *
 * @mixin \App\Models\TicketActivity
 */
class TicketActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Catatan penugasan hanya untuk Manager dan Technician, tidak untuk Employee
        $showNotes = ! $request->user()?->hasRole(UserRole::Employee);

        $info = app(TicketActivityFormatter::class)->describe($this->resource, $showNotes);

        return [
            'id' => $this->id,
            'action' => $this->action,
            'summary' => $this->user->name.' '.$info['summary'],
            'changes' => array_map(
                fn (array $change) => ['field' => $change[0], 'old' => $change[1], 'new' => $change[2]],
                $info['changes'],
            ),
            'note' => $info['note'],
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
