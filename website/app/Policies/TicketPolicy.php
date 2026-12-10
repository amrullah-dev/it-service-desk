<?php

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Siapa boleh melakukan apa terhadap sebuah tiket.
 *
 * Laravel menemukan policy ini otomatis (App\Models\Ticket -> App\Policies\TicketPolicy).
 * Dipanggil dari controller dengan Gate::authorize('view', $ticket), dari FormRequest
 * (trait AuthorizesTicket), dan dari Blade lewat @can.
 *
 * Setiap method mengembalikan Response: allow(), atau deny('alasan') berbahasa Indonesia.
 * Alasan itu yang tampil di halaman 403 website, di JSON API, dan di hasil MCP tool.
 * $user->can(...) dan @can tetap menghasilkan true/false seperti sebelumnya.
 */
class TicketPolicy
{
    /**
     * Melihat detail tiket dan lampirannya:
     * Employee pemilik, Technician yang ditugaskan, atau Manager.
     */
    public function view(User $user, Ticket $ticket): Response
    {
        return match ($user->role) {
            UserRole::Employee => $this->owns($user, $ticket),
            UserRole::Technician => $this->handles($user, $ticket),
            UserRole::Manager => Response::allow(),
        };
    }

    /**
     * Membuat tiket: hanya Employee (Manager tidak membuat tiket).
     */
    public function create(User $user): Response
    {
        return $user->hasRole(UserRole::Employee)
            ? Response::allow()
            : Response::deny('Hanya Employee yang dapat membuat tiket.');
    }

    /**
     * Mengubah tiket: Employee pemilik, selama status masih open.
     */
    public function update(User $user, Ticket $ticket): Response
    {
        return $this->ownerOfOpenTicket($user, $ticket, 'diubah');
    }

    /**
     * Membatalkan tiket: Employee pemilik, selama status masih open.
     */
    public function cancel(User $user, Ticket $ticket): Response
    {
        return $this->ownerOfOpenTicket($user, $ticket, 'dibatalkan');
    }

    /**
     * Menulis komentar publik, selama tiket belum berstatus akhir:
     * - Employee pemilik (open, assigned, in_progress)
     * - Technician yang sedang ditugaskan (assigned, in_progress)
     * Komentar Manager belum termasuk.
     */
    public function comment(User $user, Ticket $ticket): Response
    {
        if ($ticket->status->isTerminal()) {
            return Response::deny("Komentar ditutup karena tiket sudah {$ticket->status->label()}.");
        }

        return match ($user->role) {
            UserRole::Employee => $this->owns($user, $ticket),
            UserRole::Technician => $this->handles($user, $ticket),
            UserRole::Manager => Response::deny('Manager tidak menulis komentar pada tiket.'),
        };
    }

    /**
     * Menulis catatan internal (tidak terlihat Employee):
     * Technician yang sedang ditugaskan, saat status assigned atau in_progress.
     */
    public function writeInternalNote(User $user, Ticket $ticket): Response
    {
        if (! $user->hasRole(UserRole::Technician)) {
            return Response::deny('Catatan internal hanya bisa ditulis oleh Technician yang ditugaskan.');
        }

        $handles = $this->handles($user, $ticket);
        if ($handles->denied()) {
            return $handles;
        }

        return $ticket->status->isTerminal()
            ? Response::deny("Tiket sudah {$ticket->status->label()}; catatan internal tidak bisa ditambahkan.")
            : Response::allow();
    }

    /**
     * Memulai penanganan: Technician yang ditugaskan, saat status assigned.
     */
    public function startHandling(User $user, Ticket $ticket): Response
    {
        return $this->technicianAtStatus($user, $ticket, TicketStatus::Assigned,
            'Penanganan hanya bisa dimulai saat status tiket Assigned');
    }

    /**
     * Menyelesaikan tiket: Technician yang ditugaskan, saat status in_progress.
     */
    public function resolve(User $user, Ticket $ticket): Response
    {
        return $this->technicianAtStatus($user, $ticket, TicketStatus::InProgress,
            'Tiket hanya bisa diselesaikan saat statusnya In Progress');
    }

    /**
     * Menugaskan atau mengganti Technician: Manager, selama tiket belum berstatus akhir.
     */
    public function assign(User $user, Ticket $ticket): Response
    {
        return $this->managerOnActiveTicket($user, $ticket, "Tiket yang sudah {$ticket->status->label()} tidak bisa ditugaskan ulang.");
    }

    /**
     * Mengubah prioritas: Manager, selama tiket belum berstatus akhir.
     */
    public function changePriority(User $user, Ticket $ticket): Response
    {
        return $this->managerOnActiveTicket($user, $ticket, "Prioritas tiket yang sudah {$ticket->status->label()} tidak bisa diubah.");
    }

    // ------------------------------------------------------------------

    private function owns(User $user, Ticket $ticket): Response
    {
        return $ticket->reporter_id === $user->id
            ? Response::allow()
            : Response::deny('Tiket ini bukan milik Anda.');
    }

    private function handles(User $user, Ticket $ticket): Response
    {
        return $ticket->technician_id !== null && $ticket->technician_id === $user->id
            ? Response::allow()
            : Response::deny('Tiket ini tidak ditugaskan kepada Anda.');
    }

    /**
     * @param  string  $action  kata kerja pasif untuk pesan, misalnya "diubah" atau "dibatalkan"
     */
    private function ownerOfOpenTicket(User $user, Ticket $ticket, string $action): Response
    {
        if (! $user->hasRole(UserRole::Employee)) {
            return Response::deny("Hanya Employee pemilik tiket yang dapat {$this->activeVerb($action)} tiket.");
        }

        $owns = $this->owns($user, $ticket);
        if ($owns->denied()) {
            return $owns;
        }

        return $ticket->status === TicketStatus::Open
            ? Response::allow()
            : Response::deny("Tiket hanya bisa {$action} selama statusnya masih Open (saat ini: {$ticket->status->label()}).");
    }

    private function technicianAtStatus(User $user, Ticket $ticket, TicketStatus $required, string $rule): Response
    {
        if (! $user->hasRole(UserRole::Technician)) {
            return Response::deny('Aksi ini hanya untuk Technician yang ditugaskan.');
        }

        $handles = $this->handles($user, $ticket);
        if ($handles->denied()) {
            return $handles;
        }

        return $ticket->status === $required
            ? Response::allow()
            : Response::deny("{$rule} (saat ini: {$ticket->status->label()}).");
    }

    private function managerOnActiveTicket(User $user, Ticket $ticket, string $terminalMessage): Response
    {
        if (! $user->hasRole(UserRole::Manager)) {
            return Response::deny('Aksi ini hanya untuk Manager.');
        }

        return $ticket->status->isTerminal() ? Response::deny($terminalMessage) : Response::allow();
    }

    /** "diubah" -> "mengubah", "dibatalkan" -> "membatalkan" untuk pesan peran. */
    private function activeVerb(string $passive): string
    {
        return match ($passive) {
            'diubah' => 'mengubah',
            'dibatalkan' => 'membatalkan',
            default => $passive,
        };
    }
}
