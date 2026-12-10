<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris riwayat penugasan Technician pada tiket.
 */
class TicketAssignment extends Model
{
    // Tabel memakai assigned_at/unassigned_at, bukan created_at/updated_at
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ticket_id',
        'technician_id',
        'assigned_by',
        'assigned_at',
        'unassigned_at',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'unassigned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * Technician yang ditugaskan.
     *
     * @return BelongsTo<User, $this>
     */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id')
            ->withTrashed(); // nama akun yang sudah dihapus tetap tampil di riwayat
    }

    /**
     * Manager yang melakukan penugasan.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by')
            ->withTrashed(); // nama akun yang sudah dihapus tetap tampil di riwayat
    }
}
