<?php

declare(strict_types=1);

namespace App\Auth;

use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\Transport\Http\OAuth\AuthorizationResult;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Wajibkan Bearer token Sanctum di setiap request MCP, TANPA mengiklankan OAuth.
 *
 * Kenapa tidak memakai AuthorizationMiddleware bawaan SDK (dipakai sejak Task 11)?
 * Middleware itu selalu menerbitkan metadata OAuth (RFC 9728) dan menunjuk server otorisasi.
 * Proyek ini tidak punya server OAuth: token adalah token Sanctum milik pengguna. Custom
 * connector Claude yang melihat metadata itu menganggap server butuh login OAuth
 * ("Perlu masuk") dan tidak memakai API key yang sudah diisi (Task 15).
 *
 * Aturan keamanan tetap sama seperti sebelumnya:
 * - tanpa token / token salah, kedaluwarsa, dicabut, akun nonaktif -> 401;
 * - Laravel tidak bisa dihubungi -> 503 + Retry-After;
 * - token sah -> identitas (iss/sub/role, tanpa token mentah) diteruskan ke SDK lewat atribut
 *   AccessToken, sehingga session MCP tetap hanya melayani pengguna yang membukanya.
 */
final class BearerTokenMiddleware implements MiddlewareInterface
{
    private const REALM = 'IT Service Desk MCP';

    private readonly Psr17Factory $factory;

    public function __construct(private readonly SanctumTokenValidator $validator)
    {
        $this->factory = new Psr17Factory();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Tidak ada dokumen discovery OAuth sama sekali, supaya client tidak mencoba login OAuth
        if (str_starts_with($request->getUri()->getPath(), '/.well-known/')) {
            return $this->json(404, ['error' => 'not_found', 'error_description' => 'Server ini memakai Bearer token, bukan OAuth.']);
        }

        // Preflight CORS tidak membawa kredensial; transport menjawabnya tanpa menjalankan apa pun
        if ($request->getMethod() === 'OPTIONS') {
            return $handler->handle($request);
        }

        // Token Sanctum "ID|acak" dinormalisasi menjadi "acak" (lihat SanctumBearerNormalizer)
        $token = SanctumBearerNormalizer::bearerToken($request);
        if ($token === null) {
            return $this->challenge(AuthorizationResult::unauthorized(null, 'Kirim header Authorization: Bearer <token>.'));
        }

        $result = $this->validator->validate($token);
        $accessToken = $result->getAccessToken();
        if (! $result->isAllowed() || ! $accessToken instanceof AccessToken) {
            return $this->challenge($result);
        }

        return $handler->handle($request->withAttribute(AccessToken::class, $accessToken));
    }

    /**
     * 401 dengan tantangan Bearer biasa (tanpa resource_metadata OAuth), atau 503 + Retry-After.
     */
    private function challenge(AuthorizationResult $result): ResponseInterface
    {
        if ($result->getStatusCode() === 503) {
            $response = $this->json(503, ['error' => 'temporarily_unavailable', 'error_description' => 'Layanan IT Service Desk sedang tidak bisa dihubungi.']);

            return $result->getRetryAfter() === null ? $response : $response->withHeader('Retry-After', (string) $result->getRetryAfter());
        }

        $parts = ['realm="'.self::REALM.'"'];
        if ($result->getError() !== null) {
            $parts[] = 'error="'.$this->quote($result->getError()).'"';
        }
        if ($result->getErrorDescription() !== null) {
            $parts[] = 'error_description="'.$this->quote($result->getErrorDescription()).'"';
        }

        return $this->json($result->getStatusCode(), array_filter([
            'error' => $result->getError() ?? 'unauthorized',
            'error_description' => $result->getErrorDescription(),
        ]))->withHeader('WWW-Authenticate', 'Bearer '.implode(', ', $parts));
    }

    /** Nilai quoted-string yang aman untuk header (tanpa karakter kontrol). */
    private function quote(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], preg_replace('/[\x00-\x1F\x7F]/', '', $value) ?? '');
    }

    /** @param array<string, mixed> $body */
    private function json(int $status, array $body): ResponseInterface
    {
        return $this->factory->createResponse($status)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->factory->createStream(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }
}
