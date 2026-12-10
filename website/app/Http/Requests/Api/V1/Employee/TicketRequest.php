<?php

namespace App\Http\Requests\Api\V1\Employee;

use App\Http\Requests\Employee\TicketRequest as WebTicketRequest;

/**
 * Validasi buat dan ubah tiket lewat API (JSON).
 *
 * Aturan judul, deskripsi, kategori, dan prioritas sama persis dengan form website
 * (diwarisi dari Employee\TicketRequest). Bedanya hanya lampiran: sesuai keputusan
 * Task 09, API tidak menerima upload file, jadi aturan attachment dibuang.
 */
class TicketRequest extends WebTicketRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['attachment'], $rules['remove_attachment']);

        return $rules;
    }
}
