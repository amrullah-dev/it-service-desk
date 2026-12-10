<?php

namespace Tests\Feature\Api\V1;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pengujian REST API kelola akun oleh Manager (/api/v1/manager/users).
 */
class ManagerUserApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->manager()->create();
        Sanctum::actingAs($this->manager);
    }

    public function test_non_manager_is_forbidden(): void
    {
        Sanctum::actingAs(User::factory()->technician()->create());

        $this->getJson('/api/v1/manager/users')->assertForbidden();
    }

    public function test_index_searches_employees_and_technicians_only(): void
    {
        $marker = 'zzapiuser'.uniqid();
        User::factory()->create(['name' => "{$marker} Employee"]);
        User::factory()->technician()->inactive()->create(['name' => "{$marker} Tech"]);
        User::factory()->manager()->create(['name' => "{$marker} Manager"]);

        $this->getJson("/api/v1/manager/users?q={$marker}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/manager/users?q={$marker}&role=technician&status=inactive")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.role', 'technician');

        $this->getJson('/api/v1/manager/users?role=manager')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_store_creates_account_without_exposing_password(): void
    {
        $email = 'api-'.uniqid().'@example.test';

        $response = $this->postJson('/api/v1/manager/users', [
            'name' => 'Pegawai API',
            'email' => $email,
            'role' => 'employee',
            'password' => 'rahasia-awal',
            'password_confirmation' => 'rahasia-awal',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', $email)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.password');

        $this->assertTrue(Hash::check('rahasia-awal', User::where('email', $email)->value('password')));

        // Manager tidak boleh membuat akun Manager lain
        $this->postJson('/api/v1/manager/users', [
            'name' => 'X', 'email' => 'x-'.uniqid().'@example.test', 'role' => 'manager',
            'password' => 'rahasia-awal', 'password_confirmation' => 'rahasia-awal',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_show_returns_summary_and_deletion_blockers(): void
    {
        $technician = User::factory()->technician()->create();
        $ticket = Ticket::factory()->assignedTo($technician, TicketStatus::InProgress)->create();

        $this->getJson("/api/v1/manager/users/{$technician->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $technician->id)
            ->assertJsonPath('data.ticket_summary.in_progress', 1)
            ->assertJsonPath('data.can_be_deleted', false)
            ->assertJsonPath('data.deletion_blockers.handling.0.id', $ticket->id);
    }

    public function test_manager_accounts_and_missing_users_return_404(): void
    {
        $otherManager = User::factory()->manager()->create();

        $this->getJson("/api/v1/manager/users/{$otherManager->id}")->assertNotFound();
        $this->getJson("/api/v1/manager/users/{$this->manager->id}")->assertNotFound();
        $this->deleteJson("/api/v1/manager/users/{$otherManager->id}")->assertNotFound();
        $this->getJson('/api/v1/manager/users/999999999')->assertNotFound();
    }

    public function test_update_resets_password_revokes_tokens_and_locks_role_with_history(): void
    {
        $employee = User::factory()->create();
        $employee->createToken('lama');
        Ticket::factory()->create(['reporter_id' => $employee->id]);

        // Role tidak bisa diubah karena akun sudah terkait tiket
        $this->putJson("/api/v1/manager/users/{$employee->id}", [
            'name' => $employee->name, 'email' => $employee->email, 'role' => 'technician',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->putJson("/api/v1/manager/users/{$employee->id}", [
            'name' => 'Nama Baru',
            'email' => $employee->email,
            'role' => 'employee',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertOk()->assertJsonPath('data.name', 'Nama Baru');

        $this->assertSame(0, $employee->tokens()->count());
        $this->assertTrue(Hash::check('password-baru', $employee->fresh()->password));
    }

    public function test_deactivating_technician_with_active_tickets_is_rejected_with_422(): void
    {
        $technician = User::factory()->technician()->create();
        Ticket::factory()->assignedTo($technician)->create();
        $idle = User::factory()->technician()->create();

        $this->patchJson("/api/v1/manager/users/{$technician->id}/status", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonMissingPath('errors');

        $this->patchJson("/api/v1/manager/users/{$idle->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->patchJson("/api/v1/manager/users/{$idle->id}/status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
    }

    public function test_delete_is_blocked_by_active_tickets_then_soft_deletes(): void
    {
        $technician = User::factory()->technician()->create();
        $ticket = Ticket::factory()->assignedTo($technician)->create();
        $technician->createToken('mcp');

        $this->deleteJson("/api/v1/manager/users/{$technician->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', "{$technician->name} masih memegang 1 tiket aktif. Alihkan tiket tersebut ke Technician lain terlebih dahulu.");
        $this->assertNotSoftDeleted($technician);

        // Setelah tiket selesai, akun boleh dihapus
        $ticket->update(['status' => TicketStatus::Resolved]);

        $this->deleteJson("/api/v1/manager/users/{$technician->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted($technician);
        $this->assertSame(0, $technician->tokens()->count());
        $this->getJson("/api/v1/manager/users/{$technician->id}")->assertNotFound();

        // Riwayat tiket tetap menampilkan nama Technician yang sudah dihapus
        $this->getJson("/api/v1/manager/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.technician.name', $technician->name);
    }
}
