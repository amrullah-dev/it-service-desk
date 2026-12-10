<?php

namespace App\Http\Requests\Technician;

use App\Http\Requests\Concerns\AuthorizesTicket;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi menyelesaikan tiket (website dan API): catatan penyelesaian wajib.
 *
 * Hak akses (Technician yang ditugaskan, status in_progress) dicek TicketPolicy::resolve
 * di authorize(), sebelum validasi.
 */
class ResolveTicketRequest extends FormRequest
{
    use AuthorizesTicket;

    public const NOTE_MAX = 5000;

    public function authorize(): Response
    {
        return $this->canOnTicket('resolve');
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'resolution_note' => ['required', 'string', 'max:'.self::NOTE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'resolution_note.required' => 'Catatan penyelesaian wajib diisi.',
            'resolution_note.max' => 'Catatan penyelesaian maksimal '.self::NOTE_MAX.' karakter.',
        ];
    }
}
