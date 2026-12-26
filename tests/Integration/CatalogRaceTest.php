<?php

namespace Tests\Integration;

use App\Features\Auth\AuthService;
use Illuminate\Support\Str;
use Tests\Integration\Support\IntegrationTestCase;

/**
 * The catalog races of annex A.6, forced with table locks so that the requests are really in flight together:
 * the test holds a lock on a table, waits until the server backends are blocked on it, and then lets them go.
 */
class CatalogRaceTest extends IntegrationTestCase
{
    private const PASSWORD = 'secret-password';

    private string $token;

    protected function setUp(): void
    {
        self::$db->exec('TRUNCATE users, categories CASCADE');
        $statement = self::$db->prepare("INSERT INTO users (id, email, name, password_hash, role) VALUES (?, 'user@example.com', 'User', ?, 'user')");
        $statement->execute([(string) Str::uuid(), AuthService::passwordHash(self::PASSWORD)]);
        $response = $this->request('POST', '/api/v1/auth/login', ['email' => 'user@example.com', 'password' => self::PASSWORD]);
        $this->assertSame(200, $response['status']);
        $this->token = (string) $response['body']['access_token'];
    }

    protected function tearDown(): void
    {
        if (self::$db->inTransaction()) {
            self::$db->rollBack();
        }
    }

    private function category(): string
    {
        $id = (string) Str::uuid();
        self::$db->prepare("INSERT INTO categories (id, name) VALUES (?, 'Books')")->execute([$id]);

        return $id;
    }

    /** @return array<string, mixed> */
    private function product(string $category, string $sku = 'ABC-1'): array
    {
        return ['sku' => $sku, 'name' => 'Widget', 'price_cents' => 100, 'category_id' => $category];
    }

    private function rows(string $sql): int
    {
        $statement = self::$db->query($sql);
        $this->assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }

    public function test_concurrent_creates_with_the_same_sku_give_one_201_and_one_409(): void
    {
        $category = $this->category();
        for ($round = 0; $round < 3; $round++) {
            self::$db->exec('TRUNCATE products, audit_entries');
            // Both creates pass the sku check and then wait for the insert: only the unique index can decide.
            self::$db->beginTransaction();
            self::$db->exec('LOCK TABLE products IN SHARE MODE');

            $responses = $this->requestAll([
                ['POST', '/api/v1/products', $this->product($category, 'RACE-1'), $this->token],
                ['POST', '/api/v1/products', $this->product($category, 'race-1'), $this->token],
            ], function (): void {
                $this->waitForBlocked(2);
                self::$db->commit();
            });

            $statuses = array_column($responses, 'status');
            sort($statuses);
            $this->assertSame([201, 409], $statuses, "round {$round}");
            $this->assertSame(1, $this->rows('SELECT count(*) FROM products'));
            $this->assertSame(1, $this->rows("SELECT count(*) FROM audit_entries WHERE entity_type = 'product'"));
        }
    }

    public function test_a_product_create_that_gets_the_category_first_makes_the_delete_409(): void
    {
        $category = $this->category();
        // The create holds the category row and waits for its audit entry; the delete queues behind it.
        self::$db->beginTransaction();
        self::$db->exec('LOCK TABLE audit_entries IN SHARE MODE');

        $inner = [];
        $outer = $this->requestAll([['POST', '/api/v1/products', $this->product($category), $this->token]], function () use ($category, &$inner): void {
            $this->waitForBlocked(1);
            $inner = $this->requestAll([['DELETE', "/api/v1/categories/{$category}", null, $this->token]], function (): void {
                $this->waitForBlocked(2);
                self::$db->commit();
            });
        });

        $this->assertSame(201, $outer[0]['status']);
        $this->assertSame(409, $inner[0]['status']);
        $this->assertSame(1, $this->rows('SELECT count(*) FROM categories'));
        $this->assertSame(1, $this->rows('SELECT count(*) FROM products'));
    }

    public function test_a_category_delete_that_gets_the_row_first_makes_the_product_create_422(): void
    {
        $category = $this->category();
        // The delete holds the category row and waits for its audit entry; the create queues behind it.
        self::$db->beginTransaction();
        self::$db->exec('LOCK TABLE audit_entries IN SHARE MODE');

        $inner = [];
        $outer = $this->requestAll([['DELETE', "/api/v1/categories/{$category}", null, $this->token]], function () use ($category, &$inner): void {
            $this->waitForBlocked(1);
            $inner = $this->requestAll([['POST', '/api/v1/products', $this->product($category), $this->token]], function (): void {
                $this->waitForBlocked(2);
                self::$db->commit();
            });
        });

        $this->assertSame(204, $outer[0]['status']);
        $this->assertSame(422, $inner[0]['status']);
        $this->assertSame('unknown_reference', $inner[0]['body']['errors'][0]['code']);
        $this->assertSame(0, $this->rows('SELECT count(*) FROM categories'));
        $this->assertSame(0, $this->rows('SELECT count(*) FROM products'));
    }
}
