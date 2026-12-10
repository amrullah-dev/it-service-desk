<?php

declare(strict_types=1);

namespace App\Tools;

use Mcp\Server\Exception\ToolCallException;

/**
 * Tiga MCP tool untuk Manager: monitoring_tiket, kelola_penugasan_tiket, laporan_service_desk.
 */
final class ManagerTools extends ToolSupport
{
    /**
     * monitoring_tiket -> GET /manager/tickets (filter), atau GET /manager/tickets/{id} bila ticket_id diisi
     *
     * @return array<string, mixed>
     */
    public function monitorTickets(
        ?int $ticket_id = null,
        ?string $q = null,
        ?string $status = null,
        ?string $priority = null,
        ?int $category_id = null,
        ?string $technician = null,
        ?int $page = null,
        ?int $per_page = null,
    ): array {
        if ($ticket_id !== null) {
            return $this->single($this->call('GET', "manager/tickets/{$ticket_id}"), 'ticket');
        }

        return $this->paginated($this->call('GET', 'manager/tickets', query: [
            'q' => $q,
            'status' => $status,
            'priority' => $priority,
            'category_id' => $category_id,
            'technician' => $technician,
            'page' => $page,
            'per_page' => $per_page,
        ]), 'tickets');
    }

    /**
     * kelola_penugasan_tiket
     * - action "list_technicians": GET /manager/technicians?active=1 (Technician aktif + beban kerja)
     * - action "assign": POST /manager/tickets/{id}/assign (tugaskan atau ganti Technician)
     *
     * @return array<string, mixed>
     */
    public function manageAssignment(string $action, ?int $ticket_id = null, ?int $technician_id = null, ?string $note = null): array
    {
        if ($action === 'list_technicians') {
            return $this->single($this->call('GET', 'manager/technicians', query: ['active' => 1]), 'technicians');
        }

        if ($action !== 'assign') {
            throw new ToolCallException('action harus "assign" atau "list_technicians".');
        }

        if ($ticket_id === null || $technician_id === null) {
            throw new ToolCallException('ticket_id dan technician_id wajib diisi untuk action assign. Gunakan action list_technicians untuk melihat ID Technician.');
        }

        $body = ['technician_id' => $technician_id];
        if ($note !== null) {
            $body['note'] = $note;
        }

        return $this->single($this->call('POST', "manager/tickets/{$ticket_id}/assign", $body), 'ticket');
    }

    /**
     * laporan_service_desk -> GET /manager/reports?from=&to= (format Y-m-d; bawaan Laravel 30 hari terakhir)
     *
     * @return array<string, mixed>
     */
    public function serviceDeskReport(?string $from = null, ?string $to = null): array
    {
        return $this->single($this->call('GET', 'manager/reports', query: ['from' => $from, 'to' => $to]), 'report');
    }
}
