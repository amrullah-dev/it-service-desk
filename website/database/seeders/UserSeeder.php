<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Membuat akun Manager pertama dan (khusus local) akun contoh.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedManager();

        // Akun contoh hanya untuk pengembangan lokal, tidak pernah di produksi
        if (app()->environment('local')) {
            $this->seedSampleAccounts();
        }
    }

    /**
     * Akun Manager pertama. Kredensial wajib diisi di .env.
     */
    private function seedManager(): void
    {
        $email = config('seed.manager.email');
        $password = config('seed.manager.password');

        // Gagal dengan pesan jelas daripada membuat akun tanpa password yang benar
        if (empty($email) || empty($password)) {
            throw new RuntimeException(
                'SEED_MANAGER_EMAIL dan SEED_MANAGER_PASSWORD wajib diisi di .env sebelum menjalankan seeder.'
            );
        }

        // firstOrCreate: jika akun sudah ada, password tidak ditimpa
        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => config('seed.manager.name'),
                'password' => $password, // di-hash otomatis oleh cast 'hashed'
                'role' => UserRole::Manager,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
    }

    /**
     * Dua Employee dan dua Technician contoh untuk mencoba login tiap role.
     */
    private function seedSampleAccounts(): void
    {
        $password = config('seed.sample_password');

        if (empty($password)) {
            throw new RuntimeException(
                'SEED_SAMPLE_PASSWORD wajib diisi di .env untuk membuat akun contoh.'
            );
        }

        $accounts = [
            ['name' => 'Employee Satu', 'email' => 'employee1@itservicedesk.test', 'role' => UserRole::Employee],
            ['name' => 'Employee Dua', 'email' => 'employee2@itservicedesk.test', 'role' => UserRole::Employee],
            ['name' => 'Technician Satu', 'email' => 'technician1@itservicedesk.test', 'role' => UserRole::Technician],
            ['name' => 'Technician Dua', 'email' => 'technician2@itservicedesk.test', 'role' => UserRole::Technician],
        ];

        foreach ($accounts as $account) {
            User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => $password,
                    'role' => $account['role'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                ],
            );
        }
    }
}
