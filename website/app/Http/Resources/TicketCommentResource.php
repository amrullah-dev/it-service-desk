<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk data satu komentar tiket di REST API.
 *
 * Resource ini tidak menyaring catatan internal: controller hanya boleh mengirim
 * komentar yang memang boleh dilihat role tersebut (Employee: publicComments()).
 *
 * @mixin \App\Models\TicketComment
 */
class TicketCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'message' => $this->message,
            'is_internal' => $this->is_internal,
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'role' => $this->user->role->value,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
