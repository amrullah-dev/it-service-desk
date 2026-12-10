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
    /** Urutan level PSR-3, dari paling ringan. */
    private const LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    /**
     * @param string $minLevel level terendah yang dicatat. Bawaan "info": log debug SDK memuat
     *                         argumen tool (isi tiket), jadi tidak ditulis ke file.
     */
    public function __construct(private readonly string $path, private readonly string $minLevel = 'info')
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
        if (array_search((string) $level, self::LEVELS, true) < array_search($this->minLevel, self::LEVELS, true)) {
            return;
        }

        // Exception diringkas: pesan dan kelasnya saja, tanpa trace dan argumen
        foreach ($context as $key => $value) {
            if ($value instanceof \Throwable) {
                $context[$key] = get_class($value).': '.$value->getMessage();
            }
        }

        $line = json_encode([
            'time' => date(DATE_ATOM),
            'level' => (string) $level,
            'message' => (string) $message,
            'context' => $context,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        @file_put_contents($this->path, $line.PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
