<?php

namespace Tests\Integration;

use App\Features\Auth\AuthService;
use Illuminate\Support\Str;
use Tests\Integration\Support\IntegrationTestCase;

/**
 * The export of annex A.6 against PostgreSQL with a real queue worker: 1000 products, including rows that share a
 * created_at, and a worker that died while it held the message.
 */
class ExportTest extends IntegrationTestCase
{
    private const PASSWORD = 'secret-password';

    private string $token;

    protected function setUp(): void
    {
        self::$db->exec('TRUNCATE users, categories, queue_jobs CASCADE');
        $statement = self::$db->prepare("INSERT INTO users (id, email, name, password_hash, role) VALUES (?, 'user@example.com', 'User', ?, 'user')");
        $statement->execute([(string) Str::uuid(), AuthService::passwordHash(self::PASSWORD)]);
        $response = $this->request('POST', '/api/v1/auth/login', ['email' => 'user@example.com', 'password' => self::PASSWORD]);
        $this->assertSame(200, $response['status']);
        $this->token = (string) $response['body']['access_token'];

        $category = (string) Str::uuid();
        self::$db->prepare("INSERT INTO categories (id, name) VALUES (?, 'Books')")->execute([$category]);
        // Three products share each second, so the id has to break the ties; the first one starts like a formula.
        self::$db->prepare(
            "INSERT INTO products (id, sku, name, description, price_cents, category_id, stock, active, created_at, updated_at)
             SELECT gen_random_uuid(), 'SKU-' || n, CASE WHEN n = 1 THEN '=1+1' ELSE 'Widget ' || n END,
                    CASE WHEN n % 2 = 0 THEN 'has, comma and \"quote\"' END, n, ?, n % 7, n % 2 = 0,
                    timestamptz '2026-01-01 00:00:00+00' + ((n / 3) * interval '1 second'), now()
             FROM generate_series(1, 1000) AS n"
        )->execute([$category]);
    }

    /** @return string the id of the new job */
    private function startExport(): string
    {
        $response = $this->request('POST', '/api/v1/products/exports', null, $this->token);
        $this->assertSame(202, $response['status']);
        $id = (string) $response['body']['id'];
        $this->assertSame("/api/v1/jobs/{$id}", $response['headers']['location']);
        $this->assertSame('pending', $response['body']['status']);

        return $id;
    }

    private function jobStatus(string $id): string
    {
        return (string) $this->request('GET', "/api/v1/jobs/{$id}", null, $this->token)['body']['status'];
    }

    private function queued(): int
    {
        $statement = self::$db->query('SELECT count(*) FROM queue_jobs');
        $this->assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }

    /** @return list<list<string|null>> */
    private function parse(string $csv): array
    {
        $stream = fopen('php://temp', 'w+') ?: $this->fail('no stream');
        fwrite($stream, $csv);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function test_a_worker_exports_1000_products_in_order(): void
    {
        $id = $this->startExport();
        $this->assertSame(1, $this->queued());
        $this->assertSame(409, $this->request('GET', "/api/v1/jobs/{$id}/result", null, $this->token)['status']);

        self::artisan('queue:work', '--stop-when-empty', '--tries=3');

        $this->assertSame('succeeded', $this->jobStatus($id));
        $this->assertSame(0, $this->queued());
        $this->assertCsv($id);
    }

    public function test_a_restarted_worker_finishes_the_export_the_dead_one_held(): void
    {
        $id = $this->startExport();
        // The first worker took the message, started the job and died: its reservation is older than retry_after.
        self::$db->exec("UPDATE jobs SET status = 'running', started_at = now()");
        self::$db->exec('UPDATE queue_jobs SET attempts = 1, reserved_at = extract(epoch FROM now())::int - 3600');

        self::artisan('queue:work', '--stop-when-empty', '--tries=3');

        $this->assertSame('succeeded', $this->jobStatus($id));
        $this->assertCsv($id);
    }

    public function test_a_job_whose_worker_is_gone_for_good_is_failed(): void
    {
        $id = $this->startExport();
        self::$db->exec("UPDATE jobs SET status = 'running', started_at = now() - interval '1 hour'");

        self::artisan('queue:work', '--stop-when-empty', '--tries=3');

        $job = $this->request('GET', "/api/v1/jobs/{$id}", null, $this->token)['body'];
        $this->assertSame('failed', $job['status']);
        $this->assertNotNull($job['error']);
        $this->assertSame(409, $this->request('GET', "/api/v1/jobs/{$id}/result", null, $this->token)['status']);
    }

    private function assertCsv(string $id): void
    {
        $response = $this->request('GET', "/api/v1/jobs/{$id}/result", null, $this->token);
        $this->assertSame(200, $response['status']);
        $this->assertSame('text/csv; charset=utf-8', $response['headers']['content-type']);
        $this->assertStringStartsWith("id,sku,name,description,price_cents,category_id,stock,active,created_at,updated_at\r\n", $response['raw']);

        $rows = $this->parse($response['raw']);
        $this->assertCount(1001, $rows);
        $products = array_slice($rows, 1);
        $this->assertCount(1000, array_unique(array_column($products, 0)));
        $keys = array_map(fn (array $row) => $row[8].' '.$row[0], $products);
        $sorted = $keys;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $keys, 'ordered by created_at and then id');
        $first = array_values(array_filter($products, fn (array $row) => $row[1] === 'SKU-1'));
        $this->assertSame("'=1+1", $first[0][2]);
        $commas = array_values(array_filter($products, fn (array $row) => $row[1] === 'SKU-2'));
        $this->assertSame('has, comma and "quote"', $commas[0][3]);
    }
}
