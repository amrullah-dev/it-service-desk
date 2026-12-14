<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Membuat token Sanctum baru untuk menghubungkan Claude Code (atau client MCP lain) ke mcp-server,
 * lalu mencetak perintah `claude mcp add` dan blok JSON siap salin.
 *
 * Tujuannya memperpanjang token 24 jam tanpa lewat Postman. Khusus pengembangan lokal:
 *
 *   php artisan mcp:token                       # role employee (akun employee1)
 *   php artisan mcp:token manager               # akun Manager pertama dari SEED_MANAGER_EMAIL
 *   php artisan mcp:token --email=user@contoh   # akun tertentu (role dibaca dari database)
 *
 * Keamanan:
 * - hanya jalan saat APP_ENV=local;
 * - token dibuat untuk akun yang benar-benar ada dan aktif, dan role-nya dibaca dari database;
 * - token CLI lama ("mcp-cli") milik akun itu dicabut dulu, supaya token yang beredar tidak menumpuk;
 * - token berlaku sesuai SANCTUM_EXPIRATION (bawaan 24 jam).
 */
class McpTokenCommand extends Command
{
    /** Nama token Sanctum yang dibuat command ini (dipakai untuk mencabut token lama). */
    public const TOKEN_NAME = 'mcp-cli';

    /** Akun seeder per role (UserSeeder); Manager memakai SEED_MANAGER_EMAIL. */
    private const SEED_ACCOUNTS = [
        'employee' => 'employee1@itservicedesk.test',
        'technician' => 'technician1@itservicedesk.test',
    ];

    protected $signature = 'mcp:token
        {role=employee : Role akun seeder: employee, technician, atau manager}
        {--email= : Pakai akun dengan email ini (role diambil dari database, argumen role diabaikan)}
        {--url=http://127.0.0.1:8100/ : URL MCP Server yang dicetak di perintah dan JSON}
        {--name=itsd : Nama server MCP di Claude Code}
        {--keep : Jangan cabut token mcp-cli lama milik akun ini}';

    protected $description = 'Buat token Sanctum untuk MCP Server dan cetak perintah claude mcp add + JSON (khusus local)';

    public function handle(): int
    {
        if (! $this->laravel->environment('local')) {
            $this->error('mcp:token hanya boleh dijalankan saat APP_ENV=local.');

            return self::FAILURE;
        }

        $user = $this->resolveUser();
        if ($user === null) {
            return self::FAILURE;
        }

        $revoked = $this->option('keep') ? 0 : $user->tokens()->where('name', self::TOKEN_NAME)->delete();

        $minutes = (int) config('sanctum.expiration', 1440);
        $expiresAt = $minutes > 0 ? now()->addMinutes($minutes) : null;
        $token = $user->createToken(self::TOKEN_NAME, ['*'], $expiresAt)->plainTextToken;

        $this->printResult($user, $token, $expiresAt?->toDateTimeString(), $revoked);

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $email = $this->option('email');

        if ($email === null) {
            $role = strtolower((string) $this->argument('role'));
            if (UserRole::tryFrom($role) === null) {
                $this->error("Role \"{$role}\" tidak dikenal. Pilihan: employee, technician, manager.");

                return null;
            }

            $email = $role === UserRole::Manager->value ? config('seed.manager.email') : self::SEED_ACCOUNTS[$role];
        }

        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $this->error("Akun {$email} tidak ditemukan. Jalankan `php artisan db:seed` lebih dulu atau pakai --email.");

            return null;
        }

        if (! $user->is_active) {
            $this->error("Akun {$email} sedang nonaktif; aktifkan dulu lewat menu Pengguna.");

            return null;
        }

        return $user;
    }

    private function printResult(User $user, string $token, ?string $expiresAt, int $revoked): void
    {
        $url = (string) $this->option('url');
        $name = (string) $this->option('name');

        $this->info("Token MCP dibuat untuk {$user->name} <{$user->email}> (role: {$user->role->value}).");
        $this->line('Berlaku sampai: '.($expiresAt ?? 'tanpa batas (SANCTUM_EXPIRATION=0)'));
        if ($revoked > 0) {
            $this->line("Token mcp-cli lama yang dicabut: {$revoked}");
        }
        $this->warn('Perlakukan token seperti password: jangan dibagikan atau di-commit.');

        $this->newLine();
        $this->line('<comment>Claude Code</comment> (jalankan dari folder proyek):');
        $this->line("claude mcp remove {$name}");
        $this->line("claude mcp add --transport http {$name} {$url} --header \"Authorization: Bearer {$token}\"");

        $this->newLine();
        $this->line('<comment>JSON</comment> (format mcpServers, misalnya untuk .mcp.json atau client lain):');
        $this->line(json_encode([
            'mcpServers' => [
                $name => [
                    'type' => 'http',
                    'url' => $url,
                    'headers' => ['Authorization' => "Bearer {$token}"],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
