<?php

declare(strict_types=1);

use GuzzleHttp\Client;

/**
 * Klien MCP minimal lewat HTTP untuk uji integrasi: satu session per pengguna.
 */
final class McpHttpClient
{
    private Client $http;
    private string $session = '';
    private int $id = 0;

    public function __construct(private readonly string $url, #[\SensitiveParameter] private readonly string $token, bool $initialize = true)
    {
        $this->http = new Client(['http_errors' => false, 'timeout' => 30]);

        if ($initialize) {
            $response = $this->send(['jsonrpc' => '2.0', 'id' => ++$this->id, 'method' => 'initialize', 'params' => [
                'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 'e2e', 'version' => '1'],
            ]]);
            $this->session = $response->getHeaderLine('Mcp-Session-Id');
            $this->send(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
        }
    }

    public function session(): string
    {
        return $this->session;
    }

    /** Klien dengan token ini tetapi memakai session milik orang lain. */
    public function withSession(string $session): self
    {
        $other = new self($this->url, $this->token, initialize: false);
        $other->session = $session;

        return $other;
    }

    /** @return list<string> */
    public function toolNames(): array
    {
        return array_column($this->decode($this->send($this->rpc('tools/list')))['result']['tools'] ?? [], 'name');
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{isError: bool, data: mixed, text: string}
     */
    public function call(string $tool, array $arguments = []): array
    {
        $body = $this->decode($this->send($this->rpc('tools/call', ['name' => $tool, 'arguments' => (object) $arguments])));
        $result = $body['result'] ?? [];

        return [
            'isError' => isset($body['error']) || ($result['isError'] ?? false) === true,
            'data' => $result['structuredContent'] ?? null,
            'text' => $result['content'][0]['text'] ?? ($body['error']['message'] ?? ''),
        ];
    }

    /** Kirim satu method dan kembalikan status HTTP saja. */
    public function rawCall(string $method): int
    {
        return $this->send($this->rpc($method))->getStatusCode();
    }

    /** @return array<string, mixed> */
    private function rpc(string $method, array $params = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => ++$this->id, 'method' => $method, 'params' => (object) $params];
    }

    /** @param array<string, mixed> $payload */
    private function send(array $payload): \Psr\Http\Message\ResponseInterface
    {
        $headers = ['Accept' => 'application/json, text/event-stream', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer '.$this->token];
        if ($this->session !== '') {
            $headers['Mcp-Session-Id'] = $this->session;
            $headers['MCP-Protocol-Version'] = '2025-06-18';
        }

        return $this->http->post($this->url, ['headers' => $headers, 'body' => json_encode($payload)]);
    }

    /** @return array<string, mixed> */
    private function decode(\Psr\Http\Message\ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        if (preg_match('/^data: (.+)$/m', $body, $matches)) {
            $body = $matches[1];
        }

        return json_decode($body, true) ?? [];
    }
}
