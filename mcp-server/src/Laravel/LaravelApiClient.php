<?php

declare(strict_types=1);

namespace App\Laravel;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Satu-satunya pintu dari MCP Server ke Laravel.
 *
 * - Selalu memakai token milik pengguna yang sedang memanggil MCP (tidak ada token bersama).
 * - Tidak pernah menyentuh database; aturan bisnis dan otorisasi tetap di Laravel.
 * - Status 4xx dikembalikan apa adanya (ApiResponse) supaya tool bisa meneruskan pesan Laravel;
 *   gangguan koneksi atau 5xx dilempar sebagai LaravelUnavailableException.
 */
final class LaravelApiClient
{
    private readonly ClientInterface $http;

    public function __construct(string $baseUrl, float $timeout, ?ClientInterface $http = null)
    {
        $this->http = $http ?? new Client([
            'base_uri' => rtrim($baseUrl, '/').'/',
            'timeout' => $timeout,
            'http_errors' => false,   // 4xx/5xx tidak dilempar Guzzle; status dibaca sendiri
            'allow_redirects' => false,
        ]);
    }

    /**
     * @param array<string, mixed>|null $json  body JSON (POST/PUT/PATCH)
     * @param array<string, mixed>      $query query string (GET)
     *
     * @throws LaravelUnavailableException
     */
    public function request(string $method, string $path, string $token, ?array $json = null, array $query = []): ApiResponse
    {
        $options = [
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ],
        ];
        if ($json !== null) {
            $options['json'] = $json;
        }
        if ($query !== []) {
            $options['query'] = $query;
        }

        try {
            // Path relatif terhadap base URL /api/v1, misalnya "auth/me"
            $response = $this->http->request($method, ltrim($path, '/'), $options);
        } catch (GuzzleException $e) {
            throw new LaravelUnavailableException('Laravel API tidak bisa dihubungi.', 0, $e);
        }

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);

        if ($status >= 500 || ! is_array($body)) {
            throw new LaravelUnavailableException("Laravel API membalas status {$status} yang tidak bisa diproses.");
        }

        return new ApiResponse($status, $body);
    }
}
