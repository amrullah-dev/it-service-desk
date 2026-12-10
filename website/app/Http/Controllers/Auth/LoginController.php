<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Login dan logout website menggunakan session.
 */
class LoginController extends Controller
{
    /**
     * Tampilkan form login.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Proses login. Validasi, rate limit, dan cek akun aktif ada di LoginRequest.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Buat ulang session ID untuk mencegah session fixation
        $request->session()->regenerate();

        // Kembali ke halaman yang tadi diminta, atau ke dashboard sesuai role
        return redirect()->intended(route('dashboard'));
    }

    /**
     * Logout dan hapus session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        // Hapus data session dan buat token CSRF baru
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
