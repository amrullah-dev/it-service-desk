<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Auth\Concerns\ThrottlesLoginAttempts;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Validasi login API (POST /api/v1/auth/login).
 *
 * Berbeda dengan login website, API tidak memakai session:
 * kredensial dicek lalu Controller menerbitkan Bearer Token.
 */
class LoginRequest extends FormRequest
{
    use ThrottlesLoginAttempts;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            // Nama token untuk mengenali klien, misalnya "mcp-server" (opsional)
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Kembalikan user jika email, password, dan status aktif valid.
     *
     * @throws ValidationException
     */
    public function authenticatedUser(): User
    {
        $this->ensureIsNotRateLimited();

        $user = User::where('email', $this->string('email')->toString())->first();

        $isValid = $user !== null
            && $user->is_active
            && Hash::check($this->string('password')->toString(), $user->password);

        if (! $isValid) {
            $this->recordFailedAttempt();

            // Pesan sama dengan login website: tidak membocorkan apakah email terdaftar
            throw ValidationException::withMessages([
                'email' => 'Email atau password salah, atau akun tidak aktif.',
            ]);
        }

        $this->clearFailedAttempts();

        return $user;
    }

    /**
     * Nama token yang akan disimpan di personal_access_tokens.
     */
    public function tokenName(): string
    {
        return $this->filled('device_name')
            ? $this->string('device_name')->toString()
            : 'api';
    }
}
