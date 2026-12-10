<?php

namespace App\Http\Requests\Auth\Concerns;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pembatasan percobaan login (rate limiting) yang dipakai bersama
 * oleh login website dan login API.
 *
 * Aturan: maksimal 5 percobaan gagal per kombinasi email + IP,
 * lalu dikunci selama 60 detik.
 */
trait ThrottlesLoginAttempts
{
    /**
     * Tolak permintaan jika percobaan gagal sudah melewati batas.
     *
     * @throws ValidationException
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
        ]);
    }

    /**
     * Catat satu percobaan gagal (kunci berlaku 60 detik).
     */
    protected function recordFailedAttempt(): void
    {
        RateLimiter::hit($this->throttleKey(), 60);
    }

    /**
     * Hapus hitungan percobaan gagal setelah login berhasil.
     */
    protected function clearFailedAttempts(): void
    {
        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Kunci rate limit: gabungan email (huruf kecil) dan alamat IP.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')->toString()).'|'.$this->ip());
    }
}
