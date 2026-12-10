<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\Response;

/**
 * Induk semua controller REST API v1.
 *
 * Menyeragamkan format respons sesuai keputusan proyek:
 * - sukses tunggal : {"data": ..., "message": "..."}
 * - daftar halaman : {"data": [...], "meta": {current_page, per_page, total, last_page}, "message": "..."}
 * Error tidak dibuat di sini; formatnya diatur di bootstrap/app.php.
 */
abstract class ApiController extends Controller
{
    // Jumlah item per halaman bila klien tidak mengirim ?per_page=
    public const DEFAULT_PER_PAGE = 15;

    // Batas atas per_page agar satu request tidak menarik data terlalu banyak
    public const MAX_PER_PAGE = 50;

    /**
     * Cari tiket yang boleh dilihat user ini, sesuai role dari database (bukan dari input):
     * - Employee   : hanya tiket yang ia laporkan
     * - Technician : hanya tiket yang sedang ditugaskan kepadanya
     * - Manager    : semua tiket
     * Tiket di luar itu dibalas 404 (keputusan Task 09) agar keberadaannya tidak bocor.
     * Aturan per role ada di Ticket::scopeVisibleTo; izin aksi tetap dicek lewat Gate.
     */
    protected function findVisibleTicket(User $user, int $id): Ticket
    {
        return Ticket::query()->visibleTo($user)->findOrFail($id);
    }

    /**
     * Respons sukses dengan envelope data/message.
     */
    protected function respond(mixed $data, string $message, int $status = Response::HTTP_OK): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'message' => $message,
        ], $status);
    }

    /**
     * Respons daftar berhalaman.
     *
     * @param  class-string<JsonResource>  $resourceClass  Resource yang membentuk setiap item
     */
    protected function respondPaginated(LengthAwarePaginator $paginator, string $resourceClass, string $message): JsonResponse
    {
        return response()->json([
            'data' => $resourceClass::collection($paginator->getCollection()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'message' => $message,
        ]);
    }
}
