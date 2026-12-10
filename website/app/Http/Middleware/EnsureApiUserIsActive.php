<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak request API dari akun yang sudah dinonaktifkan.
 *
 * Dipasang setelah auth:sanctum. Token milik akun nonaktif langsung dicabut
 * agar tidak bisa dipakai lagi meskipun belum kedaluwarsa.
 */
class EnsureApiUserIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            // Cabut semua token akun ini
            $user->tokens()->delete();

            return response()->json([
                'message' => 'Akun Anda sudah dinonaktifkan. Hubungi Manager.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
