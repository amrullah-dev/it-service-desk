<?php

namespace App\Http\Requests\Api\V1\Manager;

use App\Http\Requests\Manager\AssignTicketRequest as WebAssignTicketRequest;

/**
 * Validasi POST /api/v1/manager/tickets/{id}/assign (MCP tool kelola_penugasan_tiket).
 *
 * Body: {"technician_id": 5, "note": "..."}; note wajib saat mengganti Technician.
 * Aturan dan cek akses diwarisi dari form website. {ticket} di API berupa ID angka;
 * trait AuthorizesTicket mencarinya (tidak ada -> 404) sebelum validasi.
 */
class AssignTicketRequest extends WebAssignTicketRequest
{
}
