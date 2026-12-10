<?php

namespace App\Http\Controllers\Employee;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Services\EmployeeDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard Employee: ringkasan jumlah tiket per status dan tiket terbaru.
 *
 * Akses dibatasi middleware role:employee di routes/web.php.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly EmployeeDashboardService $dashboard,
    ) {}

    public function __invoke(Request $request): View
    {
        $employee = $request->user();
        $counts = $this->dashboard->statusCounts($employee);

        return view('employee.dashboard', [
            'counts' => $counts,
            'total' => array_sum($counts),
            'statuses' => TicketStatus::cases(),
            'recentTickets' => $this->dashboard->recentTickets($employee),
        ]);
    }
}
