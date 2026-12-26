<?php

namespace Tests\Unit\Auth;

use App\Features\Auth\AuthService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The users and refresh_tokens tables on SQLite in memory, so these unit tests need no database server. */
trait InMemoryAuthDatabase
{
    protected function setUpDatabase(): void
    {
        config([
            'database.default' => 'testing',
            'database.connections.testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('testing');
        DB::unprepared('CREATE TABLE users (id TEXT PRIMARY KEY, email TEXT NOT NULL, name TEXT NOT NULL, password_hash TEXT NOT NULL, role TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        DB::unprepared('CREATE UNIQUE INDEX users_email_lower_uq ON users (lower(email))');
        DB::unprepared('CREATE TABLE refresh_tokens (id TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE, family_id TEXT NOT NULL, token_hash TEXT NOT NULL UNIQUE, expires_at TEXT NOT NULL, revoked_at TEXT, created_at TEXT NOT NULL)');
    }

    protected function makeUser(string $email = 'ana@example.com', string $password = 'secret-password', string $role = 'user', bool $active = true): string
    {
        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $id, 'email' => $email, 'name' => 'Ana', 'password_hash' => AuthService::passwordHash($password),
            'role' => $role, 'active' => $active, 'created_at' => '2026-12-26T00:00:00+00:00', 'updated_at' => '2026-12-26T00:00:00+00:00',
        ]);

        return $id;
    }
}
