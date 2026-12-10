<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TicketStatus;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query string daftar tiket API untuk Employee dan Technician:
 * ?status=open&per_page=15&page=2
 *
 * Pembatasan "tiket milik sendiri / tiket yang ditugaskan" dilakukan di controller,
 * bukan dari parameter yang dikirim klien.
 */
class TicketListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.ApiController::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.enum' => 'Status tidak valid. Pilihan: '.implode(', ', TicketStatus::values()).'.',
            'per_page.max' => 'per_page maksimal '.ApiController::MAX_PER_PAGE.'.',
        ];
    }

    /**
     * Status yang diminta (null = semua status).
     */
    public function status(): ?TicketStatus
    {
        $status = $this->validated('status');

        return $status !== null ? TicketStatus::from($status) : null;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? ApiController::DEFAULT_PER_PAGE);
    }
}
