<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Mengisi empat kategori awal yang sudah disepakati.
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Hardware' => 'Kendala perangkat keras: komputer, laptop, printer, dan periferal.',
            'Software' => 'Kendala aplikasi, instalasi, lisensi, dan sistem operasi.',
            'Network' => 'Kendala koneksi internet, jaringan kantor, Wi-Fi, dan VPN.',
            'Account & Access' => 'Kendala akun, password, dan hak akses sistem.',
        ];

        foreach ($categories as $name => $description) {
            // firstOrCreate: aman dijalankan berulang, tidak membuat data ganda
            // dan tidak menimpa perubahan yang dibuat Manager
            Category::firstOrCreate(
                ['name' => $name],
                ['description' => $description, 'is_active' => true],
            );
        }
    }
}
