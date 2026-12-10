<?php

namespace Tests\Feature\Manager;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\UserManagementException;
use App\Models\Ticket;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pengujian kelola akun Employee/Technician oleh Manager (Task 07 Tahap 2).
 */
class UserManagementTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
    }

    /**
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'email' => 'budi.test@itservicedesk.test',
            'role' => 'technician',
            'password' => 'RahasiaAwal123',
            'password_confirmation' => 'RahasiaAwal123',
        ], $overrides);
    }

    // ---- Daftar, cari, filter ----

    public function test_list_shows_only_employee_and_technician_with_search_and_filters(): void
    {
        $employee = User::factory()->create(['name' => 'Ani Karyawan', 'email' => 'ani.cari@itservicedesk.test']);
        $technician = User::factory()->technician()->inactive()->create(['name' => 'Toni Teknisi']);
        $otherManager = User::factory()->manager()->create(['name' => 'Manajer Lain Unik']);

        $this->actingAs($this->manager);

        $this->get(route('manager.users.index'))
            ->assertOk()
            ->assertDontSee('Manajer Lain Unik');

        $this->get(route('manager.users.index', ['q' => 'ani.cari']))
            ->assertSee('Ani Karyawan')
            ->assertDontSee('Toni Teknisi');

        $this->get(route('manager.users.index', ['role' => 'technician', 'status' => 'inactive']))
            ->assertSee('Toni Teknisi')
            ->assertDontSee('Ani Karyawan');

        $this->get(route('manager.users.index', ['role' => 'manager']))->assertSessionHasErrors('role');
    }

    // ---- Tambah ----

    public function test_create_page_renders_with_only_employee_and_technician_roles(): void
    {
        $this->actingAs($this->manager)
            ->get(route('manager.users.create'))
            ->assertOk()
            ->assertSee('Password awal')
            ->assertSee('value="employee"', false)
            ->assertSee('value="technician"', false)
            ->assertDontSee('value="manager"', false);
    }

    public function test_manager_can_create_account_with_hashed_password(): void
    {
        $response = $this->actingAs($this->manager)->post(route('manager.users.store'), $this->payload());

        $user = User::where('email', 'budi.test@itservicedesk.test')->sole();
        $response->assertRedirect(route('manager.users.show', $user));

        $this->assertSame(UserRole::Technician, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotSame('RahasiaAwal123', $user->getRawOriginal('password'));
        $this->assertTrue(Hash::check('RahasiaAwal123', $user->password));
    }

    public function test_new_account_can_log_in(): void
    {
        $this->actingAs($this->manager)->post(route('manager.users.store'), $this->payload(['role' => 'employee']));
        auth()->logout();

        $this->post(route('login.store'), ['email' => 'budi.test@itservicedesk.test', 'password' => 'RahasiaAwal123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_cannot_create_manager_account_or_duplicate_email(): void
    {
        $this->actingAs($this->manager);

        $this->post(route('manager.users.store'), $this->payload(['role' => 'manager']))
            ->assertSessionHasErrors(['role' => 'Role hanya boleh Employee atau Technician.']);

        $this->post(route('manager.users.store'), $this->payload(['email' => $this->manager->email]))
            ->assertSessionHasErrors(['email' => 'Email sudah dipakai akun lain.']);

        $this->assertFalse(User::where('email', 'budi.test@itservicedesk.test')->exists());
    }

    public function test_password_is_required_min_8_and_confirmed_on_create(): void
    {
        $this->actingAs($this->manager);

        $this->post(route('manager.users.store'), $this->payload(['password' => '', 'password_confirmation' => '']))
            ->assertSessionHasErrors('password');
        $this->post(route('manager.users.store'), $this->payload(['password' => 'pendek', 'password_confirmation' => 'pendek']))
            ->assertSessionHasErrors('password');
        $this->post(route('manager.users.store'), $this->payload(['password_confirmation' => 'BedaSekali123']))
            ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak sama.']);
    }

    // ---- Edit dan reset password ----

    public function test_edit_without_password_keeps_old_password(): void
    {
        $user = User::factory()->create();
        $oldHash = $user->password;

        $this->actingAs($this->manager)
            ->put(route('manager.users.update', $user), [
                'name' => 'Nama Baru',
                'email' => $user->email,
                'role' => 'employee',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('manager.users.show', $user));

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame($oldHash, $user->password);
    }

    public function test_password_reset_changes_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('api');

        $this->actingAs($this->manager)
            ->put(route('manager.users.update', $user), $this->payload([
                'email' => $user->email,
                'role' => 'employee',
                'password' => 'PasswordBaru456',
                'password_confirmation' => 'PasswordBaru456',
            ]))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('PasswordBaru456', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_role_can_change_only_without_ticket_history(): void
    {
        $fresh = User::factory()->create();
        $withTicket = User::factory()->create();
        Ticket::factory()->create(['reporter_id' => $withTicket->id]);

        $this->actingAs($this->manager);

        $this->put(route('manager.users.update', $fresh), $this->payload(['email' => $fresh->email, 'role' => 'technician', 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Technician, $fresh->refresh()->role);

        $this->put(route('manager.users.update', $withTicket), $this->payload(['email' => $withTicket->email, 'role' => 'technician', 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasErrors(['role' => 'Role tidak bisa diubah karena akun ini sudah terkait dengan tiket.']);
        $this->assertSame(UserRole::Employee, $withTicket->refresh()->role);

        // Halaman edit menampilkan role terkunci
        $this->get(route('manager.users.edit', $withTicket))->assertSee('Role tidak bisa diubah');
    }

    // ---- Aktif / nonaktif ----

    public function test_deactivate_revokes_tokens_and_blocks_login_then_reactivate(): void
    {
        $user = User::factory()->create();
        $user->createToken('api');

        $this->actingAs($this->manager)
            ->patch(route('manager.users.status', $user), ['is_active' => 0])
            ->assertRedirect(route('manager.users.show', $user));

        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertSame(0, $user->tokens()->count());

        $this->patch(route('manager.users.status', $user), ['is_active' => 1]);
        $this->assertTrue($user->refresh()->is_active);
    }

    public function test_cannot_deactivate_technician_with_active_tickets(): void
    {
        $technician = User::factory()->technician()->create(['name' => 'Teknisi Penuh']);
        Ticket::factory()->assignedTo($technician)->create();
        Ticket::factory()->assignedTo($technician, TicketStatus::InProgress)->create();
        Ticket::factory()->assignedTo($technician, TicketStatus::Resolved)->create();

        $this->actingAs($this->manager)
            ->from(route('manager.users.show', $technician))
            ->patch(route('manager.users.status', $technician), ['is_active' => 0])
            ->assertRedirect(route('manager.users.show', $technician))
            ->assertSessionHas('error', 'Teknisi Penuh masih memegang 2 tiket aktif. Alihkan tiket tersebut ke Technician lain terlebih dahulu.');

        $this->assertTrue($technician->refresh()->is_active);
    }

    public function test_technician_with_only_resolved_tickets_can_be_deactivated(): void
    {
        $technician = User::factory()->technician()->create();
        Ticket::factory()->assignedTo($technician, TicketStatus::Resolved)->create();

        $this->actingAs($this->manager)->patch(route('manager.users.status', $technician), ['is_active' => 0]);

        $this->assertFalse($technician->refresh()->is_active);
    }

    // ---- Batas kewenangan ----

    public function test_manager_accounts_including_self_cannot_be_managed(): void
    {
        $otherManager = User::factory()->manager()->create();

        $this->actingAs($this->manager);

        foreach ([$this->manager, $otherManager] as $target) {
            $this->get(route('manager.users.show', $target))->assertForbidden();
            $this->get(route('manager.users.edit', $target))->assertForbidden();
            $this->put(route('manager.users.update', $target), $this->payload(['email' => $target->email, 'role' => 'employee']))->assertForbidden();
            $this->patch(route('manager.users.status', $target), ['is_active' => 0])->assertForbidden();
            $this->assertTrue($target->refresh()->is_active);
        }
    }

    public function test_service_refuses_to_touch_manager_accounts(): void
    {
        $this->expectException(UserManagementException::class);

        app(UserManagementService::class)->setActive(User::factory()->manager()->create(), false);
    }

    public function test_detail_shows_ticket_summary(): void
    {
        $technician = User::factory()->technician()->create();
        $ticket = Ticket::factory()->assignedTo($technician, TicketStatus::InProgress)->create();

        $this->actingAs($this->manager)
            ->get(route('manager.users.show', $technician))
            ->assertOk()
            ->assertSee('Tiket yang ditugaskan')
            ->assertSee($ticket->ticket_number);
    }

    public function test_employee_and_technician_cannot_access_user_management(): void
    {
        $target = User::factory()->create();

        foreach ([User::factory()->create(), User::factory()->technician()->create()] as $user) {
            $this->actingAs($user)->get(route('manager.users.index'))->assertForbidden();
            $this->actingAs($user)->post(route('manager.users.store'), $this->payload())->assertForbidden();
            $this->actingAs($user)->patch(route('manager.users.status', $target), ['is_active' => 0])->assertForbidden();
        }

        $this->assertTrue($target->refresh()->is_active);
        $this->assertFalse(User::where('email', 'budi.test@itservicedesk.test')->exists());
    }
}
