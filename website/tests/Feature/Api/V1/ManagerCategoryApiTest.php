<?php

namespace Tests\Feature\Api\V1;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pengujian REST API kelola kategori oleh Manager (/api/v1/manager/categories).
 */
class ManagerCategoryApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->manager()->create());
    }

    public function test_non_manager_is_forbidden(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/manager/categories')->assertForbidden();
        $this->postJson('/api/v1/manager/categories', ['name' => 'X'])->assertForbidden();
    }

    public function test_index_includes_inactive_categories_and_ticket_counts(): void
    {
        $inactive = Category::factory()->create(['is_active' => false]);
        Ticket::factory()->count(2)->create(['category_id' => $inactive->id]);

        $response = $this->getJson('/api/v1/manager/categories?per_page=50')->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $inactive->id);
        $this->assertNotNull($row);
        $this->assertFalse($row['is_active']);
        $this->assertSame(2, $row['tickets_count']);
        $response->assertJsonStructure(['meta' => ['total']]);
    }

    public function test_store_creates_active_category_by_default_and_validates_unique_name(): void
    {
        $name = 'Kategori API '.uniqid();

        $this->postJson('/api/v1/manager/categories', ['name' => $name, 'description' => 'Uji'])
            ->assertCreated()
            ->assertJsonPath('data.name', $name)
            ->assertJsonPath('data.is_active', true);

        $this->postJson('/api/v1/manager/categories', ['name' => $name])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_update_keeps_status_when_omitted_and_allows_same_name(): void
    {
        $category = Category::factory()->create(['is_active' => false]);

        // Nama sendiri boleh dipakai lagi; is_active tidak dikirim = status lama dipertahankan
        $this->putJson("/api/v1/manager/categories/{$category->id}", ['name' => $category->name, 'description' => 'Baru'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Baru')
            ->assertJsonPath('data.is_active', false);

        $this->putJson("/api/v1/manager/categories/{$category->id}", ['name' => $category->name, 'is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->putJson('/api/v1/manager/categories/999999999', ['name' => 'Apa saja'])->assertNotFound();
    }

    public function test_destroy_deletes_unused_and_deactivates_used_category(): void
    {
        $unused = Category::factory()->create();
        $used = Category::factory()->create();
        Ticket::factory()->create(['category_id' => $used->id]);

        $this->deleteJson("/api/v1/manager/categories/{$unused->id}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true)
            ->assertJsonPath('data.category', null);
        $this->assertDatabaseMissing('categories', ['id' => $unused->id]);

        $this->deleteJson("/api/v1/manager/categories/{$used->id}")
            ->assertOk()
            ->assertJsonPath('data.deleted', false)
            ->assertJsonPath('data.category.is_active', false);
        $this->assertDatabaseHas('categories', ['id' => $used->id, 'is_active' => false]);
    }
}
