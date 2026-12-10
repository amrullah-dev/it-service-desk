<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris riwayat penugasan Technician (hanya dikirim ke Manager).
 *
 * @mixin \App\Models\TicketAssignment
 */
class TicketAssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'technician' => ['id' => $this->technician->id, 'name' => $this->technician->name],
            'assigned_by' => ['id' => $this->assignedBy->id, 'name' => $this->assignedBy->name],
            'note' => $this->note,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            // null = penugasan yang masih berlaku
            'unassigned_at' => $this->unassigned_at?->toIso8601String(),
        ];
    }
}
