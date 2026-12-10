<?php

namespace Tests\Feature\Api\V1;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\TicketActivityLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pengujian endpoint shared: /tickets/{id}/comments, /tickets/{id}/activities, /categories/active.
 */
class SharedTicketApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $employee;
    private User $technician;
    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = User::factory()->create();
        $this->technician = User::factory()->technician()->create();
        $this->ticket = Ticket::factory()->assignedTo($this->technician)->create(['reporter_id' => $this->employee->id]);

        $this->ticket->comments()->create(['user_id' => $this->technician->id, 'message' => 'Komentar publik', 'is_internal' => false]);
        $this->ticket->comments()->create(['user_id' => $this->technician->id, 'message' => 'RAHASIA-INTERNAL', 'is_internal' => true]);

        TicketActivity::create([
            'ticket_id' => $this->ticket->id,
            'user_id' => User::factory()->manager()->create()->id,
            'action' => TicketActivityLogger::ASSIGNED,
            'old_values' => ['status' => 'open'],
            'new_values' => ['status' => 'assigned', 'technician_name' => $this->technician->name, 'note' => 'CATATAN-MANAGER'],
        ]);
    }

    public function test_employee_owner_sees_only_public_comments_and_no_assignment_note(): void
    {
        Sanctum::actingAs($this->employee);

        $comments = $this->getJson("/api/v1/tickets/{$this->ticket->id}/comments")->assertOk();
        $comments->assertJsonCount(1, 'data')->assertJsonPath('data.0.message', 'Komentar publik');
        $this->assertStringNotContainsString('RAHASIA-INTERNAL', $comments->getContent());

        $activities = $this->getJson("/api/v1/tickets/{$this->ticket->id}/activities")->assertOk();
        $activities->assertJsonPath('data.0.action', TicketActivityLogger::ASSIGNED)->assertJsonPath('data.0.note', null);
        $this->assertStringNotContainsString('CATATAN-MANAGER', $activities->getContent());
    }

    public function test_assigned_technician_and_manager_see_internal_notes(): void
    {
        foreach ([$this->technician, User::factory()->manager()->create()] as $user) {
            Sanctum::actingAs($user);

            $this->getJson("/api/v1/tickets/{$this->ticket->id}/comments")
                ->assertOk()
                ->assertJsonCount(2, 'data');

            $this->getJson("/api/v1/tickets/{$this->ticket->id}/activities")
                ->assertOk()
                ->assertJsonPath('data.0.note', 'CATATAN-MANAGER');
        }
    }

    public function test_users_without_access_receive_404(): void
    {
        foreach ([User::factory()->create(), User::factory()->technician()->create()] as $outsider) {
            Sanctum::actingAs($outsider);

            $this->getJson("/api/v1/tickets/{$this->ticket->id}/comments")->assertNotFound();
            $this->getJson("/api/v1/tickets/{$this->ticket->id}/activities")->assertNotFound();
        }
    }

    public function test_active_categories_are_listed_for_any_role(): void
    {
        $active = Category::factory()->create(['name' => 'ZZ Aktif Test']);
        $inactive = Category::factory()->create(['name' => 'ZZ Nonaktif Test', 'is_active' => false]);

        Sanctum::actingAs($this->technician);

        $response = $this->getJson('/api/v1/categories/active')->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($active->id));
        $this->assertFalse($ids->contains($inactive->id));
    }

    public function test_guest_cannot_read_shared_endpoints(): void
    {
        $this->getJson('/api/v1/categories/active')->assertUnauthorized();
        $this->getJson("/api/v1/tickets/{$this->ticket->id}/comments")->assertUnauthorized();
    }
}
