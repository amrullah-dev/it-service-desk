<?php

namespace App\Http\Requests\Employee;

use App\Enums\TicketPriority;
use App\Http\Requests\Concerns\AuthorizesTicket;
use App\Models\Ticket;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validasi form buat dan edit tiket oleh Employee.
 *
 * Hak akses dicek di authorize() sebelum validasi (TicketPolicy::create / ::update):
 * orang luar atau tiket yang bukan open langsung ditolak tanpa pesan validasi.
 */
class TicketRequest extends FormRequest
{
    use AuthorizesTicket;

    // Batas lampiran sesuai keputusan: jpg/jpeg/png/pdf, maks 2 MB
    public const ATTACHMENT_MIMES = 'jpg,jpeg,png,pdf';
    public const ATTACHMENT_MAX_KB = 2048;

    public function authorize(): Response
    {
        // Tanpa {ticket} berarti membuat tiket baru; dengan {ticket} berarti mengubah
        return $this->route('ticket') === null
            ? Gate::inspect('create', Ticket::class)
            : $this->canOnTicket('update');
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Saat edit, kategori lama tetap boleh dipakai walaupun sudah dinonaktifkan Manager
        $currentCategoryId = $this->currentCategoryId();

        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'category_id' => [
                'required',
                'integer',
                // Dibungkus where(fn) agar SQL-nya: id = ? AND (is_active = 1 OR id = kategori_lama)
                Rule::exists('categories', 'id')->where(
                    fn (Builder $query) => $query->where(
                        fn (Builder $q) => $q->where('is_active', true)
                            ->when($currentCategoryId, fn (Builder $q2) => $q2->orWhere('id', $currentCategoryId))
                    )
                ),
            ],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'attachment' => [
                'nullable',
                'file',
                'mimes:'.self::ATTACHMENT_MIMES,
                'max:'.self::ATTACHMENT_MAX_KB,
            ],
            // Hanya dipakai di form edit: centang untuk menghapus lampiran lama
            'remove_attachment' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Kategori tiket yang sedang diedit (null saat membuat tiket baru).
     * ticket() melayani website (model) maupun API (ID angka) dan sudah lolos authorize().
     */
    protected function currentCategoryId(): ?int
    {
        return $this->ticket()?->category_id;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul wajib diisi.',
            'title.max' => 'Judul maksimal 150 karakter.',
            'description.required' => 'Deskripsi masalah wajib diisi.',
            'description.max' => 'Deskripsi maksimal 5000 karakter.',
            'category_id.required' => 'Kategori wajib dipilih.',
            'category_id.exists' => 'Kategori tidak valid atau sudah tidak aktif.',
            'priority.required' => 'Prioritas wajib dipilih.',
            'priority.enum' => 'Prioritas tidak valid.',
            'attachment.mimes' => 'Lampiran harus berupa file JPG, PNG, atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 2 MB.',
            'attachment.file' => 'Lampiran gagal diunggah.',
        ];
    }
}
