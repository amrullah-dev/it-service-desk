<?php

namespace App\Http\Requests\Api\V1\Manager;

use App\Http\Requests\Manager\CategoryRequest as WebCategoryRequest;

/**
 * Validasi POST/PUT /api/v1/manager/categories (JSON).
 *
 * Aturan nama unik, deskripsi, dan is_active diwarisi dari form website. Dua perbedaan:
 * - {category} di API berupa ID angka, bukan model.
 * - is_active opsional: jika tidak dikirim, tidak dianggap false (di form website
 *   checkbox yang kosong berarti false). Kategori baru bawaannya aktif; saat edit
 *   status lama dipertahankan (lihat CategoryService).
 */
class CategoryRequest extends WebCategoryRequest
{
    protected function currentCategoryId(): ?int
    {
        $id = $this->route('category');

        return $id !== null ? (int) $id : null;
    }

    protected function prepareForValidation(): void
    {
        // Ubah "1"/"true" menjadi boolean hanya jika klien memang mengirim is_active
        if ($this->has('is_active') && is_string($this->input('is_active'))) {
            $this->merge(['is_active' => $this->boolean('is_active')]);
        }
    }
}
