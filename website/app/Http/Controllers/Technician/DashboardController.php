<?php

namespace App\Http\Controllers\Technician;

use App\Http\Controllers\Controller;
use App\Services\TechnicianDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard Technician: jumlah tiket per status dan antrean tiket aktif.
 *
 * Akses dibatasi middleware role:technician di routes/web.php.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly TechnicianDashboardService $dashboard,
    ) {}

    public function __invoke(Request $request): View
    {
        $technician = $request->user();

        return view('technician.dashboard', [
            'counts' => $this->dashboard->statusCounts($technician),
            'statuses' => TechnicianDashboardService::COUNTED_STATUSES,
            'activeTickets' => $this->dashboard->activeQueue($technician),
        ]);
    }
}
