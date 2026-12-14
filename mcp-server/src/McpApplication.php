<?php

declare(strict_types=1);

namespace App;

use App\Auth\BearerTokenMiddleware;
use App\Auth\CurrentUser;
use App\Auth\SanctumBearerNormalizer;
use App\Auth\SanctumTokenValidator;
use App\Laravel\LaravelApiClient;
use App\Support\AccessLogMiddleware;
use App\Support\Config;
use App\Tools\ToolRegistry;
use Mcp\Server\Server;
use Mcp\Server\Session\FileSessionLock;
use Mcp\Server\Session\FileSessionStore;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Merangkai MCP Server untuk satu request HTTP:
 *
 *   request ─▶ log akses ─▶ CORS ─▶ DNS rebinding ─▶ Bearer token Sanctum ─▶ MCP handler
 *
 * Token divalidasi sekali sebelum server dibangun, supaya hanya tool milik role pengguna yang
 * didaftarkan (keputusan Task 12). BearerTokenMiddleware memakai hasil validasi yang sama,
 * dan tetap menjadi penjaga: request tanpa token yang sah tidak pernah sampai ke tool.
 * Server sengaja TIDAK menerbitkan metadata OAuth (lihat BearerTokenMiddleware, Task 15).
 */
final class McpApplication
{
    public const SERVER_NAME = 'IT Service Desk MCP';
    public const SERVER_VERSION = '0.2.1';

    private readonly CurrentUser $currentUser;
    private readonly LaravelApiClient $api;
    private readonly SanctumTokenValidator $validator;

    /**
     * @param LaravelApiClient|null $api client Laravel; null = dibuat dari Config. Test mengisinya
     *                                   dengan client ber-Guzzle tiruan agar tidak butuh Laravel hidup.
     */
    public function __construct(
        private readonly Config $config,
        private readonly string $storagePath,
        private readonly LoggerInterface $logger,
        ?LaravelApiClient $api = null,
    ) {
        $this->currentUser = new CurrentUser();
        $this->api = $api ?? new LaravelApiClient($config->laravelApiUrl, $config->laravelApiTimeout);
        // Laravel adalah penerbit token (Sanctum); "iss" di identitas MCP menunjuk ke sana
        $this->validator = new SanctumTokenValidator($this->api, $this->currentUser, $config->laravelOrigin(), $logger);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Validasi awal hanya untuk memilih tool; penolakan tetap dilakukan BearerTokenMiddleware
        $token = SanctumBearerNormalizer::bearerToken($request);
        if ($token !== null && $request->getMethod() !== 'OPTIONS') {
            $this->validator->validate($token);
        }

        $transport = new StreamableHttpTransport($request, middleware: $this->middleware(), logger: $this->logger);

        return $this->buildServer()->run($transport);
    }

    /**
     * @return list<\Psr\Http\Server\MiddlewareInterface>
     */
    private function middleware(): array
    {
        return [
            // Paling depan: catat setiap request dan statusnya (tanpa isi token), termasuk yang ditolak
            new AccessLogMiddleware($this->logger),
            // CORS hanya untuk origin di MCP_ALLOWED_ORIGINS (bawaan kosong = semua lintas origin ditolak).
            // Header yang boleh dikirim browser memakai bawaan SDK: Authorization, Content-Type,
            // Mcp-Session-Id, MCP-Protocol-Version, Accept, dll.; Mcp-Session-Id dibuka agar bisa dibaca.
            new CorsMiddleware(allowedOrigins: $this->config->allowedOrigins),
            // Host dari MCP_ALLOWED_HOSTS; Origin lintas situs hanya diterima bila ada di MCP_ALLOWED_ORIGINS
            new DnsRebindingProtectionMiddleware(
                allowedHosts: $this->config->allowedHosts,
                allowedOrigins: $this->config->allowedOrigins,
            ),
            // Semua request MCP wajib Bearer token yang lolos GET /auth/me di Laravel (tanpa OAuth)
            new BearerTokenMiddleware($this->validator),
        ];
    }

    private function buildServer(): Server
    {
        $sessionDir = $this->storagePath.'/sessions';

        $builder = Server::builder()
            ->setServerInfo(self::SERVER_NAME, self::SERVER_VERSION, 'Tiket IT Service Desk sesuai role pengguna yang login.')
            ->setInstructions('Semua aksi dijalankan atas nama pengguna pemilik token. Hak akses ditentukan oleh Laravel, bukan oleh argumen tool.')
            ->setLogger($this->logger)
            // Built-in server PHP menjalankan setiap request di proses baru, jadi session disimpan di file
            ->setSession(new FileSessionStore($sessionDir))
            ->setSessionLock(new FileSessionLock($sessionDir.'/locks'));

        // Tanpa pengguna terverifikasi tidak ada tool (request semacam itu ditolak 401 oleh middleware)
        if ($this->currentUser->has()) {
            (new ToolRegistry($this->api, $this->currentUser))->register($builder, $this->currentUser->get()->role);
        }

        return $builder->build();
    }
}
