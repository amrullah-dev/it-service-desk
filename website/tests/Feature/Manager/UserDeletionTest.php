<?php

namespace Tests\Feature\Manager;

use App\Enums\TicketStatus;
use App\Exceptions\UserManagementException;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian hapus akun (soft delete) oleh Manager: syarat tiket aktif, pengalihan, dan akses setelah dihapus.
 */
class UserDeletionTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
    }

    public function test_manager_can_soft_delete_user_without_active_tickets(): void
    {
        $employee = User::factory()->create(['email' => 'akun.hapus.unik@itservicedesk.test']);
        $employee->createToken('test');

        $this->actingAs($this->manager)
            ->delete(route('manager.users.destroy', $employee))
            ->assertRedirect(route('manager.users.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted($employee);
        $deleted = User::withTrashed()->findOrFail($employee->id);
        $this->assertFalse($deleted->is_active);
        $this->assertSame(0, $deleted->tokens()->count());

        $this->get(route('manager.users.index'))->assertOk()->assertDontSee('akun.hapus.unik@itservicedesk.test');
        $this->get(route('manager.users.show', $employee->id))->assertNotFound();
    }

    public function test_technician_with_active_tickets_cannot_be_deleted_until_reassigned(): void
    {
        $technician = User::factory()->technician()->create(['name' => 'Teknisi Lama']);
        $replacement = User::factory()->technician()->create(['name' => 'Teknisi Baru']);
        $ticket = Ticket::factory()->assignedTo($technician, TicketStatus::InProgress)->create();
        TicketAssignment::create([
            'ticket_id' => $ticket->id,
            'technician_id' => $technician->id,
            'assigned_by' => $this->manager->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($this->manager);

        // Halaman detail menunjukkan tiket yang harus dialihkan dan tombol hapus nonaktif
        $this->get(route('manager.users.show', $technician))
            ->assertOk()
            ->assertSee(route('manager.tickets.show', $ticket).'#penugasan', false)
            ->assertSee('Alihkan ke Technician lain')
            ->assertSee('disabled', false);

        $this->from(route('manager.users.show', $technician))
            ->delete(route('manager.users.destroy', $technician))
            ->assertRedirect(route('manager.users.show', $technician))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted($technician);

        // Alihkan lewat fitur penugasan yang sudah ada, lalu hapus berhasil
        $this->post(route('manager.tickets.assign', $ticket), [
            'technician_id' => $replacement->id,
            'note' => 'Teknisi lama akan dihapus',
        ])->assertSessionHas('success');

        $this->get(route('manager.users.show', $technician))
            ->assertOk()
            ->assertSee('tidak memegang tiket aktif');

        $this->delete(route('manager.users.destroy', $technician))
            ->assertRedirect(route('manager.users.index'));
        $this->assertSoftDeleted($technician);

        // Nama Technician yang dihapus tetap tampil di riwayat penugasan tiket
        $this->get(route('manager.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Teknisi Lama');
    }

    public function test_employee_with_running_reported_ticket_cannot_be_deleted(): void
    {
        $employee = User::factory()->create();
        $ticket = Ticket::factory()->create(['reporter_id' => $employee->id]);

        $this->actingAs($this->manager)
            ->delete(route('manager.users.destroy', $employee))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted($employee);

        $ticket->update(['status' => TicketStatus::Cancelled, 'cancelled_at' => now()]);

        $this->delete(route('manager.users.destroy', $employee))
            ->assertRedirect(route('manager.users.index'));
        $this->assertSoftDeleted($employee);

        // Pelapor yang dihapus tetap tampil di detail tiket
        $this->get(route('manager.tickets.show', $ticket))
            ->assertOk()
            ->assertSee($employee->name);
    }

    public function test_service_rechecks_rules_even_without_controller(): void
    {
        $technician = User::factory()->technician()->create();
        Ticket::factory()->assignedTo($technician)->create();

        $this->expectException(UserManagementException::class);
        app(UserManagementService::class)->delete($technician);
    }

    public function test_only_manager_can_delete_and_not_managers_or_self(): void
    {
        $employee = User::factory()->create();
        $technician = User::factory()->technician()->create();
        $otherManager = User::factory()->manager()->create();

        $this->actingAs($technician)->delete(route('manager.users.destroy', $employee))->assertForbidden();
        $this->actingAs($employee)->delete(route('manager.users.destroy', $technician))->assertForbidden();
        $this->actingAs($this->manager)->delete(route('manager.users.destroy', $otherManager))->assertForbidden();
        $this->actingAs($this->manager)->delete(route('manager.users.destroy', $this->manager))->assertForbidden();

        $this->assertNotSoftDeleted($employee);
        $this->assertNotSoftDeleted($technician);
        $this->assertNotSoftDeleted($otherManager);
        $this->assertNotSoftDeleted($this->manager);
    }

    public function test_deleted_user_cannot_login_or_use_session_and_token(): void
    {
        $employee = User::factory()->create(['email' => 'hapus.login@itservicedesk.test', 'password' => 'RahasiaAwal123']);
        $token = $employee->createToken('test')->plainTextToken;

        // Login sungguhan agar session menyimpan id pengguna
        $this->post(route('login.store'), ['email' => 'hapus.login@itservicedesk.test', 'password' => 'RahasiaAwal123'])
            ->assertRedirect();
        $this->assertAuthenticated();

        app(UserManagementService::class)->delete($employee);

        // Request berikutnya: guard membaca ulang user dari session, akun terhapus tersaring
        app('auth')->forgetGuards();
        $this->get(route('employee.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => 'hapus.login@itservicedesk.test', 'password' => 'RahasiaAwal123'])
            ->assertSessionHasErrors();
        $this->assertGuest();

        $this->postJson(route('api.v1.auth.login'), ['email' => 'hapus.login@itservicedesk.test', 'password' => 'RahasiaAwal123'])
            ->assertStatus(422);

        $this->withToken($token)->getJson(route('api.v1.auth.me'))->assertUnauthorized();
    }

    public function test_deleted_technician_is_not_assignable_but_stays_in_report(): void
    {
        $technician = User::factory()->technician()->create(['name' => 'Teknisi Purna']);
        Ticket::factory()->assignedTo($technician, TicketStatus::Resolved)->create(['resolved_at' => now()]);
        $ticket = Ticket::factory()->create();

        app(UserManagementService::class)->delete($technician);

        $this->actingAs($this->manager)
            ->post(route('manager.tickets.assign', $ticket), ['technician_id' => $technician->id])
            ->assertSessionHasErrors('technician_id');

        $this->get(route('manager.tickets.show', $ticket))->assertOk()->assertDontSee('Teknisi Purna');

        $this->get(route('manager.reports.index'))
            ->assertOk()
            ->assertSee('Teknisi Purna')
            ->assertSee('Dihapus');
    }
}
