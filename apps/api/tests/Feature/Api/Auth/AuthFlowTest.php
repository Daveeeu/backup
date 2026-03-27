<?php

namespace Tests\Feature\Api\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('session.driver', 'database');
    }

    public function test_user_can_register_with_cookie_session_authentication(): void
    {
        $cookies = $this->captureFrontendCookies(
            $this->frontend()->get('/sanctum/csrf-cookie')->assertNoContent()
        );

        $registerResponse = $this->frontend($cookies)->postJson('/api/v1/auth/register', [
            'name' => 'Alice Operator',
            'email' => 'alice@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'device_name' => 'test-suite',
        ]);

        $cookies = $this->captureFrontendCookies($registerResponse, $cookies);

        $registerResponse
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.account.user.email', 'alice@example.com')
            ->assertJsonPath('data.account.user.email_verified_at', null);

        $this->assertNull($registerResponse->json('data.token'));

        $this->assertDatabaseHas('users', [
            'email' => 'alice@example.com',
        ]);

        $this->assertArrayHasKey($this->sessionCookieName(), $cookies);
        $this->assertNotSame('', $cookies[$this->sessionCookieName()]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.registered',
        ]);

        $this->frontend($cookies)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.account.user.email', 'alice@example.com');
    }

    public function test_user_can_login_refresh_profile_and_logout_with_session_cookie(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        $cookies = $this->captureFrontendCookies(
            $this->frontend()->get('/sanctum/csrf-cookie')->assertNoContent()
        );

        $loginResponse = $this->frontend($cookies)->postJson('/api/v1/auth/login', [
            'email' => 'login@example.com',
            'password' => 'Password123!',
            'device_name' => 'test-suite',
        ]);

        $cookies = $this->captureFrontendCookies($loginResponse, $cookies);
        $sessionCookieName = $this->sessionCookieName();
        $originalSessionCookie = $cookies[$sessionCookieName];

        $loginResponse
            ->assertOk()
            ->assertJsonPath('data.account.user.email', 'login@example.com');

        $this->assertNull($loginResponse->json('data.token'));
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->assertArrayHasKey($sessionCookieName, $cookies);
        $this->assertNotSame('', $cookies[$sessionCookieName]);

        $this->frontend($cookies)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.account.user.email', 'login@example.com');

        $refreshResponse = $this->frontend($cookies)->postJson('/api/v1/auth/session/refresh');
        $refreshedCookies = $this->captureFrontendCookies($refreshResponse, $cookies);

        $refreshResponse
            ->assertOk()
            ->assertJsonPath('data.account.user.email', 'login@example.com')
            ->assertJsonPath('message', 'Session refreshed.');

        $this->assertNotSame($originalSessionCookie, $refreshedCookies[$sessionCookieName]);

        $logoutResponse = $this->frontend($refreshedCookies)->postJson('/api/v1/auth/logout');
        $postLogoutCookies = $this->captureFrontendCookies($logoutResponse, $refreshedCookies);

        $logoutResponse
            ->assertOk()
            ->assertJsonPath('message', 'Logout successful.');

        $this->frontend($postLogoutCookies)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logged_in',
            'actor_id' => $user->getKey(),
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.session_refreshed',
            'actor_id' => $user->getKey(),
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logged_out',
            'actor_id' => $user->getKey(),
        ]);
    }

    private function frontend(array $cookies = []): static
    {
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;

        $this->withCredentials()->withHeaders([
            'Origin' => 'http://localhost:4200',
            'Referer' => 'http://localhost:4200/',
            'Accept' => 'application/json',
        ]);

        if ($cookies !== []) {
            $this->withUnencryptedCookies($cookies);
        }

        if (isset($cookies['XSRF-TOKEN'])) {
            $this->withHeader('X-XSRF-TOKEN', $cookies['XSRF-TOKEN']);
        }

        return $this;
    }

    /**
     * @param  array<string, string>  $existingCookies
     * @return array<string, string>
     */
    private function captureFrontendCookies(TestResponse $response, array $existingCookies = []): array
    {
        $cookies = $existingCookies;

        foreach (['XSRF-TOKEN', $this->sessionCookieName()] as $cookieName) {
            $cookie = $response->getCookie($cookieName, decrypt: false);

            if ($cookie !== null) {
                $cookies[$cookieName] = $cookie->getValue();
            }
        }

        return $cookies;
    }

    private function sessionCookieName(): string
    {
        return (string) config('session.cookie');
    }
}
