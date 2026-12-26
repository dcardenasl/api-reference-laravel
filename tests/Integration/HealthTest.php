<?php

namespace Tests\Integration;

use Tests\Integration\Support\IntegrationTestCase;

class HealthTest extends IntegrationTestCase
{
    public function test_health_answers_200_without_a_token_on_an_empty_database(): void
    {
        $response = $this->request('GET', '/api/v1/health');

        $this->assertSame(200, $response['status']);
        $this->assertSame(['status' => 'ok'], $response['body']);
    }

    public function test_the_migration_created_the_reference_tables_and_the_queue_table(): void
    {
        $statement = self::$db->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public'");
        $this->assertNotFalse($statement);
        $tables = $statement->fetchAll(\PDO::FETCH_COLUMN);

        foreach (['users', 'refresh_tokens', 'categories', 'products', 'audit_entries', 'jobs', 'queue_jobs'] as $table) {
            $this->assertContains($table, $tables);
        }
    }

    public function test_the_lower_unique_indexes_reject_case_variants(): void
    {
        self::$db->exec("INSERT INTO categories (id, name) VALUES (gen_random_uuid(), 'Books')");
        $this->expectException(\PDOException::class);
        self::$db->exec("INSERT INTO categories (id, name) VALUES (gen_random_uuid(), 'bOOKS')");
    }
}
