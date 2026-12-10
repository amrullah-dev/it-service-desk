<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Titik masuk /dashboard: arahkan pengguna ke dashboard sesuai role-nya.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // Role diambil dari user yang terautentikasi di server, bukan dari input
        $routeName = match ($request->user()->role) {
            UserRole::Employee => 'employee.dashboard',
            UserRole::Technician => 'technician.dashboard',
            UserRole::Manager => 'manager.dashboard',
        };

        return redirect()->route($routeName);
    }
}
