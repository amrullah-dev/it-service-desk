<?php

namespace App\Http\Requests\Manager;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Validasi form tambah dan edit akun Employee/Technician oleh Manager.
 *
 * - Tambah: password wajib (min 8, dengan konfirmasi).
 * - Edit: password opsional; diisi hanya untuk mereset.
 */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route sudah dibatasi role:manager; hak atas akun target dicek UserPolicy di controller
        return $this->user()?->hasRole(UserRole::Manager) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $target = $this->targetUser();
        $manageableRoles = array_map(fn (UserRole $role) => $role->value, UserManagementService::MANAGEABLE_ROLES);

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($target?->id),
            ],
            'role' => ['required', Rule::in($manageableRoles)],
            'password' => [$target ? 'nullable' : 'required', 'string', 'confirmed', Password::min(8)],
        ];
    }

    /**
     * Aturan tambahan setelah validasi dasar: role dikunci jika akun sudah terkait tiket.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $target = $this->targetUser();
                if ($target === null || $validator->errors()->has('role')) {
                    return;
                }

                $roleChanged = $this->input('role') !== $target->role->value;
                if ($roleChanged && app(UserManagementService::class)->hasTicketHistory($target)) {
                    $validator->errors()->add('role', 'Role tidak bisa diubah karena akun ini sudah terkait dengan tiket.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'role.required' => 'Role wajib dipilih.',
            'role.in' => 'Role hanya boleh Employee atau Technician.',
            'password.required' => 'Password awal wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.min' => 'Password minimal 8 karakter.',
        ];
    }

    /**
     * Akun yang sedang diedit (null saat tambah akun).
     * Di website, parameter route {user} sudah berupa model hasil route model binding.
     */
    protected function targetUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
