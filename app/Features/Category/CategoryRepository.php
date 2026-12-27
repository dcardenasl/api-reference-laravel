<?php

namespace App\Features\Category;

use App\Common\ListQuery;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Storage of the categories. A delete locks the row FOR UPDATE; a product write takes FOR SHARE on its category
 * (see ProductRepository), so a delete and a product create on the same category queue up in either order.
 */
class CategoryRepository
{
    /** @var string a lock that conflicts with the FOR SHARE of a product write */
    public const LOCK = 'for update';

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
        return DB::table('categories')->where('id', $id)->first();
    }

    public function locked(string $id): ?stdClass
    {
        return DB::table('categories')->where('id', $id)->lock(self::LOCK)->first();
    }

    public function nameTaken(string $name, ?string $exceptId = null): bool
    {
        $query = DB::table('categories')->whereRaw('lower(name) = lower(?)', [$name]);
        if ($exceptId !== null) {
            $query->where('id', '<>', $exceptId);
        }

        return $query->exists();
    }

    public function hasProducts(string $id): bool
    {
        return DB::table('products')->where('category_id', $id)->exists();
    }

    /** @return bool false when the name is already taken */
    public function insert(string $id, string $name, ?string $description, string $now): bool
    {
        try {
            DB::table('categories')->insert([
                'id' => $id, 'name' => $name, 'description' => $description, 'created_at' => $now, 'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $values  column => new value
     * @return bool false when the name is already taken
     */
    public function update(string $id, array $values): bool
    {
        try {
            DB::table('categories')->where('id', $id)->update($values);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function delete(string $id): void
    {
        DB::table('categories')->where('id', $id)->delete();
    }

    /** @return array{0: list<stdClass>, 1: int} the rows of the page and the total that match */
    public function search(ListQuery $list): array
    {
        $query = DB::table('categories');
        $pattern = $list->likePattern();
        if ($pattern !== null) {
            $query->where(function ($where) use ($pattern): void {
                $where->whereRaw("lower(name) like lower(?) escape '\\'", [$pattern])
                    ->orWhereRaw("lower(description) like lower(?) escape '\\'", [$pattern]);
            });
        }
        $total = $query->count();
        $list->paginate($query);

        return [array_values($query->get()->all()), $total];
    }
}
