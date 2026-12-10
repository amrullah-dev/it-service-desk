<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Auth\Concerns\ThrottlesLoginAttempts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Validasi dan proses autentikasi form login website (session).
 */
class LoginRequest extends FormRequest
{
    // Rate limiting dipakai bersama dengan login API
    use ThrottlesLoginAttempts;

    /**
     * Form login boleh diakses siapa saja (tamu).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aturan validasi input.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            // Checkbox "Ingat saya" (opsional)
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Mencoba login ke session. Hanya akun dengan is_active = true yang bisa masuk.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email' => $this->string('email')->toString(),
            'password' => $this->string('password')->toString(),
            // Syarat tambahan: akun nonaktif tidak bisa login
            'is_active' => true,
        ];

        // "Ingat saya": Laravel menyimpan cookie remember (token acak di users.remember_token).
        // Akun yang kemudian dinonaktifkan tetap diputus oleh middleware EnsureUserIsActive.
        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            $this->recordFailedAttempt();

            // Pesan sengaja umum agar tidak membocorkan apakah email terdaftar
            throw ValidationException::withMessages([
                'email' => 'Email atau password salah, atau akun tidak aktif.',
            ]);
        }

        $this->clearFailedAttempts();
    }
}
