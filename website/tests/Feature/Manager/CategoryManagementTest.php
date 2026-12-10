<?php

namespace Tests\Feature\Manager;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian halaman pengelolaan kategori oleh Manager.
 */
class CategoryManagementTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
    }

    public function test_manager_can_see_category_list(): void
    {
        $category = Category::factory()->create(['name' => 'Kategori Uji Daftar']);

        $this->actingAs($this->manager)
            ->get(route('manager.categories.index'))
            ->assertOk()
            ->assertSee('Kategori Uji Daftar');
    }

    public function test_employee_and_technician_cannot_access_categories(): void
    {
        $category = Category::factory()->create();

        foreach ([User::factory()->create(), User::factory()->technician()->create()] as $user) {
            $this->actingAs($user)->get(route('manager.categories.index'))->assertForbidden();
            $this->actingAs($user)->post(route('manager.categories.store'), ['name' => 'X'])->assertForbidden();
            $this->actingAs($user)->delete(route('manager.categories.destroy', $category))->assertForbidden();
        }

        $this->assertModelExists($category);
    }

    public function test_manager_can_create_category(): void
    {
        $this->actingAs($this->manager)
            ->post(route('manager.categories.store'), [
                'name' => 'Printer Uji',
                'description' => 'Masalah printer',
                'is_active' => '1',
            ])
            ->assertRedirect(route('manager.categories.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('categories', ['name' => 'Printer Uji', 'is_active' => true]);
    }

    public function test_category_name_must_be_unique(): void
    {
        Category::factory()->create(['name' => 'Nama Kembar Uji']);

        $this->actingAs($this->manager)
            ->post(route('manager.categories.store'), ['name' => 'Nama Kembar Uji'])
            ->assertSessionHasErrors(['name' => 'Nama kategori sudah dipakai.']);
    }

    public function test_manager_can_update_and_deactivate_category(): void
    {
        $category = Category::factory()->create(['name' => 'Nama Lama Uji']);

        // Checkbox is_active tidak dikirim = dinonaktifkan
        $this->actingAs($this->manager)
            ->put(route('manager.categories.update', $category), ['name' => 'Nama Baru Uji'])
            ->assertRedirect(route('manager.categories.index'));

        $category->refresh();
        $this->assertSame('Nama Baru Uji', $category->name);
        $this->assertFalse($category->is_active);
    }

    public function test_updating_category_keeps_its_own_name_valid(): void
    {
        $category = Category::factory()->create(['name' => 'Tetap Sama Uji']);

        $this->actingAs($this->manager)
            ->put(route('manager.categories.update', $category), ['name' => 'Tetap Sama Uji', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
    }

    public function test_unused_category_is_deleted(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->manager)
            ->delete(route('manager.categories.destroy', $category))
            ->assertRedirect(route('manager.categories.index'));

        $this->assertModelMissing($category);
    }

    public function test_used_category_is_deactivated_instead_of_deleted(): void
    {
        $category = Category::factory()->create();
        Ticket::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->manager)
            ->delete(route('manager.categories.destroy', $category))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'dinonaktifkan'));

        $this->assertModelExists($category);
        $this->assertFalse($category->refresh()->is_active);
    }
}
