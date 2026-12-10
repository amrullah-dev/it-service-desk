<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Konfigurasi MCP Server, dibaca dari file .env lalu divalidasi sekali di awal request.
 *
 * Sengaja tanpa library dotenv: format .env proyek ini sederhana (KEY=VALUE per baris),
 * dan nilai yang sudah ada di environment proses (misalnya dari shell) tetap menang.
 */
final class Config
{
    /**
     * @param list<string> $allowedHosts
     */
    private function __construct(
        public readonly string $laravelApiUrl,
        public readonly float $laravelApiTimeout,
        public readonly string $publicUrl,
        public readonly array $allowedHosts,
    ) {
    }

    public static function fromEnvFile(string $path): self
    {
        $values = is_file($path) ? self::parseEnvFile($path) : [];

        // Variabel environment proses mengalahkan isi file .env
        return self::fromArray($values, useProcessEnv: true);
    }

    /**
     * @param array<string, string> $values
     */
    public static function fromArray(array $values, bool $useProcessEnv = false): self
    {
        $get = static fn (string $key, string $default = ''): string => (string) ($useProcessEnv && getenv($key) !== false ? getenv($key) : ($values[$key] ?? $default));

        $apiUrl = rtrim($get('LARAVEL_API_URL'), '/');
        if (! filter_var($apiUrl, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('LARAVEL_API_URL wajib diisi dengan URL yang valid.');
        }

        $publicUrl = $get('MCP_PUBLIC_URL');
        if (! filter_var($publicUrl, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('MCP_PUBLIC_URL wajib diisi dengan URL yang valid.');
        }

        $timeout = (float) $get('LARAVEL_API_TIMEOUT', '10');
        $hosts = array_values(array_filter(array_map('trim', explode(',', $get('MCP_ALLOWED_HOSTS', '127.0.0.1,localhost')))));

        return new self($apiUrl, $timeout > 0 ? $timeout : 10.0, $publicUrl, $hosts);
    }

    /**
     * Base URL Laravel tanpa path API, dipakai sebagai penerbit token (issuer) di metadata MCP.
     */
    public function laravelOrigin(): string
    {
        $parts = parse_url($this->laravelApiUrl);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $parts['scheme'].'://'.$parts['host'].$port;
    }

    /**
     * @return array<string, string>
     */
    private static function parseEnvFile(string $path): array
    {
        $values = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = array_map('trim', explode('=', $line, 2));
            // Buang tanda kutip pembungkus: KEY="nilai" atau KEY='nilai'
            $values[$key] = trim($value, "\"'");
        }

        return $values;
    }
}
