<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\TicketActionNotAllowedException;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aturan bisnis komentar tiket.
 *
 * Siapa yang boleh berkomentar dicek oleh TicketPolicy::comment;
 * Service memastikan aturan status tetap dipatuhi dari mana pun dipanggil (web, API, MCP).
 */
class TicketCommentService
{
    public function __construct(
        private readonly TicketNotifier $notifier,
    ) {}

    /**
     * Tambah komentar publik (terlihat oleh Employee pemilik, Technician, dan Manager).
     */
    public function addPublicComment(Ticket $ticket, User $author, string $message): TicketComment
    {
        return $this->addComment($ticket, $author, $message, false);
    }

    /**
     * Tambah catatan internal (hanya terlihat Technician dan Manager).
     */
    public function addInternalNote(Ticket $ticket, User $author, string $message): TicketComment
    {
        // Pengaman kedua: Employee tidak pernah boleh menulis catatan internal
        if ($author->hasRole(UserRole::Employee)) {
            throw new TicketActionNotAllowedException('Employee tidak dapat menulis catatan internal.');
        }

        return $this->addComment($ticket, $author, $message, true);
    }

    private function addComment(Ticket $ticket, User $author, string $message, bool $internal): TicketComment
    {
        // Status akhir (resolved/cancelled): komentar ditutup karena tidak ada reopen
        if ($ticket->status->isTerminal()) {
            throw new TicketActionNotAllowedException(
                "Tiket {$ticket->ticket_number} sudah {$ticket->status->label()}, komentar baru tidak bisa ditambahkan."
            );
        }

        $comment = $ticket->comments()->create([
            'user_id' => $author->id,
            'message' => $message,
            'is_internal' => $internal,
        ]);

        // afterCommit: langsung dijalankan jika tidak sedang di dalam transaksi
        DB::afterCommit(fn () => $this->notifier->commentAdded($ticket, $comment, $author));

        return $comment;
    }

    /**
     * Komentar publik saja, urut dari yang paling lama. Dipakai untuk tampilan Employee:
     * catatan internal tidak pernah ikut terambil dari database.
     *
     * @return Collection<int, TicketComment>
     */
    public function publicComments(Ticket $ticket): Collection
    {
        return $ticket->comments()
            ->where('is_internal', false)
            ->with('user:id,name,role')
            ->oldest('id')
            ->get();
    }

    /**
     * Komentar publik dan catatan internal, urut dari yang paling lama.
     * Hanya untuk Technician yang ditugaskan dan Manager (hak lihat dicek TicketPolicy::view
     * dan route role:technician/manager sebelum method ini dipanggil).
     *
     * @return Collection<int, TicketComment>
     */
    public function allComments(Ticket $ticket): Collection
    {
        return $ticket->comments()
            ->with('user:id,name,role')
            ->oldest('id')
            ->get();
    }
}
