<?php

namespace Tests\Feature\Console;

use App\Console\Commands\McpTokenCommand;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * php artisan mcp:token: token Sanctum untuk mcp-server + perintah claude mcp add dan JSON.
 */
class McpTokenCommandTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['env'] = 'local';
        config(['seed.manager.email' => 'manager-uji-mcp-token@itservicedesk.test']);

        // Akun seeder yang dipakai command (dibuat bila belum ada di database dev)
        foreach ([
            'employee1@itservicedesk.test' => UserRole::Employee,
            'technician1@itservicedesk.test' => UserRole::Technician,
            'manager-uji-mcp-token@itservicedesk.test' => UserRole::Manager,
        ] as $email => $role) {
            User::query()->where('email', $email)->exists() || User::factory()->create(['email' => $email, 'role' => $role]);
            User::query()->where('email', $email)->update(['is_active' => true]);
        }
    }

    protected function tearDown(): void
    {
        $this->app['env'] = 'testing';

        parent::tearDown();
    }

    /** Jalankan command dan kembalikan [kode keluar, output]. */
    private function runCommand(array $arguments): array
    {
        $code = Artisan::call('mcp:token', $arguments);

        return [$code, Artisan::output()];
    }

    public function test_creates_token_for_role_and_prints_claude_command_and_json(): void
    {
        foreach (['employee' => 'employee1@itservicedesk.test', 'technician' => 'technician1@itservicedesk.test', 'manager' => 'manager-uji-mcp-token@itservicedesk.test'] as $role => $email) {
            $user = User::query()->where('email', $email)->firstOrFail();

            [$code, $output] = $this->runCommand(['role' => $role]);

            $this->assertSame(0, $code, $output);
            $token = $user->tokens()->where('name', McpTokenCommand::TOKEN_NAME)->sole();
            $this->assertNotNull($token->expires_at);
            $this->assertEqualsWithDelta(now()->addMinutes(config('sanctum.expiration'))->timestamp, $token->expires_at->timestamp, 5);

            // Token yang dicetak memang token yang tersimpan (Sanctum menyimpan hash-nya)
            $this->assertMatchesRegularExpression('#claude mcp add --transport http itsd http://127\.0\.0\.1:8100/ --header "Authorization: Bearer (\d+\|\S+)"#', $output);
            preg_match('#Bearer (\d+\|[^"\s]+)#', $output, $m);
            $this->assertSame($token->id, PersonalAccessToken::findToken($m[1])?->id);

            // Blok JSON valid dengan format mcpServers
            $json = json_decode(substr($output, strpos($output, '{')), true);
            $this->assertSame('http', $json['mcpServers']['itsd']['type']);
            $this->assertSame('http://127.0.0.1:8100/', $json['mcpServers']['itsd']['url']);
            $this->assertSame('Bearer '.$m[1], $json['mcpServers']['itsd']['headers']['Authorization']);
            $this->assertStringContainsString("role: {$role}", $output);
        }
    }

    public function test_revokes_previous_cli_tokens_unless_keep_is_given(): void
    {
        $user = User::query()->where('email', 'employee1@itservicedesk.test')->firstOrFail();
        $other = $user->createToken('postman')->accessToken; // token lain tidak boleh tersentuh

        $this->runCommand(['role' => 'employee']);
        $this->runCommand(['role' => 'employee']);
        $this->assertSame(1, $user->tokens()->where('name', McpTokenCommand::TOKEN_NAME)->count());

        $this->runCommand(['role' => 'employee', '--keep' => true]);
        $this->assertSame(2, $user->tokens()->where('name', McpTokenCommand::TOKEN_NAME)->count());
        $this->assertNotNull(PersonalAccessToken::find($other->id));
    }

    public function test_email_option_and_custom_url_and_name(): void
    {
        $user = User::factory()->technician()->create();

        [$code, $output] = $this->runCommand(['--email' => $user->email, '--url' => 'https://contoh.trycloudflare.com/', '--name' => 'itsd-tunnel']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('role: technician', $output);
        $this->assertStringContainsString('claude mcp add --transport http itsd-tunnel https://contoh.trycloudflare.com/', $output);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_rejects_unknown_role_missing_or_inactive_account(): void
    {
        [$code, $output] = $this->runCommand(['role' => 'admin']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('tidak dikenal', $output);

        [$code, $output] = $this->runCommand(['--email' => 'tidak-ada@itservicedesk.test']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('tidak ditemukan', $output);

        $inactive = User::factory()->inactive()->create();
        [$code, $output] = $this->runCommand(['--email' => $inactive->email]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('nonaktif', $output);
        $this->assertSame(0, $inactive->tokens()->count());
    }

    public function test_refuses_to_run_outside_local_environment(): void
    {
        $this->app['env'] = 'production';
        $user = User::query()->where('email', 'employee1@itservicedesk.test')->firstOrFail();
        $before = $user->tokens()->count();

        [$code, $output] = $this->runCommand(['role' => 'employee']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('APP_ENV=local', $output);
        $this->assertSame($before, $user->tokens()->count());
    }
}
