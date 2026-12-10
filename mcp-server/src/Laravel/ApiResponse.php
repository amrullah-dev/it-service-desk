<?php

declare(strict_types=1);

namespace App\Laravel;

/**
 * Hasil satu panggilan ke REST API Laravel.
 *
 * Laravel selalu membalas JSON: sukses {"data", "message"} dan error {"message", "errors"?}.
 */
final class ApiResponse
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public readonly int $status,
        public readonly array $body,
    ) {
    }

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function data(): mixed
    {
        return $this->body['data'] ?? null;
    }

    public function message(): ?string
    {
        $message = $this->body['message'] ?? null;

        return is_string($message) ? $message : null;
    }
}
