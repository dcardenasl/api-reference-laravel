<?php

namespace Tests\Integration;

use App\Features\Auth\AuthService;
use Illuminate\Support\Str;
use Tests\Integration\Support\IntegrationTestCase;

/**
 * The refresh race of annex A.6, forced with a row lock as CatalogRaceTest does: the test holds the token row, waits
 * until both refreshes are blocked on it, and lets them go. Only one may rotate the token.
 */
class RefreshRaceTest extends IntegrationTestCase
{
    private const PASSWORD = 'secret-password';

    protected function setUp(): void
    {
        self::$db->exec('TRUNCATE users CASCADE');
        $statement = self::$db->prepare("INSERT INTO users (id, email, name, password_hash, role) VALUES (?, 'user@example.com', 'User', ?, 'user')");
        $statement->execute([(string) Str::uuid(), AuthService::passwordHash(self::PASSWORD)]);
    }

    protected function tearDown(): void
    {
        if (self::$db->inTransaction()) {
            self::$db->rollBack();
        }
    }

    public function test_concurrent_refreshes_of_one_token_give_exactly_one_200(): void
    {
        $login = $this->request('POST', '/api/v1/auth/login', ['email' => 'user@example.com', 'password' => self::PASSWORD]);
        $this->assertSame(200, $login['status']);
        $refresh = (string) $login['body']['refresh_token'];

        // Both refreshes wait for the token row: only the lock can decide which one rotates it.
        self::$db->beginTransaction();
        self::$db->exec('SELECT 1 FROM refresh_tokens FOR UPDATE');

        $body = ['refresh_token' => $refresh];
        $responses = $this->requestAll([
            ['POST', '/api/v1/auth/refresh', $body],
            ['POST', '/api/v1/auth/refresh', $body],
        ], function (): void {
            $this->waitForBlocked(2);
            self::$db->commit();
        });

        $statuses = array_column($responses, 'status');
        sort($statuses);
        $this->assertSame([200, 401], $statuses);

        // The loser saw a used token, so the family is revoked, the new token included.
        $statement = self::$db->query('SELECT count(*) FROM refresh_tokens WHERE revoked_at IS NULL');
        $this->assertNotFalse($statement);
        $this->assertSame(0, (int) $statement->fetchColumn());
    }
}
