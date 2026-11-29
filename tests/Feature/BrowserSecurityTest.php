<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Cache, DB, Hash, Mail, Schema};
use Tests\TestCase;

class BrowserSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'sanctum.stateful' => ['localhost'], 'access.allowed_emails' => ['admin@example.test', 'staff@example.test', 'viewer@example.test']]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('email')->unique();
            $table->string('password'); $table->string('role'); $table->rememberToken(); $table->timestamps();
        });
        Schema::create('two_factor_codes', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->string('code');
            $table->timestamp('expires_at'); $table->timestamp('used_at')->nullable(); $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id(); $table->morphs('tokenable'); $table->string('name'); $table->string('token', 64)->unique();
            $table->text('abilities')->nullable(); $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable(); $table->timestamps();
        });
        $this->withHeader('Referer', 'http://localhost/login');
    }

    private function user(string $email = 'admin@example.test', string $role = 'superadmin'): User
    {
        return User::create(['name' => 'Security test', 'email' => $email,
            'password' => Hash::make('A-strong-test-password-123'), 'role' => $role]);
    }

    public function test_password_alone_does_not_authenticate_or_return_a_token(): void
    {
        Mail::fake();
        $this->user();
        $this->postJson('/api/login', ['email' => 'admin@example.test', 'password' => 'A-strong-test-password-123'])
            ->assertOk()->assertJsonPath('requires_2fa', true)->assertJsonMissingPath('token');
        $this->assertGuest('web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_successful_otp_creates_a_session_without_exposing_a_bearer_token(): void
    {
        $user = $this->user();
        $challenge = str_repeat('a', 64);
        Cache::put('2fa:challenge:'.hash('sha256', $challenge), $user->id, 600);
        DB::table('two_factor_codes')->insert(['user_id' => $user->id, 'code' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/verify-2fa', ['challenge' => $challenge, 'code' => '123456'])
            ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('token');
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/verify-2fa', ['challenge' => $challenge, 'code' => '123456'])->assertUnprocessable();
        $this->postJson('/api/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_anonymous_and_disallowed_accounts_cannot_read_internal_data(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $user = $this->user('not-allowed@example.test');
        $this->actingAs($user, 'web')->getJson('/api/user')->assertForbidden();
    }

    public function test_staff_cannot_manage_users_or_cms(): void
    {
        $staff = $this->user('staff@example.test', 'staff');
        $this->actingAs($staff, 'web')->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/solutions', [])->assertForbidden();
    }

    public function test_viewer_cannot_write(): void
    {
        $viewer = $this->user('viewer@example.test', 'viewer');
        $this->actingAs($viewer, 'web')->postJson('/api/products', [])->assertForbidden();
    }

    public function test_https_login_has_secure_httponly_cookies_and_security_headers(): void
    {
        $response = $this->get('https://localhost/login');
        $response->assertOk()->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $session = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($session);
        $this->assertTrue($session->isSecure());
        $this->assertTrue($session->isHttpOnly());
        $this->assertSame('lax', $session->getSameSite());
    }

    public function test_browser_mutations_require_csrf_even_when_a_session_exists(): void
    {
        $this->app->bind(\App\Http\Middleware\VerifyCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
                protected function runningUnitTests() { return false; }
            };
        });
        $this->postJson('/api/login', ['email' => 'admin@example.test', 'password' => 'anything'])->assertStatus(419);
        $this->withSession(['_token' => 'test-csrf-token'])->withHeader('X-CSRF-TOKEN', 'test-csrf-token')
            ->postJson('/api/login', ['email' => 'missing@example.test', 'password' => 'anything'])->assertUnprocessable();
    }

    public function test_rotating_default_passwords_preserves_other_accounts_and_revokes_old_tokens(): void
    {
        $weak = $this->user();
        $weak->update(['password' => Hash::make('password')]);
        $weak->createToken('old-browser-token');
        $strong = $this->user('staff@example.test', 'staff');
        $original = $strong->password;
        $directory = storage_path('app/private/security');
        $before = glob($directory.'/rotated-passwords-*.txt') ?: [];
        $this->artisan('security:default-passwords', ['--rotate' => true])->assertSuccessful();
        $created = array_values(array_diff(glob($directory.'/rotated-passwords-*.txt') ?: [], $before));
        try {
            $this->assertCount(1, $created);
            $this->assertFalse(Hash::check('password', $weak->fresh()->password));
            $this->assertSame($original, $strong->fresh()->password);
            $this->assertDatabaseCount('personal_access_tokens', 0);
            $this->assertStringContainsString($weak->email, file_get_contents($created[0]));
        } finally {
            foreach ($created as $file) { unlink($file); }
        }
    }
}
