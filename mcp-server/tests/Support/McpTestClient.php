<?php

declare(strict_types=1);

namespace Tests\Support;

use App\McpApplication;
use App\Support\Config;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;

/**
 * Klien MCP di dalam proses untuk unit test.
 *
 * Setiap request membuat McpApplication baru (seperti satu request PHP sungguhan) dengan
 * Laravel tiruan yang sama, lalu menjalankan protokol MCP lewat Streamable HTTP transport.
 */
final class McpTestClient
{
    private string $session = '';
    private int $id = 0;

    public function __construct(
        private readonly FakeLaravel $laravel,
        private readonly string $storagePath,
        private readonly ?string $token = '12|token-uji-sah',
    ) {
    }

    public static function config(): Config
    {
        return Config::fromArray([
            'LARAVEL_API_URL' => 'http://127.0.0.1:8001/api/v1',
            'MCP_PUBLIC_URL' => 'http://127.0.0.1:8100/',
            'MCP_ALLOWED_HOSTS' => '127.0.0.1,localhost',
        ]);
    }

    /**
     * Klien lain dengan token berbeda tetapi Mcp-Session-Id yang sama (simulasi pembajakan session).
     */
    public function withTokenSameSession(string $token): self
    {
        $other = new self($this->laravel, $this->storagePath, $token);
        $other->session = $this->session;

        return $other;
    }

    /** Kirim initialize + notifications/initialized dan simpan Mcp-Session-Id. */
    public function initialize(): ResponseInterface
    {
        $response = $this->post(['jsonrpc' => '2.0', 'id' => ++$this->id, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => new \stdClass(),
            'clientInfo' => ['name' => 'phpunit', 'version' => '1.0'],
        ]]);
        $this->session = $response->getHeaderLine('Mcp-Session-Id');

        if ($this->session !== '') {
            // Setiap request divalidasi ulang ke /auth/me; antrean respons disiapkan oleh test
            $this->post(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
        }

        return $response;
    }

    /** @return array<string, mixed> isi JSON-RPC (result atau error) */
    public function request(string $method, array $params = []): array
    {
        return self::decode($this->post(['jsonrpc' => '2.0', 'id' => ++$this->id, 'method' => $method, 'params' => (object) $params]));
    }

    /** @return list<string> */
    public function toolNames(): array
    {
        return array_column($this->request('tools/list')['result']['tools'] ?? [], 'name');
    }

    /** @return list<array<string, mixed>> */
    public function tools(): array
    {
        return $this->request('tools/list')['result']['tools'] ?? [];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public function callTool(string $name, array $arguments = []): array
    {
        return $this->request('tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
    }

    /** @param array<string, mixed> $payload */
    public function post(array $payload): ResponseInterface
    {
        $headers = [
            'Host' => '127.0.0.1:8100',
            'Accept' => 'application/json, text/event-stream',
            'Content-Type' => 'application/json',
        ];
        if ($this->token !== null) {
            $headers['Authorization'] = 'Bearer '.$this->token;
        }
        if ($this->session !== '') {
            $headers['Mcp-Session-Id'] = $this->session;
            $headers['MCP-Protocol-Version'] = '2025-06-18';
        }

        $request = new ServerRequest('POST', 'http://127.0.0.1:8100/', $headers, json_encode($payload, JSON_THROW_ON_ERROR));
        $app = new McpApplication(self::config(), $this->storagePath, new NullLogger(), $this->laravel->client());

        return $app->handle($request);
    }

    /** @return array<string, mixed> */
    public static function decode(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        if (preg_match('/^data: (.+)$/m', $body, $matches)) {
            $body = $matches[1];
        }

        return json_decode($body, true) ?? [];
    }
}
