<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\UserManagementException;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aturan bisnis kelola akun Employee/Technician oleh Manager.
 *
 * - Akun Manager tidak dibuat atau diubah di sini (Manager pertama dari Seeder).
 * - Akun bisa dinonaktifkan atau dihapus dengan soft delete; baris user tidak pernah dihapus
 *   permanen agar riwayat tiket tetap utuh.
 * - Password di-hash otomatis oleh cast model dan tidak pernah dicatat.
 */
class UserManagementService
{
    public const PER_PAGE = 15;

    /** Role yang boleh dikelola Manager */
    public const MANAGEABLE_ROLES = [UserRole::Employee, UserRole::Technician];

    /**
     * Daftar akun Employee/Technician dengan pencarian dan filter.
     *
     * @param  array{q?: string|null, role?: string|null, status?: string|null}  $filters
     * @param  int  $perPage  jumlah per halaman (website memakai bawaan; API bisa mengirim ?per_page=)
     * @return LengthAwarePaginator<int, User>
     */
    public function search(array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return User::query()
            ->whereIn('role', self::MANAGEABLE_ROLES)
            ->when($filters['q'] ?? null, function (Builder $query, string $keyword) {
                // Karakter wildcard LIKE di-escape agar dicari sebagai teks biasa
                $like = '%'.addcslashes($keyword, '%_\\').'%';
                $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array{name: string, email: string, role: string, password: string}  $data
     */
    public function create(array $data): User
    {
        $role = $this->manageableRole($data['role']);

        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $role,
            'password' => $data['password'], // di-hash oleh cast 'hashed'
            'is_active' => true,
        ]);
    }

    /**
     * Ubah data akun. Password hanya diganti jika diisi; saat diganti, token API lama dicabut.
     *
     * @param  array{name: string, email: string, role: string, password?: string|null}  $data
     */
    public function update(User $user, array $data): User
    {
        $this->ensureManageable($user);

        $newRole = $this->manageableRole($data['role']);
        if ($newRole !== $user->role && $this->hasTicketHistory($user)) {
            throw new UserManagementException('Role tidak bisa diubah karena akun ini sudah terkait dengan tiket.');
        }

        return DB::transaction(function () use ($user, $data, $newRole) {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $newRole,
            ]);

            $passwordChanged = ! empty($data['password']);
            if ($passwordChanged) {
                $user->password = $data['password'];
                // Cookie "Ingat saya" di perangkat lain ikut tidak berlaku lagi
                $user->setRememberToken(Str::random(60));
            }

            $user->save();

            // Password direset: token API lama tidak boleh dipakai lagi
            if ($passwordChanged) {
                $user->tokens()->delete();
            }

            return $user;
        });
    }

    /**
     * Aktifkan atau nonaktifkan akun.
     * Saat dinonaktifkan, seluruh token API dicabut (session web diputus oleh middleware EnsureUserIsActive).
     */
    public function setActive(User $user, bool $active): User
    {
        $this->ensureManageable($user);

        if (! $active && $user->hasRole(UserRole::Technician)) {
            $activeTickets = $this->activeTicketCount($user);
            if ($activeTickets > 0) {
                throw new UserManagementException(
                    "{$user->name} masih memegang {$activeTickets} tiket aktif. Alihkan tiket tersebut ke Technician lain terlebih dahulu."
                );
            }
        }

        return DB::transaction(function () use ($user, $active) {
            $user->is_active = $active;

            if (! $active) {
                // Cabut token API dan cookie "Ingat saya" milik akun ini
                $user->setRememberToken(Str::random(60));
                $user->tokens()->delete();
            }

            $user->save();

            return $user;
        });
    }

    /** Status tiket pelapor yang masih berjalan (menahan penghapusan akun) */
    public const REPORTER_ACTIVE_STATUSES = [TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress];

    /** Status tiket Technician yang masih dipegang (harus dialihkan sebelum hapus) */
    public const TECHNICIAN_ACTIVE_STATUSES = [TicketStatus::Assigned, TicketStatus::InProgress];

    /**
     * Tiket yang menahan penghapusan akun: masih dipegang sebagai Technician
     * atau masih berjalan sebagai pelapor. Kosong berarti akun boleh dihapus.
     *
     * @return array{handling: Collection<int, Ticket>, reported: Collection<int, Ticket>}
     */
    public function deletionBlockers(User $user): array
    {
        return [
            'handling' => $user->assignedTickets()
                ->whereIn('status', self::TECHNICIAN_ACTIVE_STATUSES)
                ->orderBy('id')
                ->get(['id', 'ticket_number', 'title', 'status', 'priority']),
            'reported' => $user->reportedTickets()
                ->whereIn('status', self::REPORTER_ACTIVE_STATUSES)
                ->orderBy('id')
                ->get(['id', 'ticket_number', 'title', 'status', 'priority']),
        ];
    }

    /**
     * Hapus akun dengan soft delete.
     *
     * Ditolak selama akun masih memegang tiket aktif sebagai Technician (harus dialihkan dulu)
     * atau masih punya tiket berjalan sebagai pelapor. Syarat dicek ulang di dalam transaksi
     * dengan row lock agar tidak bentrok dengan penugasan yang terjadi bersamaan.
     */
    public function delete(User $user): void
    {
        $this->ensureManageable($user);

        DB::transaction(function () use ($user) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            $handling = $locked->assignedTickets()->whereIn('status', self::TECHNICIAN_ACTIVE_STATUSES)->count();
            if ($handling > 0) {
                throw new UserManagementException(
                    "{$locked->name} masih memegang {$handling} tiket aktif. Alihkan tiket tersebut ke Technician lain terlebih dahulu."
                );
            }

            $reported = $locked->reportedTickets()->whereIn('status', self::REPORTER_ACTIVE_STATUSES)->count();
            if ($reported > 0) {
                throw new UserManagementException(
                    "{$locked->name} masih punya {$reported} tiket yang belum selesai sebagai pelapor. Tunggu sampai tiket selesai atau dibatalkan."
                );
            }

            // Putus semua akses lebih dulu: token API, cookie "Ingat saya", dan status aktif
            $locked->is_active = false;
            $locked->setRememberToken(Str::random(60));
            $locked->save();
            $locked->tokens()->delete();

            $locked->delete(); // soft delete: mengisi deleted_at
        });
    }

    /**
     * Apakah akun pernah terkait tiket (pelapor, Technician aktif, atau riwayat penugasan).
     */
    public function hasTicketHistory(User $user): bool
    {
        return $user->reportedTickets()->exists()
            || $user->assignedTickets()->exists()
            || TicketAssignment::query()->where('technician_id', $user->id)->exists();
    }

    /**
     * Jumlah tiket assigned/in_progress yang sedang dipegang Technician.
     */
    public function activeTicketCount(User $technician): int
    {
        return $technician->assignedTickets()
            ->whereIn('status', self::TECHNICIAN_ACTIVE_STATUSES)
            ->count();
    }

    /**
     * Ringkasan tiket untuk halaman detail akun: jumlah per status.
     *
     * @return array<string, int>
     */
    public function ticketSummary(User $user): array
    {
        $relation = $user->hasRole(UserRole::Technician) ? $user->assignedTickets() : $user->reportedTickets();

        $counts = $relation->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $result = [];
        foreach (TicketStatus::cases() as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result;
    }

    /**
     * Pengaman kedua: Service tidak pernah mengubah akun Manager.
     */
    private function ensureManageable(User $user): void
    {
        if (! in_array($user->role, self::MANAGEABLE_ROLES, true)) {
            throw new UserManagementException('Akun Manager tidak dapat dikelola dari halaman ini.');
        }
    }

    private function manageableRole(string $value): UserRole
    {
        $role = UserRole::from($value);

        if (! in_array($role, self::MANAGEABLE_ROLES, true)) {
            throw new UserManagementException('Manager hanya dapat membuat akun Employee atau Technician.');
        }

        return $role;
    }
}
