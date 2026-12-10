<?php

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;

/**
 * Siapa boleh melakukan apa terhadap sebuah tiket.
 *
 * Laravel menemukan policy ini otomatis (App\Models\Ticket -> App\Policies\TicketPolicy).
 * Dipanggil dari controller dengan Gate::authorize('view', $ticket), dst.
 */
class TicketPolicy
{
    /**
     * Melihat detail tiket dan lampirannya:
     * Employee pemilik, Technician yang ditugaskan, atau Manager.
     */
    public function view(User $user, Ticket $ticket): bool
    {
        return match ($user->role) {
            UserRole::Employee => $ticket->reporter_id === $user->id,
            UserRole::Technician => $ticket->technician_id === $user->id,
            UserRole::Manager => true,
        };
    }

    /**
     * Membuat tiket: hanya Employee (Manager tidak membuat tiket).
     */
    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Employee);
    }

    /**
     * Mengubah tiket: Employee pemilik, selama status masih open.
     */
    public function update(User $user, Ticket $ticket): bool
    {
        return $this->isOwnerOfOpenTicket($user, $ticket);
    }

    /**
     * Membatalkan tiket: Employee pemilik, selama status masih open.
     */
    public function cancel(User $user, Ticket $ticket): bool
    {
        return $this->isOwnerOfOpenTicket($user, $ticket);
    }

    /**
     * Menulis komentar publik, selama tiket belum berstatus akhir:
     * - Employee pemilik (open, assigned, in_progress)
     * - Technician yang sedang ditugaskan (assigned, in_progress)
     * Komentar Manager belum termasuk.
     */
    public function comment(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->isTerminal()) {
            return false;
        }

        return match ($user->role) {
            UserRole::Employee => $ticket->reporter_id === $user->id,
            UserRole::Technician => $this->isAssignedTechnician($user, $ticket),
            UserRole::Manager => false,
        };
    }

    /**
     * Menulis catatan internal (tidak terlihat Employee):
     * Technician yang sedang ditugaskan, saat status assigned atau in_progress.
     */
    public function writeInternalNote(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(UserRole::Technician)
            && $this->isAssignedTechnician($user, $ticket)
            && ! $ticket->status->isTerminal();
    }

    /**
     * Memulai penanganan: Technician yang ditugaskan, saat status assigned.
     */
    public function startHandling(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(UserRole::Technician)
            && $this->isAssignedTechnician($user, $ticket)
            && $ticket->status === TicketStatus::Assigned;
    }

    /**
     * Menyelesaikan tiket: Technician yang ditugaskan, saat status in_progress.
     */
    public function resolve(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(UserRole::Technician)
            && $this->isAssignedTechnician($user, $ticket)
            && $ticket->status === TicketStatus::InProgress;
    }

    /**
     * Menugaskan atau mengganti Technician: Manager, selama tiket belum berstatus akhir.
     */
    public function assign(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(UserRole::Manager) && ! $ticket->status->isTerminal();
    }

    /**
     * Mengubah prioritas: Manager, selama tiket belum berstatus akhir.
     */
    public function changePriority(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(UserRole::Manager) && ! $ticket->status->isTerminal();
    }

    private function isAssignedTechnician(User $user, Ticket $ticket): bool
    {
        return $ticket->technician_id !== null && $ticket->technician_id === $user->id;
    }

    private function isOwnerOfOpenTicket(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(UserRole::Employee)
            && $ticket->reporter_id === $user->id
            && $ticket->status === TicketStatus::Open;
    }
}
