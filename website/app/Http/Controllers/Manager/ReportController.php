<?php

namespace App\Http\Controllers\Manager;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manager\ReportFilterRequest;
use App\Services\ManagerReportService;
use Illuminate\View\View;

/**
 * Laporan layanan IT untuk Manager.
 *
 * Akses dibatasi middleware role:manager di routes/web.php.
 */
class ReportController extends Controller
{
    public function __invoke(ReportFilterRequest $request, ManagerReportService $reports): View
    {
        [$start, $end] = $reports->resolveRange($request->validated('from'), $request->validated('to'));

        return view('manager.reports.index', [
            'report' => $reports->build($start, $end),
            'start' => $start,
            'end' => $end,
            'statuses' => TicketStatus::cases(),
            'priorities' => TicketPriority::cases(),
        ]);
    }
}
