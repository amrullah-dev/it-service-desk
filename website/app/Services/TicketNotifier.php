<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketEventNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Menentukan siapa yang menerima notifikasi lonceng untuk tiap kejadian tiket
 * (Decision Record Desain UI website, keputusan 8).
 *
 * - Pelaku tidak pernah menerima notifikasi atas aksinya sendiri.
 * - Hanya akun aktif yang belum dihapus yang menerima.
 * - Dipanggil lewat DB::afterCommit dari Service, sehingga notifikasi tidak terkirim
 *   jika transaksi tiket dibatalkan.
 */
class TicketNotifier
{
    /**
     * Tiket baru: semua Manager aktif.
     */
    public function ticketCreated(Ticket $ticket, User $reporter): void
    {
        $managers = User::query()->where('role', UserRole::Manager)->where('is_active', true)->get();

        $this->send($managers, $reporter, new TicketEventNotification(
            TicketEventNotification::CREATED,
            $ticket,
            'Tiket baru masuk',
            "{$ticket->ticket_number} dari {$reporter->name}: {$ticket->title}",
        ));
    }

    /**
     * Penugasan atau pengalihan: Technician baru, Technician lama (jika dialihkan), dan pelapor.
     */
    public function ticketAssigned(Ticket $ticket, User $manager, User $technician, ?User $previous): void
    {
        $this->send([$technician], $manager, new TicketEventNotification(
            TicketEventNotification::ASSIGNED,
            $ticket,
            'Tiket ditugaskan ke Anda',
            "{$ticket->ticket_number}: {$ticket->title}",
        ));

        if ($previous) {
            $this->send([$previous], $manager, new TicketEventNotification(
                TicketEventNotification::UNASSIGNED,
                $ticket,
                'Tiket dialihkan dari Anda',
                "{$ticket->ticket_number} kini ditangani {$technician->name}.",
            ));
        }

        $this->send([$ticket->reporter], $manager, new TicketEventNotification(
            TicketEventNotification::STATUS_CHANGED,
            $ticket,
            $previous ? 'Technician tiket Anda diganti' : 'Tiket Anda sudah ditugaskan',
            "{$ticket->ticket_number} ditangani {$technician->name}.",
        ));
    }

    /**
     * Technician mulai menangani: pelapor.
     */
    public function handlingStarted(Ticket $ticket, User $technician): void
    {
        $this->send([$ticket->reporter], $technician, new TicketEventNotification(
            TicketEventNotification::STATUS_CHANGED,
            $ticket,
            'Tiket Anda sedang ditangani',
            "{$technician->name} mulai menangani {$ticket->ticket_number}.",
        ));
    }

    /**
     * Tiket diselesaikan: pelapor.
     */
    public function ticketResolved(Ticket $ticket, User $technician): void
    {
        $this->send([$ticket->reporter], $technician, new TicketEventNotification(
            TicketEventNotification::STATUS_CHANGED,
            $ticket,
            'Tiket Anda sudah selesai',
            "{$ticket->ticket_number} diselesaikan oleh {$technician->name}.",
        ));
    }

    /**
     * Komentar baru.
     * Publik: pelapor dan Technician yang ditugaskan.
     * Catatan internal: Technician yang ditugaskan dan Manager yang terakhir menugaskan, tidak pernah Employee.
     */
    public function commentAdded(Ticket $ticket, TicketComment $comment, User $author): void
    {
        $recipients = collect([$ticket->technician]);

        if ($comment->is_internal) {
            $assignedBy = TicketAssignment::query()
                ->where('ticket_id', $ticket->id)
                ->latest('assigned_at')
                ->latest('id')
                ->first()
                ?->assignedBy;
            $recipients->push($assignedBy);
        } else {
            $recipients->push($ticket->reporter);
        }

        $this->send($recipients, $author, new TicketEventNotification(
            TicketEventNotification::COMMENTED,
            $ticket,
            $comment->is_internal ? 'Catatan internal baru' : 'Komentar baru',
            "{$author->name} menulis di {$ticket->ticket_number}.",
        ));
    }

    /**
     * @param  iterable<int, User|null>  $users
     */
    private function send(iterable $users, User $actor, TicketEventNotification $notification): void
    {
        /** @var Collection<int, User> $recipients */
        $recipients = collect($users)
            ->filter(fn (?User $user) => $user !== null
                && $user->id !== $actor->id
                && $user->is_active
                && ! $user->trashed())
            ->unique('id')
            ->values();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }
}
