<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\McpApplication;
use App\Support\Config;
use InvalidArgumentException;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use Tests\Support\McpTestCase;

/**
 * CORS berbasis whitelist MCP_ALLOWED_ORIGINS untuk client MCP berbasis browser.
 */
final class CorsTest extends McpTestCase
{
    private const ALLOWED = 'https://client.contoh.com';

    private static function config(string $origins): Config
    {
        return Config::fromArray([
            'LARAVEL_API_URL' => 'http://127.0.0.1:8001/api/v1',
            'MCP_PUBLIC_URL' => 'http://127.0.0.1:8100/',
            'MCP_ALLOWED_HOSTS' => '127.0.0.1,localhost',
            'MCP_ALLOWED_ORIGINS' => $origins,
        ]);
    }

    /** @param array<string, string> $headers */
    private function send(Config $config, string $method, array $headers, string $body = ''): ResponseInterface
    {
        $request = new ServerRequest($method, 'http://127.0.0.1:8100/', ['Host' => '127.0.0.1:8100'] + $headers, $body);

        return (new McpApplication($config, $this->storage, new NullLogger(), $this->laravel->client()))->handle($request);
    }

    private static function initialize(): string
    {
        return json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'browser', 'version' => '1'],
        ]]);
    }

    public function test_preflight_from_whitelisted_origin_allows_required_headers(): void
    {
        $response = $this->send(self::config(self::ALLOWED), 'OPTIONS', [
            'Origin' => self::ALLOWED,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization, content-type, mcp-session-id',
        ]);

        $this->assertLessThan(300, $response->getStatusCode());
        $this->assertSame(self::ALLOWED, $response->getHeaderLine('Access-Control-Allow-Origin'));
        $allowed = strtolower($response->getHeaderLine('Access-Control-Allow-Headers'));
        foreach (['authorization', 'content-type', 'mcp-session-id'] as $header) {
            $this->assertStringContainsString($header, $allowed);
        }
        $this->assertStringContainsString('POST', $response->getHeaderLine('Access-Control-Allow-Methods'));
        $this->assertSame([], $this->laravel->requests(), 'Preflight tidak boleh memanggil Laravel.');
    }

    public function test_request_from_whitelisted_origin_still_requires_token_and_exposes_session_id(): void
    {
        $config = self::config(self::ALLOWED.',http://localhost:6274');

        // Tanpa token tetap 401, walau origin diizinkan
        $denied = $this->send($config, 'POST', ['Origin' => self::ALLOWED, 'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'], self::initialize());
        $this->assertSame(401, $denied->getStatusCode());

        // Dengan token sah: berhasil, origin dipantulkan, dan Mcp-Session-Id bisa dibaca browser
        $this->laravel->me('employee');
        $ok = $this->send($config, 'POST', [
            'Origin' => 'http://localhost:6274', 'Authorization' => 'Bearer 12|token-uji',
            'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
        ], self::initialize());

        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame('http://localhost:6274', $ok->getHeaderLine('Access-Control-Allow-Origin'));
        $this->assertNotSame('', $ok->getHeaderLine('Mcp-Session-Id'));
        $this->assertStringContainsString('mcp-session-id', strtolower($ok->getHeaderLine('Access-Control-Expose-Headers')));
    }

    public function test_origin_outside_whitelist_is_rejected(): void
    {
        // McpApplication memvalidasi token sekali sebelum middleware untuk memilih tool per role,
        // jadi /auth/me tetap terpanggil; jawabannya tetap 403 dan tidak ada tool yang dijalankan.
        $this->laravel->me('employee');

        $response = $this->send(self::config(self::ALLOWED), 'POST', [
            'Origin' => 'https://jahat.contoh.com', 'Authorization' => 'Bearer 12|token-uji', 'Content-Type' => 'application/json',
        ], self::initialize());

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('', $response->getHeaderLine('Access-Control-Allow-Origin'));
        $this->assertCount(1, $this->laravel->requests(), 'Hanya validasi token; tidak ada panggilan endpoint lain.');
    }

    public function test_cors_is_disabled_by_default(): void
    {
        $config = self::config('');
        $this->assertSame([], $config->allowedOrigins);
        $this->laravel->me('employee'); // validasi token awal (lihat test di atas)

        $response = $this->send($config, 'POST', [
            'Origin' => self::ALLOWED, 'Authorization' => 'Bearer 12|token-uji', 'Content-Type' => 'application/json',
        ], self::initialize());

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('', $response->getHeaderLine('Access-Control-Allow-Origin'));
    }

    public function test_wildcard_and_malformed_origins_are_refused(): void
    {
        foreach (['*', 'client.contoh.com', 'ftp://client.contoh.com', 'https://client.contoh.com/path'] as $invalid) {
            try {
                self::config($invalid);
                $this->fail("Origin \"{$invalid}\" seharusnya ditolak.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('MCP_ALLOWED_ORIGINS', $e->getMessage());
            }
        }

        $this->assertSame([self::ALLOWED, 'http://localhost:6274'], self::config(' '.self::ALLOWED.' , http://localhost:6274 ')->allowedOrigins);
    }
}
