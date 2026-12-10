<?php

declare(strict_types=1);

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Mencatat setiap request HTTP ke MCP Server beserta status jawabannya, termasuk request
 * yang ditolak middleware lain (401 tanpa token, 403 Origin/Host). Dipasang paling depan.
 *
 * Yang dicatat hanya metadata: method, path, status, Origin, ada/tidaknya Bearer token,
 * versi protokol MCP, dan User-Agent. Isi token dan body request TIDAK pernah dicatat.
 */
final class AccessLogMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        $this->logger->info('HTTP request', [
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
            'status' => $response->getStatusCode(),
            'origin' => $request->getHeaderLine('Origin') ?: null,
            'has_bearer' => (bool) preg_match('/^Bearer\s+\S+/i', $request->getHeaderLine('Authorization')),
            'mcp_protocol_version' => $request->getHeaderLine('MCP-Protocol-Version') ?: null,
            'user_agent' => mb_substr($request->getHeaderLine('User-Agent'), 0, 120) ?: null,
        ]);

        return $response;
    }
}
