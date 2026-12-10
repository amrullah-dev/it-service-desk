<?php

namespace Tests\Feature\Employee;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pengujian siklus tiket milik Employee: buat, daftar, detail, edit, batalkan, lampiran.
 */
class EmployeeTicketTest extends TestCase
{
    use DatabaseTransactions;

    private User $employee;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Lampiran ditulis ke disk palsu, bukan ke storage asli
        Storage::fake(TicketService::ATTACHMENT_DISK);

        $this->employee = User::factory()->create();
        $this->category = Category::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Laptop tidak bisa menyala',
            'description' => 'Sejak pagi laptop mati total.',
            'category_id' => $this->category->id,
            'priority' => 'high',
        ], $overrides);
    }

    public function test_employee_can_create_ticket_with_number_status_and_activity(): void
    {
        $this->travelTo(now()->setDate(2031, 5, 17)->setTime(9, 0));

        $response = $this->actingAs($this->employee)
            ->post(route('employee.tickets.store'), $this->validPayload());

        $ticket = Ticket::where('reporter_id', $this->employee->id)->sole();

        $response->assertRedirect(route('employee.tickets.show', $ticket));
        $this->assertSame('TKT-20310517-0001', $ticket->ticket_number);
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->technician_id);

        $activity = TicketActivity::where('ticket_id', $ticket->id)->sole();
        $this->assertSame('created', $activity->action);
        $this->assertSame($this->employee->id, $activity->user_id);
    }

    public function test_ticket_number_increments_per_day_and_resets_next_day(): void
    {
        $this->actingAs($this->employee);

        $this->travelTo(now()->setDate(2031, 5, 18)->setTime(8, 0));
        $this->post(route('employee.tickets.store'), $this->validPayload());
        $this->post(route('employee.tickets.store'), $this->validPayload());

        $this->travelTo(now()->setDate(2031, 5, 19)->setTime(8, 0));
        $this->post(route('employee.tickets.store'), $this->validPayload());

        $numbers = Ticket::where('reporter_id', $this->employee->id)->orderBy('id')->pluck('ticket_number')->all();

        $this->assertSame(['TKT-20310518-0001', 'TKT-20310518-0002', 'TKT-20310519-0001'], $numbers);
    }

    public function test_attachment_is_stored_on_private_disk(): void
    {
        $file = UploadedFile::fake()->create('foto.png', 500, 'image/png');

        $this->actingAs($this->employee)
            ->post(route('employee.tickets.store'), $this->validPayload(['attachment' => $file]));

        $ticket = Ticket::where('reporter_id', $this->employee->id)->sole();

        $this->assertNotNull($ticket->attachment_path);
        Storage::disk(TicketService::ATTACHMENT_DISK)->assertExists($ticket->attachment_path);
    }

    public function test_attachment_type_and_size_are_validated(): void
    {
        $this->actingAs($this->employee);

        $this->post(route('employee.tickets.store'), $this->validPayload([
            'attachment' => UploadedFile::fake()->create('script.exe', 10),
        ]))->assertSessionHasErrors(['attachment' => 'Lampiran harus berupa file JPG, PNG, atau PDF.']);

        $this->post(route('employee.tickets.store'), $this->validPayload([
            'attachment' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf'),
        ]))->assertSessionHasErrors(['attachment' => 'Ukuran lampiran maksimal 2 MB.']);

        $this->assertSame(0, Ticket::where('reporter_id', $this->employee->id)->count());
    }

    public function test_inactive_category_cannot_be_chosen(): void
    {
        $inactive = Category::factory()->inactive()->create();

        $this->actingAs($this->employee)
            ->post(route('employee.tickets.store'), $this->validPayload(['category_id' => $inactive->id]))
            ->assertSessionHasErrors('category_id');
    }

    public function test_edit_keeps_current_inactive_category_but_rejects_other_inactive_ones(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id]);
        $ticket->category->update(['is_active' => false]);
        $otherInactive = Category::factory()->inactive()->create();

        $this->actingAs($this->employee);

        // Kategori lama (sudah nonaktif) tetap boleh dipakai
        $this->put(route('employee.tickets.update', $ticket), $this->validPayload(['category_id' => $ticket->category_id]))
            ->assertSessionHasNoErrors();

        // Kategori nonaktif lain ditolak
        $this->put(route('employee.tickets.update', $ticket), $this->validPayload(['category_id' => $otherInactive->id]))
            ->assertSessionHasErrors('category_id');
    }

    public function test_list_only_shows_own_tickets(): void
    {
        $own = Ticket::factory()->create(['reporter_id' => $this->employee->id, 'title' => 'Tiket milik sendiri']);
        $other = Ticket::factory()->create(['title' => 'Tiket orang lain']);

        $this->actingAs($this->employee)
            ->get(route('employee.tickets.index'))
            ->assertOk()
            ->assertSee($own->ticket_number)
            ->assertDontSee($other->ticket_number);
    }

    public function test_employee_cannot_view_or_edit_other_employees_ticket(): void
    {
        $other = Ticket::factory()->create();

        $this->actingAs($this->employee);

        $this->get(route('employee.tickets.show', $other))->assertForbidden();
        $this->get(route('employee.tickets.edit', $other))->assertForbidden();
        $this->put(route('employee.tickets.update', $other), $this->validPayload())->assertForbidden();
        $this->post(route('employee.tickets.cancel', $other))->assertForbidden();
        $this->get(route('tickets.attachment', $other))->assertForbidden();
    }

    public function test_employee_can_update_open_ticket_and_change_is_logged(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id, 'title' => 'Judul lama']);

        $this->actingAs($this->employee)
            ->put(route('employee.tickets.update', $ticket), $this->validPayload([
                'title' => 'Judul baru',
                'description' => $ticket->description,
                'category_id' => $ticket->category_id,
                'priority' => $ticket->priority->value,
            ]))
            ->assertRedirect(route('employee.tickets.show', $ticket));

        $this->assertSame('Judul baru', $ticket->refresh()->title);

        $activity = TicketActivity::where('ticket_id', $ticket->id)->where('action', 'updated')->sole();
        $this->assertSame(['title' => 'Judul lama'], $activity->old_values);
        $this->assertSame(['title' => 'Judul baru'], $activity->new_values);
    }

    public function test_ticket_cannot_be_edited_or_cancelled_after_assigned(): void
    {
        $ticket = Ticket::factory()->create([
            'reporter_id' => $this->employee->id,
            'status' => TicketStatus::Assigned,
            'technician_id' => User::factory()->technician(),
        ]);

        $this->actingAs($this->employee);

        $this->get(route('employee.tickets.edit', $ticket))->assertForbidden();
        $this->put(route('employee.tickets.update', $ticket), $this->validPayload())->assertForbidden();
        $this->post(route('employee.tickets.cancel', $ticket))->assertForbidden();

        // Detail tetap bisa dilihat, tanpa tombol Edit/Batalkan
        $this->get(route('employee.tickets.show', $ticket))
            ->assertOk()
            ->assertDontSee('Batalkan tiket');
    }

    public function test_employee_can_cancel_open_ticket(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id]);

        $this->actingAs($this->employee)
            ->post(route('employee.tickets.cancel', $ticket))
            ->assertRedirect(route('employee.tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame(TicketStatus::Cancelled, $ticket->status);
        $this->assertNotNull($ticket->cancelled_at);
        $this->assertTrue(
            TicketActivity::where('ticket_id', $ticket->id)->where('action', 'cancelled')->exists()
        );
    }

    public function test_replacing_attachment_deletes_old_file(): void
    {
        $this->actingAs($this->employee)->post(route('employee.tickets.store'), $this->validPayload([
            'attachment' => UploadedFile::fake()->create('lama.pdf', 100, 'application/pdf'),
        ]));
        $ticket = Ticket::where('reporter_id', $this->employee->id)->sole();
        $oldPath = $ticket->attachment_path;

        $this->put(route('employee.tickets.update', $ticket), $this->validPayload([
            'attachment' => UploadedFile::fake()->create('baru.png', 100, 'image/png'),
        ]));

        $ticket->refresh();
        Storage::disk(TicketService::ATTACHMENT_DISK)->assertMissing($oldPath);
        Storage::disk(TicketService::ATTACHMENT_DISK)->assertExists($ticket->attachment_path);
    }

    public function test_owner_can_download_attachment(): void
    {
        $this->actingAs($this->employee)->post(route('employee.tickets.store'), $this->validPayload([
            'attachment' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ]));
        $ticket = Ticket::where('reporter_id', $this->employee->id)->sole();

        $this->get(route('tickets.attachment', $ticket))
            ->assertOk()
            ->assertDownload("{$ticket->ticket_number}.pdf");
    }

    public function test_technician_and_manager_cannot_use_employee_ticket_pages(): void
    {
        foreach ([User::factory()->technician()->create(), User::factory()->manager()->create()] as $user) {
            $this->actingAs($user)->get(route('employee.tickets.index'))->assertForbidden();
            $this->actingAs($user)->post(route('employee.tickets.store'), $this->validPayload())->assertForbidden();
        }
    }
}
