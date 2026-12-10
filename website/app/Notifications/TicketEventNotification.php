<?php

namespace App\Notifications;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi lonceng untuk kejadian tiket, disimpan di tabel notifications (channel database).
 *
 * Hanya berisi ringkasan dan tautan ke halaman tiket sesuai role penerima;
 * isi komentar/catatan tidak disalin agar tidak bocor di luar halaman yang dicek TicketPolicy.
 */
class TicketEventNotification extends Notification
{
    public const CREATED = 'ticket_created';
    public const ASSIGNED = 'ticket_assigned';
    public const UNASSIGNED = 'ticket_unassigned';
    public const STATUS_CHANGED = 'ticket_status_changed';
    public const COMMENTED = 'ticket_commented';

    public function __construct(
        public readonly string $event,
        public readonly Ticket $ticket,
        public readonly string $title,
        public readonly string $message,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Data yang disimpan di kolom notifications.data.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'ticket_id' => $this->ticket->id,
            'ticket_number' => $this->ticket->ticket_number,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $notifiable instanceof User ? $this->ticketPathFor($notifiable) : null,
        ];
    }

    /**
     * Path relatif (tanpa domain) ke detail tiket sesuai area role penerima.
     */
    private function ticketPathFor(User $user): string
    {
        $route = match ($user->role) {
            UserRole::Employee => 'employee.tickets.show',
            UserRole::Technician => 'technician.tickets.show',
            UserRole::Manager => 'manager.tickets.show',
        };

        return route($route, $this->ticket, absolute: false);
    }
}
