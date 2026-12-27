<?php

namespace Tests\Unit\Auth;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthHttpTest extends TestCase
{
    use InMemoryAuthDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
    }

    /** @return array<string, mixed> */
    private function loginAs(string $email, string $password): array
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])->assertOk()->json();
    }

    public function test_login_returns_both_tokens(): void
    {
        $id = $this->makeUser('Ana@Example.com', 'secret-password', 'admin');

        $body = $this->loginAs('ana@example.COM', 'secret-password');

        $this->assertSame(['access_token', 'expires_in', 'refresh_token', 'token_type'], $this->sorted($body));
        $this->assertSame('Bearer', $body['token_type']);
        $this->assertSame(900, $body['expires_in']);
        $this->assertGreaterThanOrEqual(32, strlen($body['refresh_token']));
        $payload = json_decode((string) base64_decode(strtr(explode('.', $body['access_token'])[1], '-_', '+/')), true);
        $this->assertSame($id, $payload['sub']);
        $this->assertSame('admin', $payload['role']);
        $this->assertEqualsCanonicalizing(['alg' => 'HS256', 'typ' => 'JWT'], json_decode((string) base64_decode(explode('.', $body['access_token'])[0]), true));
    }

    public function test_bad_unknown_and_inactive_credentials_give_the_same_401(): void
    {
        $this->makeUser('ana@example.com', 'secret-password');
        $this->makeUser('off@example.com', 'secret-password', 'user', false);

        $responses = [
            $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'wrong-password']),
            $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'secret-password']),
            $this->postJson('/api/v1/auth/login', ['email' => 'off@example.com', 'password' => 'secret-password']),
        ];

        foreach ($responses as $response) {
            $response->assertStatus(401);
            $this->assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
            $this->assertStringStartsWith('application/problem+json', (string) $response->headers->get('Content-Type'));
            $this->assertSame($responses[0]->getContent(), $response->getContent());
        }
    }

    public function test_login_validates_its_body(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'x', 'extra' => 1])->assertStatus(422);
        $this->call('POST', '/api/v1/auth/login', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{bad')->assertStatus(400);
    }

    public function test_logout_needs_an_access_token(): void
    {
        $this->makeUser();
        $pair = $this->loginAs('ana@example.com', 'secret-password');

        $missing = $this->postJson('/api/v1/auth/logout', ['refresh_token' => $pair['refresh_token']]);
        $missing->assertStatus(401);
        $this->assertSame('Bearer', $missing->headers->get('WWW-Authenticate'));
        $this->postJson('/api/v1/auth/logout', ['refresh_token' => $pair['refresh_token']], ['Authorization' => 'Bearer not.a.jwt'])->assertStatus(401);
        $this->assertNull(DB::table('refresh_tokens')->value('revoked_at'));

        $this->postJson('/api/v1/auth/logout', ['refresh_token' => $pair['refresh_token']], ['Authorization' => 'Bearer '.$pair['access_token']])->assertNoContent();
        $this->assertNotNull(DB::table('refresh_tokens')->value('revoked_at'));
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $pair['refresh_token']])->assertStatus(401);
    }

    public function test_logout_of_an_unknown_refresh_token_is_204(): void
    {
        $this->makeUser();
        $pair = $this->loginAs('ana@example.com', 'secret-password');

        $this->postJson('/api/v1/auth/logout', ['refresh_token' => 'unknown'], ['Authorization' => 'Bearer '.$pair['access_token']])->assertNoContent();
    }

    public function test_an_expired_or_tampered_access_token_is_401(): void
    {
        $this->makeUser();
        $pair = $this->loginAs('ana@example.com', 'secret-password');
        $parts = explode('.', $pair['access_token']);
        $tampered = $parts[0].'.'.$parts[1].'.'.strrev($parts[2]);

        $this->postJson('/api/v1/auth/logout', ['refresh_token' => 'x'], ['Authorization' => 'Bearer '.$tampered])->assertStatus(401);

        JWT::$timestamp = time() + 901;
        try {
            $this->postJson('/api/v1/auth/logout', ['refresh_token' => 'x'], ['Authorization' => 'Bearer '.$pair['access_token']])->assertStatus(401);
        } finally {
            JWT::$timestamp = null;
        }
    }

    public function test_only_health_login_and_refresh_are_public(): void
    {
        $this->getJson('/api/v1/health')->assertOk();
        $empty = ['CONTENT_TYPE' => 'application/json'];
        $this->call('POST', '/api/v1/auth/login', [], [], [], $empty, '{}')->assertStatus(422);
        $this->call('POST', '/api/v1/auth/refresh', [], [], [], $empty, '{}')->assertStatus(422);

        $open = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            $protected = in_array('App\Features\Auth\AuthenticateToken', $route->gatherMiddleware(), true);
            if (! $protected) {
                $open[] = $route->uri();
            }
        }
        sort($open);
        $this->assertSame(['api/v1/auth/login', 'api/v1/auth/refresh', 'api/v1/health'], array_values(array_filter($open, fn (string $uri) => ! str_starts_with($uri, 'api/v1/_'))));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<string>
     */
    private function sorted(array $body): array
    {
        $keys = array_keys($body);
        sort($keys);

        return $keys;
    }
}
