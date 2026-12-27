<?php

namespace Tests\Unit\Audit;

use Illuminate\Support\Facades\DB;
use Tests\Unit\Auth\InMemoryAuthDatabase;

/** The audit_entries table (and the users tables) on SQLite in memory. */
trait InMemoryAuditDatabase
{
    use InMemoryAuthDatabase;

    protected function setUpAuditDatabase(): void
    {
        $this->setUpDatabase();
        DB::unprepared('CREATE TABLE audit_entries (id TEXT PRIMARY KEY, occurred_at TEXT NOT NULL, actor_id TEXT, action TEXT NOT NULL CHECK (action IN (\'create\', \'update\', \'delete\')), entity_type TEXT NOT NULL CHECK (entity_type IN (\'user\', \'category\', \'product\')), entity_id TEXT NOT NULL, changes TEXT NOT NULL)');
    }
}
