<?php

declare(strict_types=1);

namespace App\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Logger PSR-3 sederhana: satu baris JSON per kejadian ke storage/logs/mcp.log.
 *
 * Jangan pernah mengirim token atau password ke logger ini; validator dan client
 * hanya mencatat pesan dan alasan umum.
 */
final class FileLogger extends AbstractLogger
{
    public function __construct(private readonly string $path)
    {
        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $line = json_encode([
            'time' => date(DATE_ATOM),
            'level' => (string) $level,
            'message' => (string) $message,
            'context' => $context,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        @file_put_contents($this->path, $line.PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
