<?php

namespace App\Features\Product;

use App\Common\ListQuery;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Storage of the products. A write that names a category first takes FOR SHARE on it, which a category delete waits for. */
class ProductRepository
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
        return DB::table('products')->where('id', $id)->first();
    }

    public function locked(string $id): ?stdClass
    {
        return DB::table('products')->where('id', $id)->lock(self::LOCK)->first();
    }

    /** Locks the category until the transaction ends, so it cannot be deleted under the product. */
    public function categoryExistsLocked(string $categoryId): bool
    {
        return DB::table('categories')->where('id', $categoryId)->lock('for share')->exists();
    }

    public function skuTaken(string $sku, ?string $exceptId = null): bool
    {
        $query = DB::table('products')->whereRaw('lower(sku) = lower(?)', [$sku]);
        if ($exceptId !== null) {
            $query->where('id', '<>', $exceptId);
        }

        return $query->exists();
    }

    /**
     * @param  array<string, mixed>  $values  every column of the new row
     * @return bool false when the sku is already taken
     */
    public function insert(array $values): bool
    {
        try {
            DB::table('products')->insert($values);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $values  column => new value
     * @return bool false when the sku is already taken
     */
    public function update(string $id, array $values): bool
    {
        try {
            DB::table('products')->where('id', $id)->update($values);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function delete(string $id): void
    {
        DB::table('products')->where('id', $id)->delete();
    }

    /**
     * @param  array{category_id: ?string, active: ?bool, min_price: ?int, max_price: ?int}  $filters
     * @return array{0: list<stdClass>, 1: int} the rows of the page and the total that match
     */
    public function search(array $filters, ListQuery $list): array
    {
        $query = DB::table('products');
        if ($filters['category_id'] !== null) {
            $query->where('category_id', $filters['category_id']);
        }
        if ($filters['active'] !== null) {
            $query->where('active', $filters['active']);
        }
        if ($filters['min_price'] !== null) {
            $query->where('price_cents', '>=', $filters['min_price']);
        }
        if ($filters['max_price'] !== null) {
            $query->where('price_cents', '<=', $filters['max_price']);
        }
        $pattern = $list->likePattern();
        if ($pattern !== null) {
            $query->where(function ($where) use ($pattern): void {
                $where->whereRaw("lower(name) like lower(?) escape '\\'", [$pattern])
                    ->orWhereRaw("lower(sku) like lower(?) escape '\\'", [$pattern])
                    ->orWhereRaw("lower(description) like lower(?) escape '\\'", [$pattern]);
            });
        }
        $total = $query->count();
        $list->paginate($query);

        return [array_values($query->get()->all()), $total];
    }
}
