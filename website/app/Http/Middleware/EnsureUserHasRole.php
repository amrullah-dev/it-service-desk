<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi route hanya untuk role tertentu.
 *
 * Pemakaian di route: ->middleware('role:manager')
 * atau beberapa role:  ->middleware('role:manager,technician')
 */
class EnsureUserHasRole
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        // Ubah parameter string menjadi enum; nilai salah ketik langsung error saat development
        $allowedRoles = array_map(
            fn (string $role): UserRole => UserRole::from($role),
            $roles,
        );

        // Role dibaca dari database lewat user terautentikasi, tidak dari input request
        if ($user === null || ! in_array($user->role, $allowedRoles, true)) {
            abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
