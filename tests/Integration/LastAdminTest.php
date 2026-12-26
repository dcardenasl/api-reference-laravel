<?php

namespace Tests\Integration;

use App\Features\Auth\AuthService;
use Illuminate\Support\Str;
use Tests\Integration\Support\IntegrationTestCase;

/** Two admins demote each other at the same time: exactly one of the requests may win (annex A.6). */
class LastAdminTest extends IntegrationTestCase
{
    private const PASSWORD = 'secret-password';

    protected function setUp(): void
    {
        self::$db->exec('TRUNCATE users CASCADE');
    }

    private function admin(string $email): string
    {
        $id = (string) Str::uuid();
        $statement = self::$db->prepare("INSERT INTO users (id, email, name, password_hash, role) VALUES (?, ?, 'Admin', ?, 'admin')");
        $statement->execute([$id, $email, AuthService::passwordHash(self::PASSWORD)]);

        return $id;
    }

    private function token(string $email): string
    {
        $response = $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        $this->assertSame(200, $response['status']);

        return (string) $response['body']['access_token'];
    }

    private function activeAdmins(): int
    {
        $statement = self::$db->query("SELECT count(*) FROM users WHERE role = 'admin' AND active");
        $this->assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }

    public function test_two_mutual_demotions_leave_one_active_admin(): void
    {
        for ($round = 0; $round < 5; $round++) {
            self::$db->exec('TRUNCATE users CASCADE');
            $a = $this->admin('a@example.com');
            $b = $this->admin('b@example.com');
            $tokenA = $this->token('a@example.com');
            $tokenB = $this->token('b@example.com');

            $responses = $this->requestAll([
                ['PATCH', "/api/v1/users/{$b}", ['role' => 'user'], $tokenA],
                ['PATCH', "/api/v1/users/{$a}", ['role' => 'user'], $tokenB],
            ]);

            $statuses = array_column($responses, 'status');
            sort($statuses);
            $this->assertSame([200, 409], $statuses, "round {$round}");
            $this->assertSame(1, $this->activeAdmins());
        }
    }

    public function test_two_mutual_deactivations_and_deletions_leave_one_active_admin(): void
    {
        $a = $this->admin('a@example.com');
        $b = $this->admin('b@example.com');
        $tokenA = $this->token('a@example.com');
        $tokenB = $this->token('b@example.com');

        $responses = $this->requestAll([
            ['PATCH', "/api/v1/users/{$b}", ['active' => false], $tokenA],
            ['DELETE', "/api/v1/users/{$a}", null, $tokenB],
        ]);

        $statuses = array_column($responses, 'status');
        sort($statuses);
        $this->assertSame([204, 409], array_map(fn (int $s) => $s === 200 ? 204 : $s, $statuses));
        $this->assertSame(1, $this->activeAdmins());
    }
}
