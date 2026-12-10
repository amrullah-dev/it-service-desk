<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Akun pengguna: Employee, Technician, atau Manager.
 *
 * Akun yang dihapus Manager memakai soft delete (deleted_at): otomatis tersaring dari query,
 * login, dan autentikasi session/token, tetapi barisnya tetap ada untuk riwayat tiket.
 */
class User extends Authenticatable
{
    /**
     * HasApiTokens: menerbitkan dan mencabut Bearer Token Sanctum untuk API.
     * SoftDeletes: hapus akun tanpa menghapus baris (kolom deleted_at).
     *
     * @use HasFactory<\Database\Factories\UserFactory>
     */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Kolom yang boleh diisi lewat create()/fill().
     * Siapa yang boleh mengubah role/is_active tetap dicek di validasi dan otorisasi.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    /**
     * Kolom yang tidak pernah ikut dikirim saat model diubah ke array/JSON.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Konversi tipe otomatis saat membaca/menulis kolom.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',          // otomatis di-hash saat disimpan
            'role' => UserRole::class,       // string <-> App\Enums\UserRole
            'is_active' => 'boolean',
        ];
    }

    /**
     * Cek apakah pengguna memiliki role tertentu.
     */
    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Tiket yang dilaporkan pengguna ini (sebagai Employee).
     *
     * @return HasMany<Ticket, $this>
     */
    public function reportedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'reporter_id');
    }

    /**
     * Tiket yang sedang ditugaskan ke pengguna ini (sebagai Technician).
     *
     * @return HasMany<Ticket, $this>
     */
    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'technician_id');
    }
}
