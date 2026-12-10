<?php

namespace App\Http\Requests\Employee;

use App\Http\Requests\Concerns\AuthorizesTicket;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi komentar publik dari Employee (website dan API).
 *
 * Hak akses (pemilik tiket, status belum akhir) dicek TicketPolicy::comment di authorize(),
 * sebelum validasi, supaya orang luar tidak pernah menerima pesan validasi.
 */
class TicketCommentRequest extends FormRequest
{
    use AuthorizesTicket;

    public const MESSAGE_MAX = 2000;

    public function authorize(): Response
    {
        return $this->canOnTicket('comment');
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:'.self::MESSAGE_MAX],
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
