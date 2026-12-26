<?php

namespace Tests\Unit\Export;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Unit\Product\InMemoryCatalogDatabase;

/** The jobs and queue_jobs tables (with the catalog tables) on SQLite in memory. */
trait InMemoryExportDatabase
{
    use InMemoryCatalogDatabase;

    protected function setUpExportDatabase(): void
    {
        $this->setUpCatalogDatabase();
        DB::unprepared('CREATE TABLE jobs (id TEXT PRIMARY KEY, owner_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE, type TEXT NOT NULL CHECK (type IN (\'products_export\')), status TEXT NOT NULL CHECK (status IN (\'pending\', \'running\', \'succeeded\', \'failed\')), filter_category_id TEXT, filter_active INTEGER, created_at TEXT NOT NULL, started_at TEXT, finished_at TEXT, error TEXT, result TEXT)');
        DB::unprepared('CREATE TABLE queue_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT NOT NULL, payload TEXT NOT NULL, attempts INTEGER NOT NULL, reserved_at INTEGER, available_at INTEGER NOT NULL, created_at INTEGER NOT NULL)');
    }

    /** @param  array<string, mixed>  $overrides */
    protected function makeProduct(string $category, array $overrides = []): string
    {
        $id = (string) Str::uuid();
        DB::table('products')->insert([...[
            'id' => $id, 'sku' => 'SKU-'.substr($id, 0, 8), 'name' => 'Widget', 'description' => null, 'price_cents' => 100,
            'category_id' => $category, 'stock' => 1, 'active' => true,
            'created_at' => '2026-12-26T00:00:00Z', 'updated_at' => '2026-12-26T00:00:00Z',
        ], ...$overrides]);

        return $id;
    }

    /** @param  array<string, mixed>  $overrides */
    protected function makeExportJob(string $owner, array $overrides = []): string
    {
        $id = (string) Str::uuid();
        DB::table('jobs')->insert([...[
            'id' => $id, 'owner_id' => $owner, 'type' => 'products_export', 'status' => 'pending', 'created_at' => '2026-12-26T00:00:00Z',
        ], ...$overrides]);

        return $id;
    }
}
