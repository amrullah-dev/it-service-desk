<?php

namespace Tests\Feature\Api\V1;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\TicketActivityLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pengujian REST API tiket Employee (/api/v1/employee/tickets).
 *
 * Sanctum::actingAs mensimulasikan Bearer Token yang valid tanpa login sungguhan.
 * Memakai DatabaseTransactions agar data pengembangan tidak terhapus.
 */
class EmployeeTicketApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = User::factory()->create();
    }

    private function actingAsEmployee(): void
    {
        Sanctum::actingAs($this->employee);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Printer lantai 3 macet',
            'description' => 'Kertas tersangkut sejak pagi.',
            'category_id' => Category::factory()->create()->id,
            'priority' => 'high',
        ], $overrides);
    }

    public function test_guest_receives_401(): void
    {
        $this->getJson('/api/v1/employee/tickets')->assertUnauthorized();
    }

    public function test_other_roles_cannot_use_employee_endpoints(): void
    {
        Sanctum::actingAs(User::factory()->technician()->create());

        $this->getJson('/api/v1/employee/tickets')->assertForbidden();
    }

    public function test_index_lists_only_own_tickets_with_pagination_meta(): void
    {
        Ticket::factory()->count(3)->create(['reporter_id' => $this->employee->id]);
        Ticket::factory()->create(); // milik Employee lain

        $this->actingAsEmployee();

        $response = $this->getJson('/api/v1/employee/tickets?per_page=2');

        $response->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'ticket_number', 'title', 'status', 'status_label', 'priority', 'category' => ['id', 'name'], 'technician', 'has_attachment', 'created_at']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
                'message',
            ]);

        // Tanggal memakai ISO 8601 dengan offset Asia/Jakarta
        $this->assertStringEndsWith('+07:00', $response->json('data.0.created_at'));
    }

    public function test_index_filters_by_status_and_validates_query(): void
    {
        Ticket::factory()->create(['reporter_id' => $this->employee->id]);
        Ticket::factory()->create(['reporter_id' => $this->employee->id, 'status' => TicketStatus::Cancelled]);

        $this->actingAsEmployee();

        $this->getJson('/api/v1/employee/tickets?status=cancelled')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'cancelled');

        $this->getJson('/api/v1/employee/tickets?status=salah&per_page=100')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'per_page']);
    }

    public function test_store_creates_open_ticket_for_the_token_owner(): void
    {
        $this->actingAsEmployee();

        // reporter_id dan status dari klien diabaikan: identitas diambil dari token
        $response = $this->postJson('/api/v1/employee/tickets', $this->validPayload([
            'reporter_id' => User::factory()->create()->id,
            'status' => 'resolved',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.technician', null)
            ->assertJsonPath('data.has_attachment', false);

        $ticket = Ticket::findOrFail($response->json('data.id'));
        $this->assertSame($this->employee->id, $ticket->reporter_id);
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivityLogger::CREATED,
        ]);
    }

    public function test_store_validates_input(): void
    {
        $this->actingAsEmployee();

        $inactive = Category::factory()->create(['is_active' => false]);

        $this->postJson('/api/v1/employee/tickets', [
            'title' => '',
            'category_id' => $inactive->id,
            'priority' => 'urgent',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'description', 'category_id', 'priority']);
    }

    public function test_show_returns_public_comments_and_hides_internal_notes(): void
    {
        $technician = User::factory()->technician()->create();
        $ticket = Ticket::factory()->assignedTo($technician)->create(['reporter_id' => $this->employee->id]);

        $ticket->comments()->create(['user_id' => $technician->id, 'message' => 'Akan dicek siang ini.', 'is_internal' => false]);
        $ticket->comments()->create(['user_id' => $technician->id, 'message' => 'RAHASIA-INTERNAL', 'is_internal' => true]);

        // Catatan penugasan Manager tidak boleh terlihat oleh Employee
        TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => User::factory()->manager()->create()->id,
            'action' => TicketActivityLogger::ASSIGNED,
            'old_values' => ['status' => 'open'],
            'new_values' => ['status' => 'assigned', 'technician_name' => $technician->name, 'note' => 'CATATAN-MANAGER'],
        ]);

        $this->actingAsEmployee();

        $response = $this->getJson("/api/v1/employee/tickets/{$ticket->id}");

        $response->assertOk()
            ->assertJsonPath('data.technician.name', $technician->name)
            ->assertJsonCount(1, 'data.comments')
            ->assertJsonPath('data.comments.0.message', 'Akan dicek siang ini.')
            ->assertJsonPath('data.activities.0.action', TicketActivityLogger::ASSIGNED)
            ->assertJsonPath('data.activities.0.note', null)
            // Riwayat penugasan (berisi catatan Manager) hanya untuk endpoint Manager
            ->assertJsonMissingPath('data.assignments');

        $this->assertStringNotContainsString('RAHASIA-INTERNAL', $response->getContent());
        $this->assertStringNotContainsString('CATATAN-MANAGER', $response->getContent());
    }

    public function test_tickets_of_other_employees_return_404_without_model_details(): void
    {
        $foreign = Ticket::factory()->create();

        $this->actingAsEmployee();

        $this->getJson("/api/v1/employee/tickets/{$foreign->id}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Data tidak ditemukan.']);

        $this->postJson("/api/v1/employee/tickets/{$foreign->id}/cancel")->assertNotFound();
        $this->postJson("/api/v1/employee/tickets/{$foreign->id}/comments", ['message' => 'Halo'])->assertNotFound();
        $this->putJson("/api/v1/employee/tickets/{$foreign->id}", $this->validPayload())->assertNotFound();

        $this->assertSame(TicketStatus::Open, $foreign->fresh()->status);
    }

    public function test_update_changes_open_ticket_and_keeps_inactive_old_category(): void
    {
        // Kategori lama sudah dinonaktifkan Manager tetapi tetap boleh dipakai saat edit
        $oldCategory = Category::factory()->create(['is_active' => false]);
        $ticket = Ticket::factory()->create([
            'reporter_id' => $this->employee->id,
            'category_id' => $oldCategory->id,
        ]);

        $this->actingAsEmployee();

        $this->putJson("/api/v1/employee/tickets/{$ticket->id}", $this->validPayload([
            'title' => 'Judul baru',
            'category_id' => $oldCategory->id,
        ]))
            ->assertOk()
            ->assertJsonPath('data.title', 'Judul baru')
            ->assertJsonPath('data.category.id', $oldCategory->id);

        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'action' => TicketActivityLogger::UPDATED,
        ]);
    }

    public function test_update_is_forbidden_once_ticket_is_no_longer_open(): void
    {
        $ticket = Ticket::factory()
            ->assignedTo(User::factory()->technician()->create())
            ->create(['reporter_id' => $this->employee->id]);

        $this->actingAsEmployee();

        $this->putJson("/api/v1/employee/tickets/{$ticket->id}", $this->validPayload())->assertForbidden();
    }

    public function test_cancel_open_ticket_then_second_cancel_is_forbidden(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id]);

        $this->actingAsEmployee();

        $this->postJson("/api/v1/employee/tickets/{$ticket->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertNotNull($ticket->fresh()->cancelled_at);

        $this->postJson("/api/v1/employee/tickets/{$ticket->id}/cancel")->assertForbidden();
    }

    public function test_comment_is_added_as_public_and_closed_on_terminal_status(): void
    {
        $ticket = Ticket::factory()->create(['reporter_id' => $this->employee->id]);
        $resolved = Ticket::factory()->create([
            'reporter_id' => $this->employee->id,
            'status' => TicketStatus::Resolved,
        ]);

        $this->actingAsEmployee();

        // is_internal dari klien diabaikan: Employee selalu menulis komentar publik
        $this->postJson("/api/v1/employee/tickets/{$ticket->id}/comments", [
            'message' => 'Masih macet.',
            'is_internal' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.message', 'Masih macet.')
            ->assertJsonPath('data.is_internal', false)
            ->assertJsonPath('data.user.id', $this->employee->id);

        $this->postJson("/api/v1/employee/tickets/{$resolved->id}/comments", ['message' => 'Halo'])->assertForbidden();

        $this->postJson("/api/v1/employee/tickets/{$ticket->id}/comments", ['message' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');
    }
}
