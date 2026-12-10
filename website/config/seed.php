<?php

/**
 * Konfigurasi data awal untuk database seeder.
 *
 * Nilai diambil dari .env agar kredensial tidak tertulis di kode.
 * Seeder membaca lewat config('seed....'), bukan env() langsung,
 * supaya tetap berfungsi saat config di-cache.
 */
return [

    // Akun Manager pertama (wajib, sesuai rancangan: dibuat lewat Seeder)
    'manager' => [
        'name' => env('SEED_MANAGER_NAME', 'Manager IT'),
        'email' => env('SEED_MANAGER_EMAIL'),
        'password' => env('SEED_MANAGER_PASSWORD'),
    ],

    // Password untuk akun contoh Employee/Technician (hanya dibuat di environment local)
    'sample_password' => env('SEED_SAMPLE_PASSWORD'),

];
