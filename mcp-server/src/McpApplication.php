<?php

declare(strict_types=1);

namespace App;

use App\Auth\CurrentUser;
use App\Auth\SanctumBearerNormalizer;
use App\Auth\SanctumTokenValidator;
use App\Laravel\LaravelApiClient;
use App\Support\Config;
use App\Tools\ToolRegistry;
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
 * Token divalidasi sekali sebelum server dibangun, supaya hanya tool milik role pengguna yang
 * didaftarkan (keputusan Task 12). AuthorizationMiddleware memakai hasil validasi yang sama,
 * dan tetap menjadi penjaga: request tanpa token yang sah tidak pernah sampai ke tool.
 */
final class McpApplication
{
    public const SERVER_NAME = 'IT Service Desk MCP';
    public const SERVER_VERSION = '0.2.0';

    private readonly CurrentUser $currentUser;
    private readonly LaravelApiClient $api;
    private readonly SanctumTokenValidator $validator;
    private readonly ProtectedResourceMetadata $metadata;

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

        // Laravel adalah penerbit token (Sanctum); MCP Server hanya memvalidasinya
        $this->metadata = new ProtectedResourceMetadata(
            resource: $config->publicUrl,
            authorizationServers: [$config->laravelOrigin()],
            resourceName: self::SERVER_NAME,
        );
        $this->validator = new SanctumTokenValidator($this->api, $this->currentUser, $config->laravelOrigin(), $logger);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Validasi awal hanya untuk memilih tool; penolakan tetap dilakukan AuthorizationMiddleware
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
            // Tanpa allowedOrigins: request lintas origin dari browser ditolak
            new CorsMiddleware(),
            // Host yang diizinkan dari MCP_ALLOWED_HOSTS
            new DnsRebindingProtectionMiddleware(allowedHosts: $this->config->allowedHosts),
            // GET /.well-known/oauth-protected-resource, bisa diakses tanpa token
            new ProtectedResourceMetadataMiddleware($this->metadata),
            // Token Sanctum "ID|acak" -> "acak" agar lolos pemeriksaan format token di SDK
            new SanctumBearerNormalizer(),
            // Semua request MCP wajib Bearer token yang lolos GET /auth/me di Laravel
            new AuthorizationMiddleware($this->validator, $this->metadata, logger: $this->logger),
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
