<?php

namespace App\Http\Requests\Manager;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi rentang tanggal laporan Manager (query string GET ?from=Y-m-d&to=Y-m-d).
 */
class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route sudah dibatasi role:manager; dicek lagi sebagai pengaman
        return $this->user()?->hasRole(UserRole::Manager) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $toRules = ['nullable', 'date_format:Y-m-d'];

        // Bandingkan dengan "from" hanya jika diisi (tanpa from, rentang bawaan dipakai)
        if ($this->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => $toRules,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.date_format' => 'Tanggal awal tidak valid.',
            'to.date_format' => 'Tanggal akhir tidak valid.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ];
    }
}
