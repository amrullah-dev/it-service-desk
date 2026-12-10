<?php

declare(strict_types=1);

namespace App\Tools;

use Mcp\Server\Exception\ToolCallException;

/**
 * Tiga MCP tool untuk Technician: daftar_tiket_teknisi, update_penanganan_tiket, selesaikan_tiket.
 * Semua aksi berlaku hanya untuk tiket yang sedang ditugaskan kepada pengguna (dibatasi Laravel).
 */
final class TechnicianTools extends ToolSupport
{
    /**
     * daftar_tiket_teknisi -> GET /technician/tickets, atau GET /technician/tickets/{id} bila ticket_id diisi
     *
     * @return array<string, mixed>
     */
    public function listAssignedTickets(?int $ticket_id = null, ?string $status = null, ?int $page = null, ?int $per_page = null): array
    {
        if ($ticket_id !== null) {
            return $this->single($this->call('GET', "technician/tickets/{$ticket_id}"), 'ticket');
        }

        return $this->paginated(
            $this->call('GET', 'technician/tickets', query: ['status' => $status, 'page' => $page, 'per_page' => $per_page]),
            'tickets',
        );
    }

    /**
     * update_penanganan_tiket -> PATCH /technician/tickets/{id}/handling
     * action "start": assigned -> in_progress; action "note": tambah catatan internal.
     *
     * @return array<string, mixed>
     */
    public function updateHandling(int $ticket_id, string $action, ?string $note = null): array
    {
        if (! in_array($action, ['start', 'note'], true)) {
            throw new ToolCallException('action harus "start" atau "note".');
        }

        $body = ['action' => $action];
        if ($action === 'note') {
            $body['note'] = $note;
        }

        $response = $this->call('PATCH', "technician/tickets/{$ticket_id}/handling", $body);

        // start mengembalikan tiket, note mengembalikan catatan internal yang dibuat
        return $this->single($response, $action === 'start' ? 'ticket' : 'note');
    }

    /**
     * selesaikan_tiket -> POST /technician/tickets/{id}/resolve
     *
     * @return array<string, mixed>
     */
    public function resolveTicket(int $ticket_id, string $resolution_note): array
    {
        $response = $this->call('POST', "technician/tickets/{$ticket_id}/resolve", ['resolution_note' => $resolution_note]);

        return $this->single($response, 'ticket');
    }
}
