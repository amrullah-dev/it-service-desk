<?php

namespace App\Http\Requests\Manager;

use App\Enums\UserRole;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi form tambah dan edit kategori (khusus Manager).
 */
class CategoryRequest extends FormRequest
{
    /**
     * Lapisan kedua setelah middleware role: hanya Manager yang boleh.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::Manager) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Saat edit, kategori yang sedang diubah dikecualikan dari cek nama unik
        $ignoreId = $this->currentCategoryId();

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * ID kategori yang sedang diedit (null saat tambah).
     * Di website, parameter route {category} sudah berupa model hasil route model binding.
     */
    protected function currentCategoryId(): ?int
    {
        $category = $this->route('category');

        return $category instanceof Category ? $category->id : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama kategori',
            'description' => 'deskripsi',
            'is_active' => 'status aktif',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah dipakai.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'description.max' => 'Deskripsi maksimal 1000 karakter.',
        ];
    }

    /**
     * Checkbox yang tidak dicentang tidak dikirim browser; ubah menjadi false.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
