<?php

namespace App\Exceptions;

use DomainException;

/**
 * Dilempar Service saat aksi tidak sesuai aturan workflow tiket,
 * misalnya mengubah tiket yang sudah tidak berstatus open.
 *
 * Policy biasanya sudah menolak lebih dulu (403); exception ini adalah
 * pengaman kedua jika Service dipanggil dari tempat lain (API, MCP).
 */
class TicketActionNotAllowedException extends DomainException
{
}
