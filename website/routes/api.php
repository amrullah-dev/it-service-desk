<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\Employee\TicketCommentController as EmployeeTicketCommentController;
use App\Http\Controllers\Api\V1\Employee\TicketController as EmployeeTicketController;
use App\Http\Controllers\Api\V1\Manager\CategoryController as ManagerCategoryController;
use App\Http\Controllers\Api\V1\Manager\ReportController as ManagerReportController;
use App\Http\Controllers\Api\V1\Manager\TechnicianController as ManagerTechnicianController;
use App\Http\Controllers\Api\V1\Manager\TicketController as ManagerTicketController;
use App\Http\Controllers\Api\V1\Manager\UserController as ManagerUserController;
use App\Http\Controllers\Api\V1\Technician\TicketCommentController as TechnicianTicketCommentController;
use App\Http\Controllers\Api\V1\Technician\TicketController as TechnicianTicketController;
use App\Http\Controllers\Api\V1\Technician\TicketHandlingController as TechnicianTicketHandlingController;
use App\Http\Controllers\Api\V1\TicketTimelineController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| REST API v1
|--------------------------------------------------------------------------
| Semua route di file ini otomatis diawali /api, lalu dikelompokkan ke /v1.
| Autentikasi memakai Laravel Sanctum Bearer Token (header Authorization).
| Format respons: {"data": ..., "message": ...}; daftar berhalaman menambah "meta".
*/
Route::prefix('v1')->name('api.v1.')->group(function () {

    // Login tidak memerlukan token; rate limit ada di LoginRequest
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

    // Route di bawah ini wajib Bearer Token valid dari akun yang masih aktif
    Route::middleware(['auth:sanctum', 'active.api'])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        /*
        | Employee — tiket milik sendiri.
        | {ticket} berupa ID angka (tanpa route model binding): controller mencarinya
        | di antara tiket milik user sendiri, sehingga tiket orang lain dibalas 404.
        */
        Route::middleware('role:employee')->prefix('employee')->name('employee.')->whereNumber('ticket')->group(function () {
            Route::get('/tickets', [EmployeeTicketController::class, 'index'])->name('tickets.index');
            Route::post('/tickets', [EmployeeTicketController::class, 'store'])->name('tickets.store');
            Route::get('/tickets/{ticket}', [EmployeeTicketController::class, 'show'])->name('tickets.show');
            Route::put('/tickets/{ticket}', [EmployeeTicketController::class, 'update'])->name('tickets.update');
            Route::post('/tickets/{ticket}/cancel', [EmployeeTicketController::class, 'cancel'])->name('tickets.cancel');
            Route::post('/tickets/{ticket}/comments', [EmployeeTicketCommentController::class, 'store'])->name('tickets.comments.store');
        });

        /*
        | Technician — tiket yang sedang ditugaskan kepadanya (selain itu 404).
        | PATCH handling: {"action": "start"} atau {"action": "note", "note": "..."}.
        */
        Route::middleware('role:technician')->prefix('technician')->name('technician.')->whereNumber('ticket')->group(function () {
            Route::get('/tickets', [TechnicianTicketController::class, 'index'])->name('tickets.index');
            Route::get('/tickets/{ticket}', [TechnicianTicketController::class, 'show'])->name('tickets.show');
            Route::patch('/tickets/{ticket}/handling', [TechnicianTicketHandlingController::class, 'update'])->name('tickets.handling');
            Route::post('/tickets/{ticket}/resolve', [TechnicianTicketHandlingController::class, 'resolve'])->name('tickets.resolve');
            Route::post('/tickets/{ticket}/comments', [TechnicianTicketCommentController::class, 'store'])->name('tickets.comments.store');
        });

        /*
        | Manager — monitoring seluruh tiket, penugasan, Technician, dan laporan.
        */
        Route::middleware('role:manager')->prefix('manager')->name('manager.')->whereNumber(['ticket', 'category', 'user'])->group(function () {
            Route::get('/tickets', [ManagerTicketController::class, 'index'])->name('tickets.index');
            Route::get('/tickets/{ticket}', [ManagerTicketController::class, 'show'])->name('tickets.show');
            Route::post('/tickets/{ticket}/assign', [ManagerTicketController::class, 'assign'])->name('tickets.assign');
            Route::get('/technicians', [ManagerTechnicianController::class, 'index'])->name('technicians.index');
            Route::get('/reports', ManagerReportController::class)->name('reports.index');

            // Kelola kategori: DELETE menghapus jika belum dipakai tiket, selain itu menonaktifkan
            Route::get('/categories', [ManagerCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [ManagerCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [ManagerCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{category}', [ManagerCategoryController::class, 'destroy'])->name('categories.destroy');

            // Kelola akun Employee/Technician: DELETE = soft delete (ditolak jika masih ada tiket aktif)
            Route::get('/users', [ManagerUserController::class, 'index'])->name('users.index');
            Route::post('/users', [ManagerUserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}', [ManagerUserController::class, 'show'])->name('users.show');
            Route::put('/users/{user}', [ManagerUserController::class, 'update'])->name('users.update');
            Route::patch('/users/{user}/status', [ManagerUserController::class, 'updateStatus'])->name('users.status');
            Route::delete('/users/{user}', [ManagerUserController::class, 'destroy'])->name('users.destroy');
        });

        /*
        | Shared — semua role. Hak lihat tiket tetap dicek per role di controller.
        */
        Route::whereNumber('ticket')->group(function () {
            Route::get('/tickets/{ticket}/comments', [TicketTimelineController::class, 'comments'])->name('tickets.comments.index');
            Route::get('/tickets/{ticket}/activities', [TicketTimelineController::class, 'activities'])->name('tickets.activities.index');
        });
        Route::get('/categories/active', [CategoryController::class, 'active'])->name('categories.active');
    });
});
