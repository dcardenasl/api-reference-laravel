<?php

namespace Tests\Unit\Auth;

use App\Common\ProblemException;
use App\Features\Auth\AuthRepository;
use App\Features\Auth\AuthService;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\DB;
use stdClass;
use Tests\TestCase;

class LockRecorder extends AuthRepository
{
    /** @var list<string> */
    public array $locked = [];

    public function lockedToken(string $tokenHash): ?stdClass
    {
        $this->locked[] = $tokenHash;

        return parent::lockedToken($tokenHash);
    }
}

class AuthServiceTest extends TestCase
{
    use InMemoryAuthDatabase;

    private AuthService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
        $this->service = $this->app->make(AuthService::class);
    }

    private function assertUnauthorized(callable $call): void
    {
        try {
            $call();
        } catch (ProblemException $e) {
            $this->assertSame(401, $e->status);
            $this->assertSame('Bearer', $e->headers['WWW-Authenticate']);

            return;
        }
        $this->fail('a 401 was expected');
    }

    public function test_only_the_sha256_of_the_refresh_token_is_stored(): void
    {
        $this->makeUser();
        $pair = $this->service->login('ana@example.com', 'secret-password');

        $stored = DB::table('refresh_tokens')->get();
        $this->assertCount(1, $stored);
        $this->assertSame(hash('sha256', $pair['refresh_token']), $stored->sole()->token_hash);
        $this->assertNotSame($pair['refresh_token'], $stored->sole()->token_hash);
        $this->assertSame(64, strlen($stored->sole()->token_hash));
    }

    public function test_the_access_token_is_an_hs256_jwt_with_sub_role_and_exp(): void
    {
        $id = $this->makeUser();
        $pair = $this->service->login('ana@example.com', 'secret-password');

        $claims = (array) JWT::decode($pair['access_token'], new Key((string) config('reference.jwt_secret'), 'HS256'));
        $this->assertSame($id, $claims['sub']);
        $this->assertSame('user', $claims['role']);
        $this->assertSame($claims['iat'] + 900, $claims['exp']);
    }

    public function test_passwords_are_stored_with_argon2id(): void
    {
        $this->makeUser();

        $this->assertStringStartsWith('$argon2id$', (string) DB::table('users')->value('password_hash'));
    }

    public function test_refresh_rotates_the_token_and_keeps_the_family(): void
    {
        $this->makeUser();
        $first = $this->service->login('ana@example.com', 'secret-password');

        $second = $this->service->refresh($first['refresh_token']);

        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $rows = DB::table('refresh_tokens')->orderBy('created_at')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(1, $rows->whereNotNull('revoked_at')->count());
        $this->assertSame(hash('sha256', $first['refresh_token']), $rows->whereNotNull('revoked_at')->sole()->token_hash);
        $this->assertSame($rows[0]->family_id, $rows[1]->family_id);
    }

    public function test_reusing_a_refresh_token_revokes_the_family_and_the_revocation_is_committed(): void
    {
        $this->makeUser();
        $first = $this->service->login('ana@example.com', 'secret-password');
        $second = $this->service->refresh($first['refresh_token']);

        $this->assertUnauthorized(fn () => $this->service->refresh($first['refresh_token']));

        // The 401 did not roll the revocation back: the newest token of the family is dead too.
        $this->assertSame(0, DB::table('refresh_tokens')->whereNull('revoked_at')->count());
        $this->assertUnauthorized(fn () => $this->service->refresh($second['refresh_token']));
    }

    public function test_reuse_does_not_touch_other_families(): void
    {
        $this->makeUser();
        $other = $this->service->login('ana@example.com', 'secret-password');
        $first = $this->service->login('ana@example.com', 'secret-password');
        $this->service->refresh($first['refresh_token']);

        $this->assertUnauthorized(fn () => $this->service->refresh($first['refresh_token']));

        $this->assertSame('Bearer', $this->service->refresh($other['refresh_token'])['token_type']);
    }

    public function test_an_unknown_expired_or_inactive_user_refresh_is_401(): void
    {
        $id = $this->makeUser();
        $this->assertUnauthorized(fn () => $this->service->refresh('unknown-token'));

        $pair = $this->service->login('ana@example.com', 'secret-password');
        $this->travel(config('reference.refresh_token_ttl_seconds') + 1)->seconds();
        $this->assertUnauthorized(fn () => $this->service->refresh($pair['refresh_token']));
        $this->travelBack();

        $pair = $this->service->login('ana@example.com', 'secret-password');
        DB::table('users')->where('id', $id)->update(['active' => false]);
        $this->assertUnauthorized(fn () => $this->service->refresh($pair['refresh_token']));
    }

    public function test_refresh_locks_the_token_row(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.host' => 'unused.invalid',
            'database.connections.pgsql.database' => 'unused',
        ]);
        DB::purge('pgsql');

        // The query is only compiled: the PostgreSQL connection opens lazily and is never used.
        $sql = $this->app->make(AuthRepository::class)->lockedTokenQuery('abc')->toSql();

        $this->assertStringContainsString('for update', $sql);
        $this->assertStringContainsString('"token_hash" = ?', $sql);
    }

    public function test_refresh_reads_the_token_through_the_locking_query(): void
    {
        $this->makeUser();
        $pair = $this->service->login('ana@example.com', 'secret-password');
        $recorder = new LockRecorder;
        $this->app->instance(AuthRepository::class, $recorder);

        $this->app->make(AuthService::class)->refresh($pair['refresh_token']);

        $this->assertSame([hash('sha256', $pair['refresh_token'])], $recorder->locked);
    }

    public function test_logout_revokes_the_whole_family(): void
    {
        $this->makeUser();
        $first = $this->service->login('ana@example.com', 'secret-password');
        $second = $this->service->refresh($first['refresh_token']);

        $this->service->logout($second['refresh_token']);
        $this->service->logout('unknown');

        $this->assertSame(0, DB::table('refresh_tokens')->whereNull('revoked_at')->count());
    }
}
