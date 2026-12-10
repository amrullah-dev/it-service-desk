<?php

namespace App\Http\Requests\Manager;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\ManagerTicketSearch;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi filter halaman monitoring tiket Manager (query string GET).
 */
class TicketFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route sudah dibatasi middleware role:manager; dicek lagi di sini sebagai pengaman
        return $this->user()?->hasRole(UserRole::Manager) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'technician' => [
                'nullable',
                'string',
                // "none" = belum ditugaskan; selain itu harus id user ber-role Technician
                function (string $attribute, mixed $value, Closure $fail) {
                    if ($value === ManagerTicketSearch::UNASSIGNED) {
                        return;
                    }
                    $valid = ctype_digit((string) $value) && User::query()
                        ->whereKey((int) $value)
                        ->where('role', UserRole::Technician)
                        ->exists();
                    if (! $valid) {
                        $fail('Technician tidak valid.');
                    }
                },
            ],
        ];
    }
}
