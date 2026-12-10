<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder utama, dijalankan dengan: php artisan db:seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Urutan penting: kategori dulu, lalu akun pengguna
        $this->call([
            CategorySeeder::class,
            UserSeeder::class,
        ]);
    }
}
