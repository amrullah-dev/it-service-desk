<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employee\DashboardController as EmployeeDashboardController;
use App\Http\Controllers\Employee\TicketCommentController as EmployeeTicketCommentController;
use App\Http\Controllers\Employee\TicketController as EmployeeTicketController;
use App\Http\Controllers\Manager\CategoryController;
use App\Http\Controllers\Manager\DashboardController as ManagerDashboardController;
use App\Http\Controllers\Manager\ReportController as ManagerReportController;
use App\Http\Controllers\Manager\TicketController as ManagerTicketController;
use App\Http\Controllers\Manager\TicketWorkflowController as ManagerTicketWorkflowController;
use App\Http\Controllers\Manager\UserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Technician\DashboardController as TechnicianDashboardController;
use App\Http\Controllers\Technician\TicketCommentController as TechnicianTicketCommentController;
use App\Http\Controllers\Technician\TicketController as TechnicianTicketController;
use App\Http\Controllers\Technician\TicketHandlingController as TechnicianTicketHandlingController;
use App\Http\Controllers\TicketAttachmentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Halaman utama
|--------------------------------------------------------------------------
| Tamu diarahkan ke login (oleh middleware auth), pengguna login ke dashboard.
*/
Route::redirect('/', '/dashboard');

/*
|--------------------------------------------------------------------------
| Autentikasi (khusus tamu)
|--------------------------------------------------------------------------
| Tidak ada registrasi mandiri: akun dibuat oleh Manager.
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

/*
|--------------------------------------------------------------------------
| Area pengguna terautentikasi
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Mengarahkan ke dashboard sesuai role
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Notifikasi lonceng milik sendiri (semua role); feed dipanggil polling JavaScript tiap 30 detik
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])
        ->middleware('throttle:30,1')
        ->name('notifications.feed');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
        ->whereUuid('notification')
        ->name('notifications.read');

    // Unduh lampiran tiket; hak akses dicek TicketPolicy (semua role)
    Route::get('/tickets/{ticket}/attachment', TicketAttachmentController::class)->name('tickets.attachment');

    // Area Employee
    Route::middleware('role:employee')->prefix('employee')->name('employee.')->group(function () {
        // Ringkasan tiket milik sendiri
        Route::get('/dashboard', EmployeeDashboardController::class)->name('dashboard');

        // Tiket milik Employee: index, create, store, show, edit, update (tanpa destroy)
        Route::resource('tickets', EmployeeTicketController::class)->except('destroy');
        Route::post('/tickets/{ticket}/cancel', [EmployeeTicketController::class, 'cancel'])->name('tickets.cancel');

        // Komentar publik pada tiket milik sendiri
        Route::post('/tickets/{ticket}/comments', [EmployeeTicketCommentController::class, 'store'])->name('tickets.comments.store');
    });

    // Area Technician
    Route::middleware('role:technician')->prefix('technician')->name('technician.')->group(function () {
        // Ringkasan dan antrean tiket yang ditugaskan
        Route::get('/dashboard', TechnicianDashboardController::class)->name('dashboard');

        // Tiket yang ditugaskan: daftar dan detail
        Route::get('/tickets', [TechnicianTicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/{ticket}', [TechnicianTicketController::class, 'show'])->name('tickets.show');

        // Aksi penanganan: assigned -> in_progress -> resolved
        Route::post('/tickets/{ticket}/start', [TechnicianTicketHandlingController::class, 'start'])->name('tickets.start');
        Route::post('/tickets/{ticket}/resolve', [TechnicianTicketHandlingController::class, 'resolve'])->name('tickets.resolve');

        // Komentar publik atau catatan internal
        Route::post('/tickets/{ticket}/comments', [TechnicianTicketCommentController::class, 'store'])->name('tickets.comments.store');
    });

    // Area Manager
    Route::middleware('role:manager')->prefix('manager')->name('manager.')->group(function () {
        // Ringkasan seluruh tiket, antrean penugasan, dan beban kerja Technician
        Route::get('/dashboard', ManagerDashboardController::class)->name('dashboard');

        // Monitoring seluruh tiket: daftar (filter/cari) dan detail
        Route::get('/tickets', [ManagerTicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/{ticket}', [ManagerTicketController::class, 'show'])->name('tickets.show');

        // Workflow: tugaskan/ganti Technician dan ubah prioritas
        Route::post('/tickets/{ticket}/assign', [ManagerTicketWorkflowController::class, 'assign'])->name('tickets.assign');
        Route::patch('/tickets/{ticket}/priority', [ManagerTicketWorkflowController::class, 'updatePriority'])->name('tickets.priority');

        // Laporan layanan (rentang tanggal lewat query string)
        Route::get('/reports', ManagerReportController::class)->name('reports.index');

        // Kelola akun Employee/Technician (tanpa hapus; akun dinonaktifkan)
        Route::resource('users', UserController::class);
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');

        // CRUD kategori (tanpa halaman detail): index, create, store, edit, update, destroy
        Route::resource('categories', CategoryController::class)->except('show');
    });
});
