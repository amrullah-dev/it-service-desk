<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tiket masalah IT.
 *
 * Model ini hanya mendefinisikan data dan relasi. Aturan workflow
 * (siapa boleh mengubah status, kapan) akan ditempatkan di Service class.
 */
class Ticket extends Model
{
    /** @use HasFactory<\Database\Factories\TicketFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ticket_number',
        'reporter_id',
        'category_id',
        'technician_id',
        'title',
        'description',
        'priority',
        'status',
        'attachment_path',
        'resolution_note',
        'resolved_at',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,  // string <-> enum
            'status' => TicketStatus::class,      // string <-> enum
            'resolved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Batasi ke tiket yang boleh dilihat user ini, sesuai role dari database (bukan dari input):
     * - Employee   : hanya tiket yang ia laporkan
     * - Technician : hanya tiket yang sedang ditugaskan kepadanya
     * - Manager    : semua tiket
     * Sejalan dengan TicketPolicy::view. Dipakai API (tiket di luar akses dibalas 404)
     * dan FormRequest yang mengecek akses sebelum validasi.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Employee => $query->where('reporter_id', $user->id),
            UserRole::Technician => $query->where('technician_id', $user->id),
            UserRole::Manager => null,
        };
    }

    /**
     * Urutkan dari prioritas tertinggi (Critical) ke terendah (Low).
     *
     * Prioritas disimpan sebagai string, jadi urutannya dibuat dengan CASE
     * berparameter (nilai dikirim sebagai binding, bukan dirangkai ke SQL).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByPriority(Builder $query): void
    {
        $cases = TicketPriority::cases();

        $sql = 'CASE priority '.str_repeat('WHEN ? THEN ? ', count($cases)).'ELSE 0 END DESC';
        $bindings = [];
        foreach ($cases as $priority) {
            array_push($bindings, $priority->value, $priority->rank());
        }

        $query->orderByRaw($sql, $bindings);
    }

    /**
     * Employee yang membuat tiket.
     *
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id')
            ->withTrashed(); // nama akun yang sudah dihapus tetap tampil di riwayat
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Technician yang sedang ditugaskan (null jika belum ada).
     *
     * @return BelongsTo<User, $this>
     */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id')
            ->withTrashed(); // nama akun yang sudah dihapus tetap tampil di riwayat
    }

    /**
     * Semua komentar, termasuk catatan internal.
     * Penyaringan untuk Employee dilakukan di lapisan akses data/otorisasi.
     *
     * @return HasMany<TicketComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    /**
     * @return HasMany<TicketActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(TicketActivity::class);
    }

    /**
     * Riwayat penugasan Technician.
     *
     * @return HasMany<TicketAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class);
    }
}
