<?php

namespace App\Http\Requests\Manager;

use App\Enums\UserRole;
use App\Http\Requests\Concerns\AuthorizesTicket;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi form Tugaskan/Ganti Technician.
 *
 * - technician_id: harus akun Technician yang aktif.
 * - note: opsional saat menugaskan pertama kali, wajib saat mengganti Technician.
 * Hak akses (Manager, tiket belum berstatus akhir) dicek TicketPolicy::assign di authorize(),
 * sebelum validasi. Dipakai website dan API (Api\V1\Manager\AssignTicketRequest).
 */
class AssignTicketRequest extends FormRequest
{
    use AuthorizesTicket;

    public const NOTE_MAX = 255;

    public function authorize(): Response
    {
        return $this->canOnTicket('assign');
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isReassign = $this->isReassign();

        return [
            'technician_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn (Builder $query) => $query->where('role', UserRole::Technician->value)->where('is_active', true)
                ),
            ],
            'note' => [$isReassign ? 'required' : 'nullable', 'string', 'max:'.self::NOTE_MAX],
        ];
    }

    /**
     * Apakah tiket sudah punya Technician (berarti mengganti, catatan wajib)?
     * ticket() melayani website (model) maupun API (ID angka).
     */
    protected function isReassign(): bool
    {
        return $this->ticket()?->technician_id !== null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'technician_id.required' => 'Technician wajib dipilih.',
            'technician_id.exists' => 'Technician tidak valid atau sudah nonaktif.',
            'note.required' => 'Catatan wajib diisi saat mengganti Technician.',
            'note.max' => 'Catatan maksimal '.self::NOTE_MAX.' karakter.',
        ];
    }
}
