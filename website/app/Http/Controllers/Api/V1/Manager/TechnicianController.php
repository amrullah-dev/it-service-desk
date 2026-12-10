<?php

namespace App\Http\Controllers\Api\V1\Manager;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/manager/technicians — daftar Technician beserta beban kerja.
 *
 * Dipakai klien (misalnya MCP tool kelola_penugasan_tiket) untuk memilih technician_id.
 * ?active=1 hanya menampilkan Technician aktif (yang bisa ditugaskan).
 * Akun yang sudah dihapus (soft delete) tidak ikut.
 */
class TechnicianController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'active' => ['nullable', 'boolean'],
        ]);

        $technicians = User::query()
            ->where('role', UserRole::Technician)
            ->when(
                array_key_exists('active', $validated) && $validated['active'] !== null,
                fn ($query) => $query->where('is_active', (bool) $validated['active']),
            )
            // Jumlah tiket yang sedang dipegang (assigned + in_progress)
            ->withCount([
                'assignedTickets as active_tickets_count' => fn ($query) => $query->whereIn(
                    'status',
                    [TicketStatus::Assigned, TicketStatus::InProgress],
                ),
            ])
            ->orderBy('name')
            ->get();

        $data = $technicians->map(fn (User $technician) => [
            'id' => $technician->id,
            'name' => $technician->name,
            'email' => $technician->email,
            'is_active' => $technician->is_active,
            'active_tickets_count' => (int) $technician->active_tickets_count,
        ]);

        return $this->respond($data, 'Daftar Technician.');
    }
}
