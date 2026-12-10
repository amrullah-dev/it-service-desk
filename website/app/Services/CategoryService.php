<?php

namespace App\Services;

use App\Models\Category;

/**
 * Aturan bisnis pengelolaan kategori.
 *
 * Dipakai bersama oleh controller website dan (nanti) controller API,
 * sehingga aturannya hanya ditulis di satu tempat.
 */
class CategoryService
{
    /**
     * Buat kategori baru.
     *
     * @param  array{name: string, description?: string|null, is_active?: bool}  $data
     */
    public function create(array $data): Category
    {
        return Category::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /**
     * Ubah nama, deskripsi, atau status aktif kategori.
     *
     * @param  array{name: string, description?: string|null, is_active?: bool}  $data
     */
    public function update(Category $category, array $data): Category
    {
        $category->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? $category->is_active,
        ]);

        return $category;
    }

    /**
     * Hapus kategori jika belum pernah dipakai tiket; jika sudah dipakai, nonaktifkan.
     *
     * Aturan proyek: data yang masih direferensikan riwayat tidak boleh dihapus permanen.
     *
     * @return bool true jika dihapus, false jika hanya dinonaktifkan
     */
    public function deleteOrDeactivate(Category $category): bool
    {
        if ($category->tickets()->exists()) {
            $category->update(['is_active' => false]);

            return false;
        }

        $category->delete();

        return true;
    }
}
