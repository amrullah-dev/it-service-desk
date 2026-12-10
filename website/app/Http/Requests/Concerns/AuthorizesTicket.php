<?php

namespace App\Http\Requests\Concerns;

use App\Models\Ticket;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Cek hak akses tiket di authorize() FormRequest, yaitu SEBELUM isian divalidasi.
 *
 * Urutan Laravel untuk FormRequest: prepareForValidation() -> authorize() -> rules().
 * Dengan trait ini orang luar tidak pernah menerima pesan validasi; ia langsung ditolak:
 * - Website: {ticket} sudah berupa model (route model binding); Policy yang gagal -> 403.
 * - API: {ticket} berupa ID angka; tiket di luar akses -> 404 lewat Ticket::visibleTo,
 *   lalu Policy yang gagal (misalnya status tidak sesuai) -> 403.
 *
 * Controller tetap memanggil Gate::authorize sebagai lapis kedua.
 */
trait AuthorizesTicket
{
    /** Tiket hasil pencarian API, disimpan agar tidak di-query ulang dalam satu request. */
    private ?Ticket $authorizedTicket = null;

    /**
     * Tiket dari parameter route {ticket}, atau null jika route tidak punya parameter itu
     * (misalnya POST /employee/tickets untuk membuat tiket baru).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException tiket di luar akses (API)
     */
    protected function ticket(): ?Ticket
    {
        $param = $this->route('ticket');

        if ($param === null || $param instanceof Ticket) {
            return $param;
        }

        // API: cari hanya di antara tiket yang boleh dilihat user ini (role dari database)
        return $this->authorizedTicket ??= Ticket::query()
            ->visibleTo($this->user())
            ->findOrFail((int) $param);
    }

    /**
     * Jalankan TicketPolicy untuk aksi ini terhadap tiket di route.
     *
     * Mengembalikan Response (bukan bool) supaya alasan penolakan dari Policy ikut terkirim:
     * FormRequest memanggil $response->authorize(), yang melempar 403 dengan pesan tersebut.
     */
    protected function canOnTicket(string $ability): Response
    {
        $ticket = $this->ticket();

        if ($ticket === null || $this->user() === null) {
            return Response::deny();
        }

        return Gate::forUser($this->user())->inspect($ability, $ticket);
    }
}
