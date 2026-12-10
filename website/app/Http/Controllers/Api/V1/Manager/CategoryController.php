<?php

namespace App\Http\Controllers\Api\V1\Manager;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Manager\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * REST API kelola kategori oleh Manager (/api/v1/manager/categories).
 *
 * Aturan bisnis ada di CategoryService, sama dengan halaman website:
 * kategori yang sudah dipakai tiket tidak dihapus, hanya dinonaktifkan.
 */
class CategoryController extends ApiController
{
    public function __construct(
        private readonly CategoryService $categories,
    ) {}

    /**
     * GET /manager/categories — semua kategori (aktif dan nonaktif) + jumlah tiket.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $categories = Category::query()
            ->withCount('tickets')
            ->orderBy('name')
            ->paginate((int) ($validated['per_page'] ?? self::DEFAULT_PER_PAGE));

        return $this->respondPaginated($categories, CategoryResource::class, 'Daftar kategori.');
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request->validated());

        return $this->respond(
            new CategoryResource($category),
            "Kategori \"{$category->name}\" berhasil ditambahkan.",
            Response::HTTP_CREATED,
        );
    }

    public function update(CategoryRequest $request, int $category): JsonResponse
    {
        $category = Category::query()->findOrFail($category);

        $this->categories->update($category, $request->validated());

        return $this->respond(new CategoryResource($category), "Kategori \"{$category->name}\" berhasil diperbarui.");
    }

    /**
     * DELETE /manager/categories/{id} — hapus jika belum dipakai tiket; selain itu nonaktifkan.
     * data.deleted memberi tahu klien hasil mana yang terjadi.
     */
    public function destroy(int $category): JsonResponse
    {
        $category = Category::query()->findOrFail($category);
        $name = $category->name;

        $deleted = $this->categories->deleteOrDeactivate($category);

        return $this->respond(
            [
                'deleted' => $deleted,
                // Kategori yang dinonaktifkan masih ada; kategori yang dihapus tidak dikirim lagi
                'category' => $deleted ? null : new CategoryResource($category),
            ],
            $deleted
                ? "Kategori \"{$name}\" berhasil dihapus."
                : "Kategori \"{$name}\" sudah dipakai tiket, jadi dinonaktifkan (tidak dihapus).",
        );
    }
}
