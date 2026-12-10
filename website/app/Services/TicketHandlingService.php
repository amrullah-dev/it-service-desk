<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Exceptions\TicketActionNotAllowedException;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Aturan bisnis penanganan tiket oleh Technician: mulai penanganan dan menyelesaikan.
 *
 * Siapa yang boleh melakukan aksi dicek oleh TicketPolicy; Service memeriksa ulang
 * status dan Technician di dalam transaksi (baris tiket dikunci) agar aturan tetap
 * dipatuhi walaupun dipanggil dari API/MCP atau ada dua request bersamaan.
 */
class TicketHandlingService
{
    public function __construct(
        private readonly TicketActivityLogger $activities,
        private readonly TicketNotifier $notifier,
    ) {}

    /**
     * assigned -> in_progress
     */
    public function startHandling(Ticket $ticket, User $technician): Ticket
    {
        return DB::transaction(function () use ($ticket, $technician) {
            $locked = $this->lockAndCheck($ticket, $technician, TicketStatus::Assigned, 'dimulai');

            $locked->update(['status' => TicketStatus::InProgress]);

            $this->activities->log(
                $locked,
                $technician,
                TicketActivityLogger::STARTED,
                ['status' => TicketStatus::Assigned->value],
                ['status' => TicketStatus::InProgress->value],
            );

            DB::afterCommit(fn () => $this->notifier->handlingStarted($locked, $technician));

            return $ticket->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * in_progress -> resolved, dengan catatan penyelesaian wajib.
     */
    public function resolve(Ticket $ticket, User $technician, string $resolutionNote): Ticket
    {
        return DB::transaction(function () use ($ticket, $technician, $resolutionNote) {
            $locked = $this->lockAndCheck($ticket, $technician, TicketStatus::InProgress, 'diselesaikan');

            $locked->update([
                'status' => TicketStatus::Resolved,
                'resolution_note' => $resolutionNote,
                'resolved_at' => now(),
            ]);

            // Isi catatan tidak disalin ke log; cukup perubahan status (isi ada di tickets.resolution_note)
            $this->activities->log(
                $locked,
                $technician,
                TicketActivityLogger::RESOLVED,
                ['status' => TicketStatus::InProgress->value],
                ['status' => TicketStatus::Resolved->value],
            );

            DB::afterCommit(fn () => $this->notifier->ticketResolved($locked, $technician));

            return $ticket->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Ambil ulang tiket dengan kunci baris (SELECT ... FOR UPDATE), lalu pastikan
     * tiket masih ditugaskan ke Technician ini dan statusnya sesuai.
     */
    private function lockAndCheck(Ticket $ticket, User $technician, TicketStatus $expected, string $action): Ticket
    {
        /** @var Ticket $locked */
        $locked = Ticket::query()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->technician_id !== $technician->id) {
            throw new TicketActionNotAllowedException(
                "Tiket {$locked->ticket_number} tidak ditugaskan kepada Anda."
            );
        }

        if ($locked->status !== $expected) {
            throw new TicketActionNotAllowedException(
                "Tiket {$locked->ticket_number} tidak bisa {$action} karena statusnya {$locked->status->label()}."
            );
        }

        return $locked;
    }
}
