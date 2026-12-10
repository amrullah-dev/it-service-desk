<?php

namespace App\Http\Controllers\Manager;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\UserManagementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manager\UserRequest;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Kelola akun Employee/Technician oleh Manager: daftar, tambah, detail, edit, aktif/nonaktif, hapus.
 * Hapus memakai soft delete agar riwayat tiket tetap utuh.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $users,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in([UserRole::Employee->value, UserRole::Technician->value])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        return view('manager.users.index', [
            'users' => $this->users->search($filters),
            'filters' => $filters,
            'roles' => UserManagementService::MANAGEABLE_ROLES,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('manager.users.create', [
            'user' => new User(['role' => UserRole::Employee]),
            'roles' => UserManagementService::MANAGEABLE_ROLES,
            'roleLocked' => false,
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $user = $this->users->create($request->safe()->only(['name', 'email', 'role', 'password']));

        return redirect()
            ->route('manager.users.show', $user)
            ->with('success', "Akun {$user->name} berhasil dibuat. Serahkan password awal kepada pengguna secara langsung.");
    }

    public function show(User $user): View
    {
        Gate::authorize('manage', $user);

        $isTechnician = $user->hasRole(UserRole::Technician);
        $relation = $isTechnician ? $user->assignedTickets() : $user->reportedTickets();

        return view('manager.users.show', [
            'user' => $user,
            'isTechnician' => $isTechnician,
            'summary' => $this->users->ticketSummary($user),
            'statuses' => TicketStatus::cases(),
            'recentTickets' => $relation->with('category')->latest()->latest('id')->limit(5)->get(),
            'blockers' => $this->users->deletionBlockers($user),
        ]);
    }

    public function edit(User $user): View
    {
        Gate::authorize('manage', $user);

        return view('manager.users.edit', [
            'user' => $user,
            'roles' => UserManagementService::MANAGEABLE_ROLES,
            'roleLocked' => $this->users->hasTicketHistory($user),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);

        try {
            $this->users->update($user, $request->safe()->only(['name', 'email', 'role', 'password']));
        } catch (UserManagementException $e) {
            return back()->withInput($request->except(['password', 'password_confirmation']))->with('error', $e->getMessage());
        }

        $message = $request->filled('password')
            ? "Akun {$user->name} diperbarui dan password direset. Token API lama sudah dicabut."
            : "Akun {$user->name} berhasil diperbarui.";

        return redirect()->route('manager.users.show', $user)->with('success', $message);
    }

    /**
     * Aktifkan atau nonaktifkan akun (PATCH /manager/users/{user}/status).
     */
    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);

        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $active = (bool) $validated['is_active'];

        try {
            $this->users->setActive($user, $active);
        } catch (UserManagementException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('manager.users.show', $user)
            ->with('success', $active ? "Akun {$user->name} diaktifkan." : "Akun {$user->name} dinonaktifkan.");
    }

    /**
     * Hapus akun dengan soft delete (DELETE /manager/users/{user}).
     */
    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        try {
            $this->users->delete($user);
        } catch (UserManagementException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('manager.users.index')
            ->with('success', "Akun {$user->name} berhasil dihapus. Riwayat tiketnya tetap tersimpan.");
    }
}
