<?php

namespace Tests\Unit\Product;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Unit\Audit\InMemoryAuditDatabase;

/** The categories and products tables (with the audit and user tables) on SQLite in memory. */
trait InMemoryCatalogDatabase
{
    use InMemoryAuditDatabase;

    protected function setUpCatalogDatabase(): void
    {
        $this->setUpAuditDatabase();
        DB::unprepared('CREATE TABLE categories (id TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        DB::unprepared('CREATE UNIQUE INDEX categories_name_lower_uq ON categories (lower(name))');
        DB::unprepared('CREATE TABLE products (id TEXT PRIMARY KEY, sku TEXT NOT NULL, name TEXT NOT NULL, description TEXT, price_cents INTEGER NOT NULL, category_id TEXT NOT NULL REFERENCES categories (id), stock INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        DB::unprepared('CREATE UNIQUE INDEX products_sku_lower_uq ON products (lower(sku))');
    }

    protected function makeCategory(string $name = 'Books'): string
    {
        $id = (string) Str::uuid();
        DB::table('categories')->insert(['id' => $id, 'name' => $name, 'description' => null, 'created_at' => '2026-12-26T00:00:00Z', 'updated_at' => '2026-12-26T00:00:00Z']);

        return $id;
    }

    /** @return array{0: string, 1: array<string, string>} the id and the headers of a signed in user */
    protected function signIn(string $role = 'user'): array
    {
        $id = $this->makeUser("{$role}@example.com", 'secret-password', $role);
        $token = $this->postJson('/api/v1/auth/login', ['email' => "{$role}@example.com", 'password' => 'secret-password'])->json('access_token');

        return [$id, ['Authorization' => 'Bearer '.$token]];
    }
}
