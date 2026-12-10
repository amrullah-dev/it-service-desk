<?php

declare(strict_types=1);

namespace App\Tools;

use Mcp\Server\Exception\ToolCallException;

/**
 * Tiga MCP tool untuk Employee: buat_tiket, daftar_tiket_saya, kelola_tiket_saya.
 * Semua aksi berlaku hanya untuk tiket milik pengguna sendiri (dibatasi Laravel).
 */
final class EmployeeTools extends ToolSupport
{
    /**
     * buat_tiket -> POST /employee/tickets
     *
     * @return array<string, mixed>
     */
    public function createTicket(string $title, string $description, string $category, string $priority): array
    {
        $response = $this->call('POST', 'employee/tickets', [
            'title' => $title,
            'description' => $description,
            'category_id' => $this->resolveCategoryId($category),
            'priority' => $priority,
        ]);

        return $this->single($response, 'ticket');
    }

    /**
     * daftar_tiket_saya -> GET /employee/tickets, atau GET /employee/tickets/{id} bila ticket_id diisi
     *
     * @return array<string, mixed>
     */
    public function listMyTickets(?int $ticket_id = null, ?string $status = null, ?int $page = null, ?int $per_page = null): array
    {
        if ($ticket_id !== null) {
            return $this->single($this->call('GET', "employee/tickets/{$ticket_id}"), 'ticket');
        }

        return $this->paginated(
            $this->call('GET', 'employee/tickets', query: ['status' => $status, 'page' => $page, 'per_page' => $per_page]),
            'tickets',
        );
    }

    /**
     * kelola_tiket_saya -> PUT /employee/tickets/{id} (action update) atau POST .../cancel (action cancel)
     *
     * Untuk update, field yang tidak diisi diambil dari data tiket saat ini, karena
     * endpoint PUT mewajibkan judul, deskripsi, kategori, dan prioritas lengkap.
     *
     * @return array<string, mixed>
     */
    public function manageMyTicket(
        int $ticket_id,
        string $action,
        ?string $title = null,
        ?string $description = null,
        ?string $category = null,
        ?string $priority = null,
    ): array {
        if ($action === 'cancel') {
            return $this->single($this->call('POST', "employee/tickets/{$ticket_id}/cancel"), 'ticket');
        }

        if ($action !== 'update') {
            throw new ToolCallException('action harus "update" atau "cancel".');
        }

        if ($title === null && $description === null && $category === null && $priority === null) {
            throw new ToolCallException('Isi minimal satu dari title, description, category, atau priority untuk action update.');
        }

        // Data saat ini sekaligus memastikan tiket memang milik pengguna (selain itu Laravel membalas 404)
        $current = $this->call('GET', "employee/tickets/{$ticket_id}")->data();

        $response = $this->call('PUT', "employee/tickets/{$ticket_id}", [
            'title' => $title ?? $current['title'],
            'description' => $description ?? $current['description'],
            'category_id' => $category !== null ? $this->resolveCategoryId($category) : $current['category']['id'],
            'priority' => $priority ?? $current['priority'],
        ]);

        return $this->single($response, 'ticket');
    }
}
