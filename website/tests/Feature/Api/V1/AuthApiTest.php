<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Pengujian endpoint autentikasi API v1 (Sanctum Bearer Token).
 *
 * Memakai DatabaseTransactions agar data pengembangan tidak terhapus.
 */
class AuthApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('salah-api@example.test|127.0.0.1');
    }

    /**
     * Login lewat API dan kembalikan plain text token.
     */
    private function loginAndGetToken(User $user, string $password = 'rahasia-test'): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertOk()->json('data.token');
    }

    /**
     * Guard Sanctum menyimpan user di memori selama satu test;
     * reset agar request berikutnya benar-benar memeriksa token lagi.
     */
    private function resetAuth(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_active_user_receives_token_in_envelope_format(): void
    {
        $user = User::factory()->technician()->create(['password' => 'rahasia-test']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'rahasia-test',
            'device_name' => 'mcp-server',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'email', 'role', 'is_active']],
                'message',
            ])
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.role', 'technician')
            ->assertJsonMissingPath('data.user.password');

        // Token tersimpan dengan nama perangkat dan masa berlaku 24 jam
        $token = PersonalAccessToken::where('tokenable_id', $user->id)->sole();
        $this->assertSame('mcp-server', $token->name);
        $this->assertEqualsWithDelta(now()->addDay()->timestamp, $token->expires_at->timestamp, 5);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-test']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password-salah',
        ])->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['email']]);
    }

    public function test_inactive_user_cannot_get_token(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'rahasia-test']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'rahasia-test',
        ])->assertUnprocessable();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_api_errors_are_json_even_without_accept_header(): void
    {
        // post() biasa (bukan postJson) tanpa header Accept: application/json
        $this->post('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['email', 'password']]);
    }

    public function test_me_returns_identity_of_token_owner(): void
    {
        $user = User::factory()->manager()->create(['password' => 'rahasia-test']);
        $token = $this->loginAndGetToken($user);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role', 'manager');
    }

    public function test_me_without_token_returns_401_json(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-test']);
        $token = $this->loginAndGetToken($user);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->resetAuth();

        // Token yang sama tidak bisa dipakai lagi
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-test']);
        $token = $this->loginAndGetToken($user);

        // Maju 25 jam: lewat dari masa berlaku 24 jam
        $this->travel(25)->hours();
        $this->resetAuth();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_token_of_deactivated_user_is_rejected_and_revoked(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-test']);
        $token = $this->loginAndGetToken($user);

        // Manager menonaktifkan akun setelah token diterbitkan
        $user->update(['is_active' => false]);
        $this->resetAuth();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertForbidden();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_api_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'salah-api@example.test',
                'password' => 'password-salah',
            ]);
        }

        $message = $this->postJson('/api/v1/auth/login', [
            'email' => 'salah-api@example.test',
            'password' => 'password-salah',
        ])->assertUnprocessable()->json('errors.email.0');

        $this->assertStringStartsWith('Terlalu banyak percobaan login', $message);
    }
}
