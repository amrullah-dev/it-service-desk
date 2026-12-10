<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\CurrentUser;
use App\Auth\SanctumBearerNormalizer;
use App\Auth\SanctumTokenValidator;
use Nyholm\Psr7\ServerRequest;
use Tests\Support\FakeLaravel;
use Tests\Support\McpTestCase;
use Tests\Support\McpTestClient;

/**
 * Autentikasi dan identitas pengguna MCP (Task 13).
 *
 * Identitas hanya berasal dari token Sanctum yang divalidasi Laravel lewat GET /auth/me.
 */
final class AuthenticationTest extends McpTestCase
{
    public function test_request_without_token_is_rejected_with_401_challenge(): void
    {
        $client = new McpTestClient($this->laravel, $this->storage, token: null);

        $response = $client->initialize();

        $this->assertSame(401, $response->getStatusCode());
        $challenge = $response->getHeaderLine('WWW-Authenticate');
        $this->assertStringStartsWith('Bearer realm="IT Service Desk MCP"', $challenge);
        // Tidak mengiklankan OAuth: custom connector Claude lalu memakai API key (Bearer) yang diisi pengguna
        $this->assertStringNotContainsString('resource_metadata', $challenge);
        $this->assertSame([], $this->laravel->requests(), 'Tanpa token, Laravel tidak boleh dipanggil.');
    }

    public function test_oauth_discovery_documents_are_not_served(): void
    {
        $paths = [
            '/.well-known/oauth-protected-resource',
            '/.well-known/oauth-authorization-server',
            '/.well-known/openid-configuration',
        ];

        foreach ($paths as $path) {
            $request = new \Nyholm\Psr7\ServerRequest('GET', 'http://127.0.0.1:8100'.$path, ['Host' => '127.0.0.1:8100']);
            $app = new \App\McpApplication(McpTestClient::config(), $this->storage, new \Psr\Log\NullLogger(), $this->laravel->client());

            $this->assertSame(404, $app->handle($request)->getStatusCode(), $path);
        }

        $this->assertSame([], $this->laravel->requests(), 'Discovery tidak boleh memanggil Laravel.');
    }

    public function test_invalid_expired_or_revoked_token_is_rejected_with_invalid_token(): void
    {
        // Laravel membalas 401 untuk token salah, kedaluwarsa, maupun yang sudah dicabut lewat logout
        $this->laravel->respond(401, ['message' => 'Unauthenticated.']);

        $response = (new McpTestClient($this->laravel, $this->storage, '12|token-kedaluwarsa'))->initialize();

        $this->assertSame(401, $response->getStatusCode());
        $this->assertStringContainsString('error="invalid_token"', $response->getHeaderLine('WWW-Authenticate'));
    }

    public function test_token_of_deactivated_account_is_rejected(): void
    {
        // Laravel membalas 403 untuk akun nonaktif (dan mencabut tokennya)
        $this->laravel->respond(403, ['message' => 'Akun Anda sudah dinonaktifkan. Hubungi Manager.']);

        $response = (new McpTestClient($this->laravel, $this->storage))->initialize();

        $this->assertSame(401, $response->getStatusCode());
        $this->assertStringContainsString('dinonaktifkan', $response->getHeaderLine('WWW-Authenticate'));
    }

    public function test_laravel_unavailable_returns_503_without_details(): void
    {
        $this->laravel->down();

        $response = (new McpTestClient($this->laravel, $this->storage))->initialize();

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('30', $response->getHeaderLine('Retry-After'));
        $this->assertStringNotContainsString('Connection refused', (string) $response->getBody());
    }

    public function test_token_is_validated_once_per_request_and_forwarded_without_id_prefix(): void
    {
        $this->laravel->me('employee')->me('employee');

        $response = (new McpTestClient($this->laravel, $this->storage, '12|abcDEF123'))->initialize();

        $this->assertSame(200, $response->getStatusCode());
        // 2 request MCP (initialize + initialized) -> tepat 2 panggilan /auth/me, bukan 4
        $this->assertCount(2, $this->laravel->requests());
        foreach ($this->laravel->requests() as $request) {
            $this->assertSame('/api/v1/auth/me', $request->getUri()->getPath());
            $this->assertSame('Bearer abcDEF123', $request->getHeaderLine('Authorization'));
        }
    }

    public function test_session_cannot_be_used_by_another_user(): void
    {
        $owner = $this->clientAs('employee');

        // Pengguna lain (id berbeda) memakai Mcp-Session-Id milik owner
        $this->laravel->me('technician', id: 99);
        $intruder = $owner->withTokenSameSession('99|token-lain');

        $response = $intruder->post(['jsonrpc' => '2.0', 'id' => 50, 'method' => 'tools/list']);

        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_validator_claims_never_contain_the_raw_token(): void
    {
        $laravel = (new FakeLaravel())->me('manager', id: 5, name: 'Manajer');
        $currentUser = new CurrentUser();
        $validator = new SanctumTokenValidator($laravel->client(), $currentUser, 'http://127.0.0.1:8001');

        $result = $validator->validate('rahasia-token-123');

        $this->assertTrue($result->isAllowed());
        $claims = $result->getAccessToken()?->getClaims() ?? [];
        $this->assertSame(['iss' => 'http://127.0.0.1:8001', 'sub' => '5', 'role' => 'manager'], $claims);
        $this->assertStringNotContainsString('rahasia-token-123', print_r($currentUser->get(), true), 'Token harus tersembunyi dari dump.');
        $this->assertSame('rahasia-token-123', $currentUser->get()->token());
    }

    public function test_normalizer_only_strips_sanctum_id_prefix(): void
    {
        $cases = [
            'Bearer 12|abc' => 'Bearer abc',
            'Bearer abc' => 'Bearer abc',
            'Bearer x|abc' => 'Bearer x|abc',   // bukan awalan angka: dibiarkan (SDK menolak sebagai malformed)
            'Basic dXNlcjpwYXNz' => 'Basic dXNlcjpwYXNz',
        ];

        foreach ($cases as $header => $expected) {
            $request = new ServerRequest('POST', 'http://127.0.0.1:8100/', ['Authorization' => $header]);
            $this->assertSame($expected, SanctumBearerNormalizer::normalize($request)->getHeaderLine('Authorization'), $header);
        }
    }
}
