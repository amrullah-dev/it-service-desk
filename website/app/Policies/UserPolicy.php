<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Siapa boleh mengelola akun siapa.
 *
 * Laravel menemukan policy ini otomatis (App\Models\User -> App\Policies\UserPolicy).
 */
class UserPolicy
{
    /**
     * Melihat daftar dan membuat akun: hanya Manager.
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(UserRole::Manager);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(UserRole::Manager);
    }

    /**
     * Melihat detail, mengubah, aktif/nonaktif, dan hapus: Manager terhadap akun Employee/Technician.
     * Akun Manager (termasuk dirinya sendiri) tidak dikelola lewat halaman ini.
     */
    public function manage(User $actor, User $target): bool
    {
        return $actor->hasRole(UserRole::Manager)
            && ! $target->hasRole(UserRole::Manager)
            && $actor->id !== $target->id;
    }

    /**
     * Hapus akun (soft delete): sama dengan manage. Syarat tiket aktif dicek di UserManagementService.
     */
    public function delete(User $actor, User $target): bool
    {
        return $this->manage($actor, $target);
    }
}
