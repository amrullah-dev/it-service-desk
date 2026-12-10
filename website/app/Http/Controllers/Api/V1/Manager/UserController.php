<?php

namespace App\Http\Controllers\Api\V1\Manager;

use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Manager\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\Ticket;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * REST API kelola akun Employee/Technician oleh Manager (/api/v1/manager/users).
 *
 * Aturan bisnis di UserManagementService (sama dengan website):
 * - akun Manager tidak dikelola di sini (dibalas 404);
 * - nonaktifkan Technician ditolak selama masih memegang tiket aktif;
 * - hapus = soft delete, ditolak selama masih ada tiket aktif yang dipegang atau dilaporkan.
 * Penolakan dari service dibalas 422 {"message": "..."}.
 */
class UserController extends ApiController
{
    public function __construct(
        private readonly UserManagementService $users,
    ) {}

    /**
     * GET /manager/users?q=&role=employee|technician&status=active|inactive&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in([UserRole::Employee->value, UserRole::Technician->value])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $users = $this->users->search(
            array_intersect_key($validated, array_flip(['q', 'role', 'status'])),
            (int) ($validated['per_page'] ?? self::DEFAULT_PER_PAGE),
        );

        return $this->respondPaginated($users, UserResource::class, 'Daftar akun Employee dan Technician.');
    }

    /**
     * POST /manager/users — buat akun Employee/Technician dengan password awal.
     */
    public function store(UserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        $user = $this->users->create($request->safe()->only(['name', 'email', 'role', 'password']));

        return $this->respond(
            new UserResource($user),
            "Akun {$user->name} berhasil dibuat. Serahkan password awal kepada pengguna secara langsung.",
            Response::HTTP_CREATED,
        );
    }

    /**
     * GET /manager/users/{id} — profil, ringkasan tiket per status, dan tiket yang menahan penghapusan.
     */
    public function show(Request $request, int $user): JsonResponse
    {
        $user = $this->findManageableUser($request, $user);

        $blockers = $this->users->deletionBlockers($user);
        $ticketSummary = fn ($tickets) => $tickets->map(fn (Ticket $ticket) => [
            'id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'title' => $ticket->title,
            'status' => $ticket->status->value,
        ])->values();

        return $this->respond([
            ...(new UserResource($user))->resolve($request),
            'ticket_summary' => $this->users->ticketSummary($user),
            'can_be_deleted' => $blockers['handling']->isEmpty() && $blockers['reported']->isEmpty(),
            'deletion_blockers' => [
                // Tiket yang harus dialihkan ke Technician lain lebih dulu
                'handling' => $ticketSummary($blockers['handling']),
                // Tiket yang masih berjalan sebagai pelapor
                'reported' => $ticketSummary($blockers['reported']),
            ],
        ], "Detail akun {$user->name}.");
    }

    /**
     * PUT /manager/users/{id} — ubah nama, email, role (jika belum terkait tiket), reset password.
     */
    public function update(UserRequest $request, int $user): JsonResponse
    {
        $user = $this->findManageableUser($request, $user);

        $this->users->update($user, $request->safe()->only(['name', 'email', 'role', 'password']));

        $message = $request->filled('password')
            ? "Akun {$user->name} diperbarui dan password direset. Token API lama sudah dicabut."
            : "Akun {$user->name} berhasil diperbarui.";

        return $this->respond(new UserResource($user), $message);
    }

    /**
     * PATCH /manager/users/{id}/status — body {"is_active": true|false}.
     */
    public function updateStatus(Request $request, int $user): JsonResponse
    {
        $user = $this->findManageableUser($request, $user);

        $validated = $request->validate(
            ['is_active' => ['required', 'boolean']],
            ['is_active.required' => 'is_active wajib diisi (true/false).', 'is_active.boolean' => 'is_active harus true atau false.'],
        );
        $active = (bool) $validated['is_active'];

        $this->users->setActive($user, $active);

        return $this->respond(
            new UserResource($user),
            $active ? "Akun {$user->name} diaktifkan." : "Akun {$user->name} dinonaktifkan.",
        );
    }

    /**
     * DELETE /manager/users/{id} — soft delete. Riwayat tiket tetap tersimpan.
     */
    public function destroy(Request $request, int $user): JsonResponse
    {
        $user = $this->findManageableUser($request, $user);

        Gate::authorize('delete', $user);

        $this->users->delete($user);

        return $this->respond(null, "Akun {$user->name} berhasil dihapus. Riwayat tiketnya tetap tersimpan.");
    }

    /**
     * Cari akun Employee/Technician yang belum dihapus. Akun Manager (termasuk diri sendiri)
     * dan akun terhapus dibalas 404; UserPolicy::manage tetap dicek sebagai pengaman kedua.
     */
    private function findManageableUser(Request $request, int $id): User
    {
        $user = User::query()
            ->whereIn('role', UserManagementService::MANAGEABLE_ROLES)
            ->findOrFail($id);

        Gate::authorize('manage', $user);

        return $user;
    }
}
