<?php

namespace App\Http\Requests\Api\V1\Technician;

use App\Http\Requests\Concerns\AuthorizesTicket;
use App\Http\Requests\Technician\TicketCommentRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi PATCH /api/v1/technician/tickets/{id}/handling (MCP tool update_penanganan_tiket).
 *
 * Sesuai keputusan Task 09, satu endpoint melayani dua aksi:
 * - {"action": "start"}                 : mulai penanganan (assigned -> in_progress)
 * - {"action": "note", "note": "..."}   : tambah catatan internal progres
 *
 * Hak akses dan status dicek TicketPolicy di authorize(), sebelum validasi.
 */
class HandlingRequest extends FormRequest
{
    use AuthorizesTicket;

    public const ACTION_START = 'start';
    public const ACTION_NOTE = 'note';

    public function authorize(): Response
    {
        // action belum tervalidasi di tahap ini: nilai yang tidak dikenal cukup dicek hak lihat,
        // agar Technician yang ditugaskan tetap menerima pesan validasi yang jelas
        return $this->canOnTicket(match ($this->input('action')) {
            self::ACTION_START => 'startHandling',
            self::ACTION_NOTE => 'writeInternalNote',
            default => 'view',
        });
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in([self::ACTION_START, self::ACTION_NOTE])],
            // Batas panjang catatan sama dengan komentar di website
            'note' => [
                'nullable',
                'required_if:action,'.self::ACTION_NOTE,
                'string',
                'max:'.TicketCommentRequest::MESSAGE_MAX,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.required' => 'action wajib diisi: start atau note.',
            'action.in' => 'action tidak valid. Pilihan: start, note.',
            'note.required_if' => 'note wajib diisi saat action = note.',
            'note.max' => 'note maksimal '.TicketCommentRequest::MESSAGE_MAX.' karakter.',
        ];
    }

    public function isStart(): bool
    {
        return $this->validated('action') === self::ACTION_START;
    }
}
