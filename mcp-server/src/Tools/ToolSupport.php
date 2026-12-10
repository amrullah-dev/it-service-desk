<?php

declare(strict_types=1);

namespace App\Tools;

use App\Auth\CurrentUser;
use App\Laravel\ApiResponse;
use App\Laravel\LaravelApiClient;
use App\Laravel\LaravelUnavailableException;
use Mcp\Server\Exception\ToolCallException;

/**
 * Dasar semua MCP tool: memanggil Laravel API atas nama pengguna yang sedang login.
 *
 * Aturan yang berlaku untuk semua tool:
 * - Token diambil dari CurrentUser (hasil validasi /auth/me), tidak pernah dari argumen AI.
 * - Hak akses diputuskan Laravel. Respons 4xx diteruskan sebagai ToolCallException,
 *   sehingga AI menerima hasil tool berstatus error berisi pesan Laravel (bukan crash).
 */
abstract class ToolSupport
{
    /** Status tiket yang dikenal Laravel (enum TicketStatus). */
    public const STATUSES = ['open', 'assigned', 'in_progress', 'resolved', 'cancelled'];

    /** Prioritas tiket yang dikenal Laravel (enum TicketPriority). */
    public const PRIORITIES = ['low', 'medium', 'high', 'critical'];

    public function __construct(
        protected readonly LaravelApiClient $api,
        protected readonly CurrentUser $currentUser,
    ) {
    }

    /**
     * Panggil Laravel dan kembalikan respons sukses; selain itu lempar ToolCallException.
     *
     * @param array<string, mixed>|null $json
     * @param array<string, mixed>      $query
     */
    protected function call(string $method, string $path, ?array $json = null, array $query = []): ApiResponse
    {
        try {
            $response = $this->api->request($method, $path, $this->currentUser->get()->token(), $json, $this->withoutNulls($query));
        } catch (LaravelUnavailableException) {
            throw new ToolCallException('Layanan IT Service Desk sedang tidak bisa dihubungi. Coba lagi beberapa saat lagi.');
        }

        if (! $response->successful()) {
            throw new ToolCallException($this->describeError($response));
        }

        return $response;
    }

    /**
     * Ringkas respons daftar berhalaman: {"tickets": [...], "meta": {...}}.
     *
     * @return array<string, mixed>
     */
    protected function paginated(ApiResponse $response, string $key): array
    {
        return [
            $key => $response->data() ?? [],
            'meta' => $response->body['meta'] ?? null,
            'message' => $response->message(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function single(ApiResponse $response, string $key): array
    {
        return [$key => $response->data(), 'message' => $response->message()];
    }

    /**
     * Cari kategori aktif berdasarkan nama (tanpa beda huruf besar/kecil) atau ID.
     *
     * @return int ID kategori
     */
    protected function resolveCategoryId(string|int $category): int
    {
        $categories = $this->call('GET', 'categories/active')->data() ?? [];
        $needle = mb_strtolower(trim((string) $category));

        foreach ($categories as $item) {
            if ((string) $item['id'] === $needle || mb_strtolower($item['name']) === $needle) {
                return (int) $item['id'];
            }
        }

        $names = implode(', ', array_map(fn (array $item): string => $item['name'], $categories));

        throw new ToolCallException("Kategori \"{$category}\" tidak ditemukan atau tidak aktif. Pilihan: {$names}.");
    }

    /**
     * Pesan error Laravel yang mudah dibaca AI, termasuk detail validasi bila ada.
     */
    private function describeError(ApiResponse $response): string
    {
        $message = $response->message() ?? 'Permintaan ditolak.';

        $errors = $response->body['errors'] ?? null;
        if (is_array($errors) && $errors !== []) {
            $details = [];
            foreach ($errors as $field => $messages) {
                $details[] = $field.': '.implode(' ', (array) $messages);
            }
            $message .= ' Detail: '.implode('; ', $details);
        }

        return "[{$response->status}] {$message}";
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function withoutNulls(array $values): array
    {
        return array_filter($values, fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
