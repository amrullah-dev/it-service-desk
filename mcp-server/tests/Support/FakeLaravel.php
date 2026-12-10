<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Laravel\LaravelApiClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Laravel REST API tiruan untuk unit test.
 *
 * Respons diantrekan berurutan; setiap request yang dikirim MCP Server dicatat di history
 * supaya test bisa memastikan endpoint, body, dan token yang diteruskan.
 */
final class FakeLaravel
{
    private MockHandler $mock;

    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    public function __construct()
    {
        $this->mock = new MockHandler();
    }

    public function client(): LaravelApiClient
    {
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));

        return new LaravelApiClient('http://127.0.0.1:8001/api/v1', 5, new Client([
            'handler' => $stack,
            'base_uri' => 'http://127.0.0.1:8001/api/v1/',
            'http_errors' => false,
        ]));
    }

    /**
     * Antrekan respons JSON.
     *
     * @param array<string, mixed> $body
     */
    public function respond(int $status, array $body): self
    {
        $this->mock->append(new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR)));

        return $this;
    }

    /** Antrekan respons sukses GET /auth/me untuk role tertentu. */
    public function me(string $role, int $id = 7, string $name = 'Pengguna Uji'): self
    {
        return $this->respond(200, ['data' => ['id' => $id, 'name' => $name, 'role' => $role], 'message' => 'Identitas token aktif.']);
    }

    /** Antrekan gangguan koneksi (Laravel mati). */
    public function down(): self
    {
        $this->mock->append(new \GuzzleHttp\Exception\ConnectException('Connection refused', new \GuzzleHttp\Psr7\Request('GET', 'x')));

        return $this;
    }

    /** @return list<RequestInterface> */
    public function requests(): array
    {
        return array_map(fn (array $entry): RequestInterface => $entry['request'], $this->history);
    }

    /** Request terakhir yang dikirim ke Laravel. */
    public function last(): RequestInterface
    {
        $requests = $this->requests();

        return end($requests) ?: throw new \LogicException('Belum ada request ke Laravel.');
    }

    /** Sisa respons yang belum terpakai (harus 0 di akhir test). */
    public function pending(): int
    {
        return $this->mock->count();
    }
}
