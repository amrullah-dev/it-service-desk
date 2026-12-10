<?php

namespace App\Http\Controllers\Manager;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Services\ManagerDashboardService;
use Illuminate\View\View;

/**
 * Dashboard Manager: jumlah seluruh tiket per status, tiket yang perlu penugasan,
 * dan beban kerja Technician.
 *
 * Akses dibatasi middleware role:manager di routes/web.php.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly ManagerDashboardService $dashboard,
    ) {}

    public function __invoke(): View
    {
        $counts = $this->dashboard->statusCounts();

        return view('manager.dashboard', [
            'counts' => $counts,
            'total' => array_sum($counts),
            'statuses' => TicketStatus::cases(),
            'unassignedTickets' => $this->dashboard->unassignedQueue(),
            'workload' => $this->dashboard->technicianWorkload(),
        ]);
    }
}
