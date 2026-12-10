<?php

namespace App\Http\Requests\Technician;

use App\Http\Requests\Concerns\AuthorizesTicket;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi komentar publik atau catatan internal dari Technician (website dan API).
 *
 * Hak akses (Technician yang ditugaskan, status belum akhir) dicek TicketPolicy di authorize(),
 * sebelum validasi. prepareForValidation() berjalan lebih dulu, jadi is_internal sudah boolean.
 */
class TicketCommentRequest extends FormRequest
{
    use AuthorizesTicket;

    public const MESSAGE_MAX = 2000;

    public function authorize(): Response
    {
        return $this->canOnTicket($this->boolean('is_internal') ? 'writeInternalNote' : 'comment');
    }

    protected function prepareForValidation(): void
    {
        // Checkbox yang tidak dicentang tidak terkirim: anggap komentar publik
        $this->merge(['is_internal' => $this->boolean('is_internal')]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:'.self::MESSAGE_MAX],
            'is_internal' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => 'Komentar wajib diisi.',
            'message.max' => 'Komentar maksimal '.self::MESSAGE_MAX.' karakter.',
        ];
    }
}
