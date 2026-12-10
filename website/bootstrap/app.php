<?php

use App\Exceptions\TicketActionNotAllowedException;
use App\Exceptions\UserManagementException;
use App\Http\Middleware\EnsureApiUserIsActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            // ->middleware('role:manager') untuk membatasi role (website dan API)
            'role' => EnsureUserHasRole::class,
            // Dipasang setelah auth:sanctum untuk menolak akun nonaktif di API
            'active.api' => EnsureApiUserIsActive::class,
        ]);

        // Cek akun masih aktif di setiap request website
        $middleware->web(append: [
            EnsureUserIsActive::class,
        ]);

        // Tamu yang membuka halaman website terlindungi diarahkan ke login.
        // Untuk API, null berarti tidak di-redirect: Laravel membalas 401 JSON
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('login')
        );

        // Pengguna yang sudah login dan membuka /login diarahkan ke dashboard
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Penolakan otorisasi tanpa alasan khusus (pesan bawaan Laravel berbahasa Inggris)
        // diganti pesan umum berbahasa Indonesia. Policy proyek sudah memberi alasan sendiri;
        // ini pengaman untuk Gate atau Policy baru yang lupa memberi pesan.
        $exceptions->map(function (AuthorizationException $e) {
            return $e->getMessage() === 'This action is unauthorized.'
                ? new AuthorizationException('Anda tidak memiliki izin untuk melakukan aksi ini.', $e->getCode(), $e)
                : $e;
        });

        // Semua error di /api/* selalu dibalas JSON ({"message": ..., "errors": ...}),
        // bukan halaman HTML, meskipun klien lupa mengirim header Accept: application/json
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        // Pelanggaran aturan bisnis dari Service (misalnya mengubah tiket yang bukan open)
        // dibalas 422 {"message": "..."} di API. Website tetap menangkapnya sendiri di controller.
        $exceptions->render(function (TicketActionNotAllowedException|UserManagementException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return null; // biarkan penanganan bawaan untuk website
        });

        // 404 di API: pesan umum, tanpa nama model atau ID (bawaan Laravel menyebut "App\Models\Ticket").
        // Tiket milik orang lain juga dibalas 404 agar keberadaannya tidak bisa ditebak.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Data tidak ditemukan.'], 404);
            }

            return null;
        });
    })->create();
