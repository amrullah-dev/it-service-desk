<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;

/**
 * Mencatat perubahan penting tiket ke tabel ticket_activities (audit log).
 */
class TicketActivityLogger
{
    // Nama aksi yang dicatat
    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const CANCELLED = 'cancelled';
    public const STARTED = 'started';                   // Technician memulai penanganan
    public const RESOLVED = 'resolved';                 // Technician menyelesaikan tiket
    public const ASSIGNED = 'assigned';                 // Manager menugaskan Technician pertama kali
    public const REASSIGNED = 'reassigned';             // Manager mengganti Technician
    public const PRIORITY_CHANGED = 'priority_changed'; // Manager mengubah prioritas

    /**
     * @param  array<string, mixed>|null  $oldValues  nilai sebelum perubahan
     * @param  array<string, mixed>|null  $newValues  nilai sesudah perubahan
     */
    public function log(
        Ticket $ticket,
        User $actor,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): TicketActivity {
        return TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor->id,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
