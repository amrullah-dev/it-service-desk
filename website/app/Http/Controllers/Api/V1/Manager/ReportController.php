<?php

namespace App\Http\Controllers\Api\V1\Manager;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Manager\ReportFilterRequest;
use App\Services\ManagerReportService;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/manager/reports?from=Y-m-d&to=Y-m-d — laporan layanan (MCP tool laporan_service_desk).
 *
 * Angka dihitung ManagerReportService, sama dengan halaman laporan website
 * (dasar: tiket yang dibuat dalam rentang; bawaan 30 hari terakhir).
 */
class ReportController extends ApiController
{
    public function __invoke(ReportFilterRequest $request, ManagerReportService $reports): JsonResponse
    {
        [$start, $end] = $reports->resolveRange($request->validated('from'), $request->validated('to'));

        $report = $reports->build($start, $end);

        return $this->respond([
            'period' => [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
            'total' => $report['total'],
            'by_status' => $report['byStatus'],
            'by_priority' => $report['byPriority'],
            'by_category' => $report['byCategory'],
            'technicians' => $report['technicians'],
        ], "Laporan layanan {$start->toDateString()} s.d. {$end->toDateString()}.");
    }
}
