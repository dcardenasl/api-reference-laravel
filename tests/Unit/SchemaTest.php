<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_12_26_000000_create_reference_schema.php';

    private static function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    private static function normalize(string $sql): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/--[^\n]*/', '', $sql)));
    }

    /** @return list<string> */
    private static function statements(string $sql): array
    {
        return array_values(array_filter(array_map(trim(...), explode(';', self::normalize($sql)))));
    }

    public function test_the_migration_contains_every_statement_of_the_reference_schema(): void
    {
        $migration = self::normalize(self::read(self::MIGRATION));
        $statements = self::statements(self::read('docs/spec/reference-schema.sql'));

        $this->assertCount(18, $statements);
        foreach ($statements as $statement) {
            $this->assertStringContainsString($statement, $migration);
        }
    }

    public function test_the_reference_schema_has_the_tables_checks_and_lower_unique_indexes(): void
    {
        $sql = self::normalize(self::read(self::MIGRATION));

        foreach (['users', 'refresh_tokens', 'categories', 'products', 'audit_entries', 'jobs'] as $table) {
            $this->assertStringContainsString("CREATE TABLE {$table} (", $sql);
        }
        $this->assertStringContainsString('CHECK (price_cents BETWEEN 0 AND 100000000)', $sql);
        $this->assertStringContainsString('CHECK (stock >= 0)', $sql);
        foreach (['users (lower(email))', 'categories (lower(name))', 'products (lower(sku))'] as $index) {
            $this->assertStringContainsString('UNIQUE INDEX ', $sql);
            $this->assertStringContainsString($index, $sql);
        }
    }

    public function test_the_laravel_queue_uses_the_queue_jobs_table(): void
    {
        $this->assertStringContainsString("Schema::create('queue_jobs'", self::read(self::MIGRATION));
        $this->assertStringContainsString("'table' => 'queue_jobs'", self::read('config/queue.php'));
    }

    public function test_the_connection_is_configured_with_database_url(): void
    {
        $this->assertStringContainsString("env('DATABASE_URL')", self::read('config/database.php'));
    }
}
