<?php

namespace App\Features\Auth;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Storage of the users that sign in and of their refresh tokens. */
class AuthRepository
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function transaction(Closure $callback): mixed
    {
        return DB::transaction(fn () => $callback());
    }

    public function userByEmail(string $email): ?stdClass
    {
        return DB::table('users')->whereRaw('lower(email) = lower(?)', [$email])->first();
    }

    public function userById(string $id): ?stdClass
    {
        return DB::table('users')->where('id', $id)->first();
    }

    public function userCount(): int
    {
        return DB::table('users')->count();
    }

    /** @return bool false when the email is already taken */
    public function insertUser(string $id, string $email, string $name, string $passwordHash, string $role, string $now): bool
    {
        try {
            DB::table('users')->insert([
                'id' => $id, 'email' => $email, 'name' => $name, 'password_hash' => $passwordHash,
                'role' => $role, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /** The query that reads a token row and locks it until the transaction ends (FOR UPDATE). */
    public function lockedTokenQuery(string $tokenHash): Builder
    {
        return DB::table('refresh_tokens')->where('token_hash', $tokenHash)->lockForUpdate();
    }

    public function lockedToken(string $tokenHash): ?stdClass
    {
        return $this->lockedTokenQuery($tokenHash)->first();
    }

    public function token(string $tokenHash): ?stdClass
    {
        return DB::table('refresh_tokens')->where('token_hash', $tokenHash)->first();
    }

    public function insertToken(string $id, string $userId, string $familyId, string $tokenHash, string $expiresAt, string $now): void
    {
        DB::table('refresh_tokens')->insert([
            'id' => $id, 'user_id' => $userId, 'family_id' => $familyId, 'token_hash' => $tokenHash,
            'expires_at' => $expiresAt, 'created_at' => $now,
        ]);
    }

    public function revokeToken(string $id, string $now): void
    {
        DB::table('refresh_tokens')->where('id', $id)->whereNull('revoked_at')->update(['revoked_at' => $now]);
    }

    public function revokeFamily(string $familyId, string $now): void
    {
        DB::table('refresh_tokens')->where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => $now]);
    }
}
