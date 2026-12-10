<?php

namespace App\Http\Resources;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Bentuk data tiket di REST API.
 *
 * - Daftar tiket: cukup new TicketResource($ticket) / TicketResource::collection(...).
 * - Detail tiket: controller menambahkan komentar dan riwayat lewat withComments()
 *   dan withActivities(). Komentar yang dikirim sudah disaring controller sesuai role
 *   (Employee hanya komentar publik), jadi Resource ini tidak memutuskan hak lihat.
 *
 * Path lampiran tidak pernah dikirim; cukup has_attachment (lampiran hanya lewat website).
 * Tanggal memakai ISO 8601 dengan offset zona waktu aplikasi (Asia/Jakarta, +07:00).
 *
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    /** @var Collection<int, \App\Models\TicketComment>|null */
    private ?Collection $comments = null;

    /** @var Collection<int, \App\Models\TicketActivity>|null */
    private ?Collection $activities = null;

    /**
     * @param  Collection<int, \App\Models\TicketComment>  $comments
     */
    public function withComments(Collection $comments): static
    {
        $this->comments = $comments;

        return $this;
    }

    /**
     * @param  Collection<int, \App\Models\TicketActivity>  $activities
     */
    public function withActivities(Collection $activities): static
    {
        $this->activities = $activities;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_number' => $this->ticket_number,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'priority' => $this->priority->value,
            'priority_label' => $this->priority->label(),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
            ]),
            'reporter' => $this->whenLoaded('reporter', fn () => $this->personSummary($this->reporter)),
            'technician' => $this->whenLoaded('technician', fn () => $this->personSummary($this->technician)),
            'has_attachment' => $this->attachment_path !== null,
            'resolution_note' => $this->resolution_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),

            // Hanya muncul di endpoint detail
            'comments' => $this->when(
                $this->comments !== null,
                fn () => TicketCommentResource::collection($this->comments),
            ),
            'activities' => $this->when(
                $this->activities !== null,
                fn () => TicketActivityResource::collection($this->activities),
            ),
            // Riwayat penugasan: hanya jika controller Manager me-load relasi assignments
            'assignments' => TicketAssignmentResource::collection($this->whenLoaded('assignments')),
        ];
    }

    /**
     * Ringkasan orang (pelapor/Technician): tanpa email agar data pribadi tidak menyebar.
     *
     * @return array{id: int, name: string}|null
     */
    private function personSummary(?\App\Models\User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'name' => $user->name];
    }
}
