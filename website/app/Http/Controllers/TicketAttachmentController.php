<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduh lampiran tiket dari storage privat.
 *
 * Dipakai semua role; aksesnya mengikuti TicketPolicy::view
 * (pemilik, Technician yang ditugaskan, atau Manager).
 */
class TicketAttachmentController extends Controller
{
    public function __invoke(Ticket $ticket): StreamedResponse
    {
        Gate::authorize('view', $ticket);

        $disk = Storage::disk(TicketService::ATTACHMENT_DISK);

        abort_if(
            $ticket->attachment_path === null || ! $disk->exists($ticket->attachment_path),
            404,
            'Lampiran tidak ditemukan.'
        );

        // Nama file saat diunduh: nomor tiket + ekstensi asli, mis. TKT-20261208-0001.pdf
        $extension = pathinfo($ticket->attachment_path, PATHINFO_EXTENSION);

        return $disk->download($ticket->attachment_path, "{$ticket->ticket_number}.{$extension}");
    }
}
