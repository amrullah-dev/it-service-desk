<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Pengguna yang identitasnya sudah diverifikasi Laravel lewat GET /auth/me.
 *
 * Role di sini berasal dari Laravel, bukan dari argumen AI. Token hanya disimpan di memori
 * selama satu request HTTP dan disembunyikan dari var_dump/print_r.
 */
final class AuthenticatedUser
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $role,
        #[\SensitiveParameter]
        private readonly string $token,
    ) {
    }

    /**
     * Token Sanctum milik pengguna ini, untuk diteruskan ke setiap panggilan Laravel API.
     */
    public function token(): string
    {
        return $this->token;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'role' => $this->role, 'token' => '***'];
    }
}
