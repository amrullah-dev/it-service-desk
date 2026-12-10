<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengeluarkan pengguna yang akunnya dinonaktifkan saat masih login.
 *
 * Login sudah menolak akun nonaktif, tetapi session yang sudah berjalan
 * perlu dicek di setiap request agar penonaktifan oleh Manager langsung berlaku.
 */
class EnsureUserIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Tamu atau akun aktif: lanjutkan seperti biasa
        if ($user === null || $user->is_active) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->withErrors(['email' => 'Akun Anda sudah dinonaktifkan. Hubungi Manager.']);
    }
}
