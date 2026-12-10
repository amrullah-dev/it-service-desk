<?php

namespace App\Http\Requests\Api\V1\Manager;

use App\Http\Requests\Manager\UserRequest as WebUserRequest;
use App\Models\User;
use App\Services\UserManagementService;

/**
 * Validasi POST/PUT /api/v1/manager/users (JSON).
 *
 * Aturan diwarisi dari form website: nama, email unik, role Employee/Technician,
 * password minimal 8 dengan password_confirmation (wajib saat tambah, opsional saat edit),
 * dan role dikunci jika akun sudah terkait tiket. Bedanya {user} di API berupa ID angka.
 */
class UserRequest extends WebUserRequest
{
    protected function targetUser(): ?User
    {
        $id = $this->route('user');

        if ($id === null) {
            return null;
        }

        // Hanya akun yang boleh dikelola; akun Manager/terhapus tidak ditemukan (controller membalas 404)
        return User::query()
            ->whereIn('role', UserManagementService::MANAGEABLE_ROLES)
            ->find((int) $id);
    }
}
