<?php

declare(strict_types=1);

namespace App;

use App\Auth\CurrentUser;
use App\Auth\SanctumBearerNormalizer;
use App\Auth\SanctumTokenValidator;
use App\Laravel\LaravelApiClient;
use App\Support\Config;
use Mcp\Server\Server;
use Mcp\Server\Session\FileSessionLock;
use Mcp\Server\Session\FileSessionStore;
use Mcp\Server\Transport\Http\Middleware\AuthorizationMiddleware;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\Http\Middleware\ProtectedResourceMetadataMiddleware;
use Mcp\Server\Transport\Http\OAuth\ProtectedResourceMetadata;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Merangkai MCP Server untuk satu request HTTP:
 *
 *   request ─▶ CORS ─▶ DNS rebinding ─▶ metadata (RFC 9728) ─▶ normalisasi token ─▶ Authorization (token Sanctum) ─▶ MCP handler
 *
 * Tool belum didaftarkan di Task 11; sembilan tool ditambahkan di Task 12 lewat registerTools().
 */
final class McpApplication
{
    public const SERVER_NAME = 'IT Service Desk MCP';
    public const SERVER_VERSION = '0.1.0';

    private readonly CurrentUser $currentUser;
    private readonly LaravelApiClient $api;

    public function __construct(
        private readonly Config $config,
        private readonly string $storagePath,
        private readonly LoggerInterface $logger,
    ) {
        $this->currentUser = new CurrentUser();
        $this->api = new LaravelApiClient($config->laravelApiUrl, $config->laravelApiTimeout);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $transport = new StreamableHttpTransport($request, middleware: $this->middleware(), logger: $this->logger);

        return $this->buildServer()->run($transport);
    }

    /**
     * @return list<\Psr\Http\Server\MiddlewareInterface>
     */
    private function middleware(): array
    {
        // Laravel adalah penerbit token (Sanctum); MCP Server hanya memvalidasinya
        $metadata = new ProtectedResourceMetadata(
            resource: $this->config->publicUrl,
            authorizationServers: [$this->config->laravelOrigin()],
            resourceName: self::SERVER_NAME,
        );

        $validator = new SanctumTokenValidator(
            $this->api,
            $this->currentUser,
            issuer: $this->config->laravelOrigin(),
            logger: $this->logger,
        );

        return [
            // Tanpa allowedOrigins: request lintas origin dari browser ditolak
            new CorsMiddleware(),
            // Host yang diizinkan dari MCP_ALLOWED_HOSTS
            new DnsRebindingProtectionMiddleware(allowedHosts: $this->config->allowedHosts),
            // GET /.well-known/oauth-protected-resource, bisa diakses tanpa token
            new ProtectedResourceMetadataMiddleware($metadata),
            // Token Sanctum "ID|acak" -> "acak" agar lolos pemeriksaan format token di SDK
            new SanctumBearerNormalizer(),
            // Semua request MCP wajib Bearer token yang lolos GET /auth/me di Laravel
            new AuthorizationMiddleware($validator, $metadata, logger: $this->logger),
        ];
    }

    private function buildServer(): Server
    {
        $sessionDir = $this->storagePath.'/sessions';

        return Server::builder()
            ->setServerInfo(self::SERVER_NAME, self::SERVER_VERSION, 'Tiket IT Service Desk sesuai role pengguna yang login.')
            ->setInstructions('Semua aksi dijalankan atas nama pengguna pemilik token. Hak akses ditentukan oleh Laravel, bukan oleh argumen tool.')
            ->setLogger($this->logger)
            // Built-in server PHP menjalankan setiap request di proses baru, jadi session disimpan di file
            ->setSession(new FileSessionStore($sessionDir))
            ->setSessionLock(new FileSessionLock($sessionDir.'/locks'))
            ->build();
    }

    /**
     * Pengguna terverifikasi untuk request ini (dipakai tool di Task 12).
     */
    public function currentUser(): CurrentUser
    {
        return $this->currentUser;
    }

    public function api(): LaravelApiClient
    {
        return $this->api;
    }
}
