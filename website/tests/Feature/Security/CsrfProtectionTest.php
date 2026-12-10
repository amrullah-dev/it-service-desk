<?php

namespace Tests\Feature\Security;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Proteksi CSRF pada form website (Task 10, Tahap B).
 *
 * Bawaan Laravel melewati cek CSRF saat menjalankan test (runningUnitTests()), sehingga
 * test biasa tidak pernah membuktikan CSRF aktif. Di sini middleware asli diganti subclass
 * yang menganggap aplikasi TIDAK sedang di-test, jadi cek token benar-benar dijalankan.
 */
class CsrfProtectionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Container memakai instance ini setiap kali middleware ValidateCsrfToken dibuat
        $this->app->instance(
            ValidateCsrfToken::class,
            new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
            {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            },
        );
    }

    public function test_web_forms_without_csrf_token_are_rejected_with_419(): void
    {
        $employee = User::factory()->create();
        $category = Category::factory()->create();

        // Login tanpa token
        $this->post(route('login'), ['email' => $employee->email, 'password' => 'salah'])->assertStatus(419);

        // Aksi setelah login tanpa token: buat tiket dan logout
        $this->actingAs($employee);
        $this->post(route('employee.tickets.store'), [
            'title' => 'Tanpa token', 'description' => 'x', 'category_id' => $category->id, 'priority' => 'low',
        ])->assertStatus(419);
        $this->post(route('logout'))->assertStatus(419);

        $this->assertDatabaseMissing('tickets', ['title' => 'Tanpa token']);
        $this->assertAuthenticatedAs($employee);
    }

    public function test_web_forms_with_valid_csrf_token_pass_the_check(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)
            ->withSession(['_token' => 'token-uji'])
            ->post(route('logout'), ['_token' => 'token-uji'])
            ->assertRedirect();

        $this->assertGuest();
    }

    public function test_api_uses_bearer_token_and_is_not_subject_to_csrf(): void
    {
        Sanctum::actingAs(User::factory()->create());

        // API tidak memakai session/cookie, jadi tidak butuh token CSRF
        $this->postJson('/api/v1/auth/logout')->assertOk();
    }
}
