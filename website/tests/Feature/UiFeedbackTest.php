<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Markup untuk interaksi JavaScript: toast, area upload, dan filter otomatis.
 * Perilaku JS-nya sendiri dicek manual di browser.
 */
class UiFeedbackTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_flash_messages_render_as_toasts(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)
            ->withSession(['success' => 'Berhasil disimpan unik'])
            ->get(route('manager.dashboard'))
            ->assertOk()
            ->assertSee('data-toast-stack', false)
            ->assertSee('toast toast-success', false)
            ->assertSee('data-toast-autoclose', false)
            ->assertSee('Berhasil disimpan unik');

        $this->withSession(['error' => 'Ditolak unik'])
            ->get(route('manager.dashboard'))
            ->assertSee('toast toast-error', false)
            ->assertSee('Ditolak unik');
    }

    public function test_validation_failure_shows_warning_toast(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)
            ->from(route('employee.tickets.create'))
            ->post(route('employee.tickets.store'), [])
            ->assertRedirect(route('employee.tickets.create'));

        $this->get(route('employee.tickets.create'))
            ->assertSee('toast toast-warning', false)
            ->assertSee('Ada isian yang perlu diperbaiki');
    }

    public function test_ticket_form_has_dropzone_and_lists_have_auto_filter(): void
    {
        Category::factory()->create();
        $employee = User::factory()->create();
        $manager = User::factory()->manager()->create();

        $this->actingAs($employee)
            ->get(route('employee.tickets.create'))
            ->assertSee('data-dropzone', false)
            ->assertSee('data-max-bytes="2097152"', false)
            ->assertSee('Seret file ke sini');

        $this->actingAs($manager)
            ->get(route('manager.tickets.index'))
            ->assertSee('data-auto-filter', false);

        $this->get(route('manager.users.index'))
            ->assertSee('data-auto-filter', false);
    }
}
