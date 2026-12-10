<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Siapa boleh mengelola akun siapa.
 *
 * Laravel menemukan policy ini otomatis (App\Models\User -> App\Policies\UserPolicy).
 * Setiap penolakan membawa alasan berbahasa Indonesia (tampil di halaman 403 dan JSON API);
 * $user->can(...) dan @can tetap menghasilkan true/false.
 */
class UserPolicy
{
    /**
     * Melihat daftar dan membuat akun: hanya Manager.
     */
    public function viewAny(User $actor): Response
    {
        return $this->manager($actor);
    }

    public function create(User $actor): Response
    {
        return $this->manager($actor);
    }

    /**
     * Melihat detail, mengubah, aktif/nonaktif, dan hapus: Manager terhadap akun Employee/Technician.
     * Akun Manager (termasuk dirinya sendiri) tidak dikelola lewat halaman ini.
     */
    public function manage(User $actor, User $target): Response
    {
        $manager = $this->manager($actor);
        if ($manager->denied()) {
            return $manager;
        }

        if ($actor->id === $target->id) {
            return Response::deny('Akun Anda sendiri tidak bisa dikelola dari halaman ini.');
        }

        return $target->hasRole(UserRole::Manager)
            ? Response::deny('Akun Manager tidak bisa dikelola dari halaman ini.')
            : Response::allow();
    }

    /**
     * Hapus akun (soft delete): sama dengan manage. Syarat tiket aktif dicek di UserManagementService.
     */
    public function delete(User $actor, User $target): Response
    {
        return $this->manage($actor, $target);
    }

    private function manager(User $actor): Response
    {
        return $actor->hasRole(UserRole::Manager)
            ? Response::allow()
            : Response::deny('Hanya Manager yang dapat mengelola akun pengguna.');
    }
}
