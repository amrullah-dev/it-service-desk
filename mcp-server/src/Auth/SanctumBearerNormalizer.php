<?php

declare(strict_types=1);

namespace App\Auth;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Menyesuaikan token Sanctum agar diterima AuthorizationMiddleware dari SDK.
 *
 * POST /api/v1/auth/login mengembalikan token berbentuk "ID|acak". SDK hanya menerima karakter
 * token RFC 6750 (tanpa "|"), sehingga header "Bearer 12|abc" dianggap rusak (400).
 * Sanctum tetap bisa mencari token tanpa awalan ID (lewat hash bagian acaknya), jadi
 * awalan "ID|" dibuang di sini: pengguna cukup menyalin token apa adanya dari respons login.
 */
final class SanctumBearerNormalizer implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeaderLine('Authorization');

        // Hanya bentuk persis "Bearer <angka>|<token>"; header lain diteruskan tanpa perubahan
        if (preg_match('/^Bearer +\d+\|(\S+)$/i', $header, $matches)) {
            $request = $request->withHeader('Authorization', 'Bearer '.$matches[1]);
        }

        return $handler->handle($request);
    }
}
