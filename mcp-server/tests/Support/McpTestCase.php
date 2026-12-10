<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * Induk test yang butuh MCP Server lengkap: folder session sementara + Laravel tiruan.
 */
abstract class McpTestCase extends TestCase
{
    protected FakeLaravel $laravel;
    protected string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->laravel = new FakeLaravel();
        $this->storage = sys_get_temp_dir().'/mcp-test-'.bin2hex(random_bytes(6));
        mkdir($this->storage.'/sessions', 0775, true);
    }

    protected function tearDown(): void
    {
        // Semua respons tiruan harus terpakai: request ke Laravel sesuai yang diharapkan test
        $this->assertSame(0, $this->laravel->pending(), 'Masih ada respons Laravel tiruan yang tidak terpakai.');
        $this->removeDirectory($this->storage);

        parent::tearDown();
    }

    /** Klien MCP yang sudah initialize sebagai role tertentu (2 request -> 2x /auth/me). */
    protected function clientAs(string $role, string $token = '12|token-uji-sah'): McpTestClient
    {
        $this->laravel->me($role)->me($role);
        $client = new McpTestClient($this->laravel, $this->storage, $token);
        $client->initialize();

        return $client;
    }

    /**
     * Panggil tool lewat MCP. Urutan antrean Laravel tiruan: /auth/me untuk request ini,
     * lalu respons endpoint yang akan dipanggil tool (sesuai urutan di $responses).
     *
     * @param array<string, mixed>                          $arguments
     * @param list<array{0: int, 1: array<string, mixed>}> $responses [status, body] per panggilan Laravel
     *
     * @return array<string, mixed> isi JSON-RPC (result atau error)
     */
    protected function call(McpTestClient $client, string $role, string $tool, array $arguments = [], array $responses = []): array
    {
        $this->laravel->me($role);
        foreach ($responses as [$status, $body]) {
            $this->laravel->respond($status, $body);
        }

        return $client->callTool($tool, $arguments);
    }

    /** Teks hasil tool (content[0].text). */
    protected static function text(array $rpc): string
    {
        return $rpc['result']['content'][0]['text'] ?? ($rpc['error']['message'] ?? '');
    }

    protected static function isToolError(array $rpc): bool
    {
        return ($rpc['result']['isError'] ?? false) === true;
    }

    /** @return array<string, mixed> body JSON request ke Laravel */
    protected static function jsonBody(\Psr\Http\Message\RequestInterface $request): array
    {
        return json_decode((string) $request->getBody(), true) ?? [];
    }

    private function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
