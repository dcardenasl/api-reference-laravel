<?php

namespace App\Features\User;

use App\Common\ListQuery;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Storage of the users managed through the API. Row locks are FOR NO KEY UPDATE: they never block a foreign key check. */
class UserRepository
{
    public const LOCK = 'for no key update';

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

    public function find(string $id): ?stdClass
    {
        return DB::table('users')->where('id', $id)->first();
    }

    /** The query that reads every admin row, in id order, and locks them until the transaction ends. */
    public function lockedAdminsQuery(): Builder
    {
        return DB::table('users')->where('role', 'admin')->orderBy('id')->lock(self::LOCK);
    }

    /** @return list<stdClass> */
    public function lockedAdmins(): array
    {
        return array_values($this->lockedAdminsQuery()->get()->all());
    }

    public function lockedUser(string $id): ?stdClass
    {
        return DB::table('users')->where('id', $id)->lock(self::LOCK)->first();
    }

    public function emailTaken(string $email, ?string $exceptId = null): bool
    {
        $query = DB::table('users')->whereRaw('lower(email) = lower(?)', [$email]);
        if ($exceptId !== null) {
            $query->where('id', '<>', $exceptId);
        }

        return $query->exists();
    }

    /** @return bool false when the email is already taken */
    public function insert(string $id, string $email, string $name, string $passwordHash, string $role, bool $active, string $now): bool
    {
        try {
            DB::table('users')->insert([
                'id' => $id, 'email' => $email, 'name' => $name, 'password_hash' => $passwordHash,
                'role' => $role, 'active' => $active, 'created_at' => $now, 'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $values  column => new value
     * @return bool false when the email is already taken
     */
    public function update(string $id, array $values): bool
    {
        try {
            DB::table('users')->where('id', $id)->update($values);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function delete(string $id): void
    {
        DB::table('users')->where('id', $id)->delete();
    }

    public function revokeTokens(string $userId, string $now): void
    {
        DB::table('refresh_tokens')->where('user_id', $userId)->whereNull('revoked_at')->update(['revoked_at' => $now]);
    }

    /**
     * @param  array<string, string>  $equals  column => required value
     * @return array{0: list<stdClass>, 1: int} the rows of the page and the total that match
     */
    public function search(array $equals, ?bool $active, ListQuery $list): array
    {
        $query = DB::table('users');
        foreach ($equals as $column => $value) {
            $query->where($column, $value);
        }
        if ($active !== null) {
            $query->where('active', $active);
        }
        $pattern = $list->likePattern();
        if ($pattern !== null) {
            $query->where(function ($where) use ($pattern): void {
                $where->whereRaw("lower(email) like lower(?) escape '\\'", [$pattern])
                    ->orWhereRaw("lower(name) like lower(?) escape '\\'", [$pattern]);
            });
        }
        $total = $query->count();
        $list->paginate($query);

        return [array_values($query->get()->all()), $total];
    }
}
