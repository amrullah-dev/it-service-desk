<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Exceptions\TicketActionNotAllowedException;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Aturan bisnis siklus tiket milik Employee: buat, ubah, batalkan.
 *
 * Siapa yang boleh melakukan aksi dicek oleh TicketPolicy;
 * Service memastikan aturan status tetap dipatuhi dari mana pun dipanggil.
 */
class TicketService
{
    // Disk privat (storage/app/private): file tidak bisa diakses langsung lewat URL publik
    public const ATTACHMENT_DISK = 'local';

    // Field yang boleh diubah Employee dan dicatat di activity log saat berubah
    private const EDITABLE_FIELDS = ['title', 'description', 'category_id', 'priority'];

    public function __construct(
        private readonly TicketNumberGenerator $numbers,
        private readonly TicketActivityLogger $activities,
        private readonly TicketNotifier $notifier,
    ) {}

    /**
     * Employee membuat tiket baru; status selalu open tanpa Technician.
     *
     * @param  array{title: string, description: string, category_id: int, priority: string}  $data
     */
    public function create(User $reporter, array $data, ?UploadedFile $attachment = null): Ticket
    {
        // File disimpan dulu; jika penyimpanan database gagal, file dihapus lagi
        $attachmentPath = $attachment ? $this->storeAttachment($attachment) : null;

        try {
            return DB::transaction(function () use ($reporter, $data, $attachmentPath) {
                $ticket = Ticket::create([
                    'ticket_number' => $this->numbers->next(),
                    'reporter_id' => $reporter->id,
                    'category_id' => $data['category_id'],
                    'technician_id' => null,
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'priority' => TicketPriority::from($data['priority']),
                    'status' => TicketStatus::Open,
                    'attachment_path' => $attachmentPath,
                ]);

                $this->activities->log($ticket, $reporter, TicketActivityLogger::CREATED, null, [
                    'ticket_number' => $ticket->ticket_number,
                    'status' => $ticket->status->value,
                    'priority' => $ticket->priority->value,
                    'category_id' => $ticket->category_id,
                    'title' => $ticket->title,
                    'has_attachment' => $attachmentPath !== null,
                ]);

                // Notifikasi lonceng hanya terkirim jika transaksi berhasil disimpan
                DB::afterCommit(fn () => $this->notifier->ticketCreated($ticket, $reporter));

                return $ticket;
            });
        } catch (Throwable $e) {
            $this->deleteAttachment($attachmentPath);

            throw $e;
        }
    }

    /**
     * Employee mengubah tiketnya selama masih open.
     *
     * @param  array{title: string, description: string, category_id: int, priority: string}  $data
     */
    public function update(
        Ticket $ticket,
        User $actor,
        array $data,
        ?UploadedFile $newAttachment = null,
        bool $removeAttachment = false,
    ): Ticket {
        $this->ensureOpen($ticket, 'diubah');

        $newPath = $newAttachment ? $this->storeAttachment($newAttachment) : null;
        $oldPath = $ticket->attachment_path;

        try {
            DB::transaction(function () use ($ticket, $actor, $data, $newPath, $removeAttachment, $oldPath) {
                $ticket->fill([
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'category_id' => (int) $data['category_id'],
                    'priority' => TicketPriority::from($data['priority']),
                ]);

                // Lampiran baru menggantikan yang lama; atau hapus jika diminta
                if ($newPath !== null) {
                    $ticket->attachment_path = $newPath;
                } elseif ($removeAttachment) {
                    $ticket->attachment_path = null;
                }

                [$old, $new] = $this->changedValues($ticket, $oldPath);

                // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat log
                if ($new === []) {
                    return;
                }

                $ticket->save();
                $this->activities->log($ticket, $actor, TicketActivityLogger::UPDATED, $old, $new);
            });
        } catch (Throwable $e) {
            $this->deleteAttachment($newPath);

            throw $e;
        }

        // File lama dihapus hanya setelah database berhasil diperbarui
        if ($oldPath !== null && $ticket->attachment_path !== $oldPath) {
            $this->deleteAttachment($oldPath);
        }

        return $ticket;
    }

    /**
     * Employee membatalkan tiket; hanya boleh saat status masih open.
     */
    public function cancel(Ticket $ticket, User $actor): Ticket
    {
        $this->ensureOpen($ticket, 'dibatalkan');

        DB::transaction(function () use ($ticket, $actor) {
            $ticket->update([
                'status' => TicketStatus::Cancelled,
                'cancelled_at' => now(),
            ]);

            $this->activities->log(
                $ticket,
                $actor,
                TicketActivityLogger::CANCELLED,
                ['status' => TicketStatus::Open->value],
                ['status' => TicketStatus::Cancelled->value],
            );
        });

        return $ticket;
    }

    /**
     * Tolak aksi jika tiket sudah tidak berstatus open.
     */
    private function ensureOpen(Ticket $ticket, string $action): void
    {
        if ($ticket->status !== TicketStatus::Open) {
            throw new TicketActionNotAllowedException(
                "Tiket {$ticket->ticket_number} tidak bisa {$action} karena statusnya {$ticket->status->label()}."
            );
        }
    }

    /**
     * Kumpulkan nilai lama dan baru dari field yang berubah, untuk activity log.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function changedValues(Ticket $ticket, ?string $oldPath): array
    {
        $old = [];
        $new = [];

        foreach (self::EDITABLE_FIELDS as $field) {
            if ($ticket->isDirty($field)) {
                $old[$field] = $this->plain($ticket->getOriginal($field));
                $new[$field] = $this->plain($ticket->{$field});
            }
        }

        // Path file tidak dicatat; cukup apakah lampiran ada atau tidak
        if ($ticket->isDirty('attachment_path')) {
            $old['has_attachment'] = $oldPath !== null;
            $new['has_attachment'] = $ticket->attachment_path !== null;
        }

        return [$old, $new];
    }

    /**
     * Ubah enum menjadi string agar bisa disimpan sebagai JSON.
     */
    private function plain(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    /**
     * Simpan lampiran dengan nama acak di disk privat.
     */
    private function storeAttachment(UploadedFile $file): string
    {
        return $file->store('ticket-attachments/'.now()->format('Y/m'), self::ATTACHMENT_DISK);
    }

    private function deleteAttachment(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::ATTACHMENT_DISK)->delete($path);
        }
    }
}
