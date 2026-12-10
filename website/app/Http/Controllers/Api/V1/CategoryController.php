<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/categories/active — kategori aktif untuk semua role.
 *
 * Dipakai klien (misalnya MCP tool buat_tiket) untuk memilih category_id yang valid.
 * Kelola kategori (CRUD) khusus Manager menyusul di /manager/categories.
 */
class CategoryController extends ApiController
{
    public function active(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return $this->respond(CategoryResource::collection($categories), 'Daftar kategori aktif.');
    }
}
