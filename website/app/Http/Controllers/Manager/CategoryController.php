<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Http\Requests\Manager\CategoryRequest;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Halaman pengelolaan kategori untuk Manager.
 *
 * Controller hanya mengatur alur request/respons; aturan bisnis ada di CategoryService.
 */
class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categories,
    ) {}

    /**
     * Daftar kategori beserta jumlah tiket yang memakainya.
     */
    public function index(): View
    {
        $categories = Category::query()
            ->withCount('tickets')
            ->orderBy('name')
            ->paginate(15);

        return view('manager.categories.index', compact('categories'));
    }

    public function create(): View
    {
        return view('manager.categories.create', [
            'category' => new Category(['is_active' => true]),
        ]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $category = $this->categories->create($request->validated());

        return redirect()
            ->route('manager.categories.index')
            ->with('success', "Kategori \"{$category->name}\" berhasil ditambahkan.");
    }

    public function edit(Category $category): View
    {
        return view('manager.categories.edit', compact('category'));
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $this->categories->update($category, $request->validated());

        return redirect()
            ->route('manager.categories.index')
            ->with('success', "Kategori \"{$category->name}\" berhasil diperbarui.");
    }

    /**
     * Hapus jika belum dipakai tiket; selain itu hanya dinonaktifkan.
     */
    public function destroy(Category $category): RedirectResponse
    {
        $name = $category->name;
        $deleted = $this->categories->deleteOrDeactivate($category);

        $message = $deleted
            ? "Kategori \"{$name}\" berhasil dihapus."
            : "Kategori \"{$name}\" sudah dipakai tiket, jadi dinonaktifkan (tidak dihapus).";

        return redirect()
            ->route('manager.categories.index')
            ->with('success', $message);
    }
}
