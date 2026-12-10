<?php

declare(strict_types=1);

namespace App\Auth;

use App\Laravel\LaravelApiClient;
use App\Laravel\LaravelUnavailableException;
use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\Transport\Http\OAuth\AuthorizationResult;
use Mcp\Server\Transport\Http\OAuth\AuthorizationTokenValidatorInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Validator token untuk AuthorizationMiddleware dari Official MCP PHP SDK.
 *
 * Token yang dikirim MCP client adalah token Sanctum milik pengguna (keputusan Task 11).
 * Keabsahannya ditanyakan ke Laravel lewat GET /api/v1/auth/me, jadi token kedaluwarsa,
 * dicabut, atau milik akun nonaktif otomatis ditolak oleh aturan Laravel yang sudah ada.
 */
final class SanctumTokenValidator implements AuthorizationTokenValidatorInterface
{
    /**
     * Hasil validasi dalam request ini, dikunci dengan hash token. McpApplication memvalidasi
     * lebih dulu (untuk memilih tool sesuai role), lalu AuthorizationMiddleware memakai hasil
     * yang sama tanpa memanggil /auth/me lagi. Objek ini dibuat baru di setiap request.
     *
     * @var array<string, AuthorizationResult>
     */
    private array $results = [];

    public function __construct(
        private readonly LaravelApiClient $api,
        private readonly CurrentUser $currentUser,
        private readonly string $issuer,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function validate(#[\SensitiveParameter] string $accessToken): AuthorizationResult
    {
        return $this->results[hash('sha256', $accessToken)] ??= $this->check($accessToken);
    }

    private function check(#[\SensitiveParameter] string $accessToken): AuthorizationResult
    {
        try {
            $response = $this->api->request('GET', 'auth/me', $accessToken);
        } catch (LaravelUnavailableException $e) {
            // 503 + Retry-After: token belum bisa dicek, bukan berarti token salah
            $this->logger->error('Validasi token gagal: Laravel API tidak tersedia.', ['reason' => $e->getMessage()]);

            return AuthorizationResult::unavailable(30);
        }

        if (! $response->successful()) {
            // 401 (token salah/kedaluwarsa) atau 403 (akun nonaktif) dari Laravel → 401 invalid_token ke MCP client
            return AuthorizationResult::unauthorized('invalid_token', $response->message() ?? 'Token tidak valid.');
        }

        $data = $response->data();
        if (! is_array($data) || ! isset($data['id'], $data['role'])) {
            $this->logger->error('Respons /auth/me tidak berisi id dan role.');

            return AuthorizationResult::unavailable(30);
        }

        $user = new AuthenticatedUser((int) $data['id'], (string) ($data['name'] ?? ''), (string) $data['role'], $accessToken);
        $this->currentUser->set($user);

        // Klaim untuk SDK: iss + sub menjadi "principal", sehingga session MCP hanya melayani
        // pengguna yang membukanya. Token mentah sengaja TIDAK dimasukkan ke klaim.
        return AuthorizationResult::allow(new AccessToken([], [
            'iss' => $this->issuer,
            'sub' => (string) $user->id,
            'role' => $user->role,
        ]));
    }
}
