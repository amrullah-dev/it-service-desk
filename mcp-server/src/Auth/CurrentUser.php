<?php

declare(strict_types=1);

namespace App\Auth;

use LogicException;

/**
 * Tempat menyimpan pengguna terverifikasi selama satu request HTTP.
 *
 * Diisi oleh SanctumTokenValidator (di AuthorizationMiddleware, sebelum tool mana pun dijalankan)
 * dan dibaca oleh tool di Task 12. Setiap request PHP membuat objek baru, jadi identitas
 * tidak pernah terbawa ke request lain atau ke session MCP.
 */
final class CurrentUser
{
    private ?AuthenticatedUser $user = null;

    public function set(AuthenticatedUser $user): void
    {
        $this->user = $user;
    }

    public function get(): AuthenticatedUser
    {
        return $this->user ?? throw new LogicException('Belum ada pengguna terverifikasi pada request ini.');
    }

    public function has(): bool
    {
        return $this->user !== null;
    }
}
