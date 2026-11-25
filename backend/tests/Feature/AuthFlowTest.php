<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * N-9 · Autentikasi SPA end-to-end (D-002 · 03-security-critique §6).
 *
 * Yang dibuktikan:
 *  - login sah -> sesi + cookie, respons TIDAK memuat token bearer
 *  - password salah -> 422 dengan pesan seragam (tanpa user enumeration)
 *  - user disabled -> ditolak
 *  - /auth/me tanpa sesi -> 401
 *  - rate limit login -> 429 setelah 5 percobaan
 *  - logout menghapus sesi
 */
final class AuthFlowTest extends TestCase
{
    private string $email;

    private string $password = 'rahasia-konter-123';

    protected function setUp(): void
    {
        parent::setUp();

        $this->email = 'kasir-'.substr(str_replace('-', '', (string) Str::uuid7()), 0, 8).'@konter.local';

        DB::connection('pgsql_migrator')->table('users')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => TenantSeeder::DEFAULT_TENANT_ID,
            'name' => 'Kasir Uji Auth',
            'email' => $this->email,
            'password_hash' => Hash::make($this->password),
            'status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql_migrator')
            ->table('users')
            ->where('email', $this->email)
            ->delete();

        parent::tearDown();
    }

    public function test_login_returns_session_without_bearer_token(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $this->email,
            'password' => $this->password,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.email', $this->email)
            ->assertJsonPath('data.tenant_id', (string) TenantSeeder::DEFAULT_TENANT_ID);

        $payload = (string) $response->getContent();
        $this->assertStringNotContainsString('token', strtolower($payload), 'Respons login tidak boleh memuat token bearer.');
        $this->assertAuthenticated('web');
    }

    public function test_login_with_wrong_password_is_uniform_and_does_not_authenticate(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $this->email,
            'password' => 'salah-total',
        ]);

        $response->assertStatus(422);
        $this->assertGuest('web');

        // Email yang tidak terdaftar harus menghasilkan pesan yang sama persis.
        $unknown = $this->postJson('/api/v1/auth/login', [
            'email' => 'tidak-ada-'.substr(str_replace('-', '', (string) Str::uuid7()), 0, 8).'@konter.local',
            'password' => 'salah-total',
        ]);

        $unknown->assertStatus(422);
        $this->assertSame(
            $response->json('errors.email'),
            $unknown->json('errors.email'),
            'Pesan gagal login harus seragam untuk mencegah user enumeration.',
        );
    }

    public function test_disabled_user_cannot_login(): void
    {
        DB::connection('pgsql_migrator')
            ->table('users')
            ->where('email', $this->email)
            ->update(['status' => 'disabled']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $this->email,
            'password' => $this->password,
        ])->assertStatus(422);

        $this->assertGuest('web');
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_me_returns_session_user_after_login(): void
    {
        $user = User::query()->where('email', $this->email)->firstOrFail();

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $this->email);
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $this->email,
                'password' => 'salah-'.$attempt,
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $this->email,
            'password' => 'salah-keenam',
        ])->assertStatus(429);
    }

    public function test_logout_invalidates_session(): void
    {
        $user = User::query()->where('email', $this->email)->firstOrFail();

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertGuest('web');
    }
}
