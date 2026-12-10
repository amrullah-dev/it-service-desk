<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\TicketActionNotAllowedException;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aturan bisnis penugasan Technician dan perubahan prioritas oleh Manager.
 *
 * - Tiket open ditugaskan -> status assigned.
 * - Tiket assigned/in_progress diganti Technician-nya -> status kembali assigned (catatan wajib).
 * - Tiket resolved/cancelled tidak bisa diubah.
 * Hak akses dicek TicketPolicy (assign, changePriority); Service memeriksa ulang di dalam
 * transaksi dengan baris tiket dikunci agar aman dari request ganda atau pemanggilan dari API/MCP.
 */
class TicketAssignmentService
{
    public function __construct(
        private readonly TicketActivityLogger $activities,
        private readonly TicketNotifier $notifier,
    ) {}

    /**
     * Tugaskan Technician pertama kali, atau ganti Technician yang sedang menangani.
     */
    public function assign(Ticket $ticket, User $manager, User $technician, ?string $note = null): Ticket
    {
        $this->ensureManager($manager);

        if (! $technician->hasRole(UserRole::Technician) || ! $technician->is_active) {
            throw new TicketActionNotAllowedException('Technician yang dipilih tidak valid atau sudah nonaktif.');
        }

        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        return DB::transaction(function () use ($ticket, $manager, $technician, $note) {
            $locked = $this->lockOpenTicket($ticket, 'ditugaskan');

            $previousId = $locked->technician_id;
            $isReassign = $previousId !== null;

            if ($previousId === $technician->id) {
                throw new TicketActionNotAllowedException(
                    "Tiket {$locked->ticket_number} sudah ditugaskan ke {$technician->name}."
                );
            }

            if ($isReassign && $note === null) {
                throw new TicketActionNotAllowedException('Catatan wajib diisi saat mengganti Technician.');
            }

            $now = now();
            $oldStatus = $locked->status;
            $previous = $isReassign ? User::query()->withTrashed()->find($previousId) : null;

            // Tutup penugasan yang masih aktif (jika ada), lalu buat penugasan baru
            TicketAssignment::query()
                ->where('ticket_id', $locked->id)
                ->whereNull('unassigned_at')
                ->update(['unassigned_at' => $now]);

            TicketAssignment::create([
                'ticket_id' => $locked->id,
                'technician_id' => $technician->id,
                'assigned_by' => $manager->id,
                'assigned_at' => $now,
                'note' => $note,
            ]);

            // Sesuai keputusan: penugasan baru (termasuk saat in_progress) selalu kembali ke assigned
            $locked->update([
                'technician_id' => $technician->id,
                'status' => TicketStatus::Assigned,
            ]);

            // Nama ikut disimpan sebagai jejak, supaya riwayat tetap terbaca walau nama berubah
            $this->activities->log(
                $locked,
                $manager,
                $isReassign ? TicketActivityLogger::REASSIGNED : TicketActivityLogger::ASSIGNED,
                [
                    'status' => $oldStatus->value,
                    'technician_id' => $previous?->id,
                    'technician_name' => $previous?->name,
                ],
                [
                    'status' => TicketStatus::Assigned->value,
                    'technician_id' => $technician->id,
                    'technician_name' => $technician->name,
                    'note' => $note,
                ],
            );

            DB::afterCommit(fn () => $this->notifier->ticketAssigned($locked, $manager, $technician, $previous));

            return $ticket->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Ubah prioritas tiket. Tidak ada perubahan jika prioritas sama.
     */
    public function changePriority(Ticket $ticket, User $manager, TicketPriority $priority): Ticket
    {
        $this->ensureManager($manager);

        return DB::transaction(function () use ($ticket, $manager, $priority) {
            $locked = $this->lockOpenTicket($ticket, 'diubah prioritasnya');

            $old = $locked->priority;
            if ($old === $priority) {
                return $ticket->setRawAttributes($locked->getAttributes(), true);
            }

            $locked->update(['priority' => $priority]);

            $this->activities->log(
                $locked,
                $manager,
                TicketActivityLogger::PRIORITY_CHANGED,
                ['priority' => $old->value],
                ['priority' => $priority->value],
            );

            return $ticket->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Pilihan Technician untuk form penugasan: hanya yang aktif, beserta jumlah tiket aktifnya
     * (assigned + in_progress) agar Manager bisa melihat beban kerja saat memilih.
     *
     * @return Collection<int, User>
     */
    public function technicianOptions(): Collection
    {
        return User::query()
            ->where('role', UserRole::Technician)
            ->where('is_active', true)
            ->withCount([
                'assignedTickets as active_tickets_count' => fn ($q) => $q->whereIn(
                    'status',
                    [TicketStatus::Assigned, TicketStatus::InProgress]
                ),
            ])
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Ambil ulang tiket dengan kunci baris dan pastikan belum berstatus akhir.
     */
    private function lockOpenTicket(Ticket $ticket, string $action): Ticket
    {
        /** @var Ticket $locked */
        $locked = Ticket::query()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->status->isTerminal()) {
            throw new TicketActionNotAllowedException(
                "Tiket {$locked->ticket_number} tidak bisa {$action} karena statusnya {$locked->status->label()}."
            );
        }

        return $locked;
    }

    private function ensureManager(User $user): void
    {
        if (! $user->hasRole(UserRole::Manager)) {
            throw new TicketActionNotAllowedException('Hanya Manager yang dapat melakukan aksi ini.');
        }
    }
}
