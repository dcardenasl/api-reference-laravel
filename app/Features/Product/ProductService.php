<?php

namespace App\Features\Product;

use App\Common\ListQuery;
use App\Common\ProblemDetails;
use App\Common\ProblemException;
use App\Features\Audit\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use stdClass;

/**
 * Products (annex A.6). Every write runs in one transaction with its audit entry. A write that names a category
 * locks that category row FOR SHARE first, so a concurrent category delete waits and then sees the product (409),
 * or ran first and the reference is reported as unknown (422). A duplicate sku is 409 even when two creates race:
 * the unique index decides and the loser is mapped to the same conflict.
 */
class ProductService
{
    private const SORTABLE = ['name', 'price_cents', 'created_at'];

    public function __construct(
        private readonly ProductRepository $repository,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $query  the query string of the request
     * @return array<string, mixed>
     *
     * @throws ProblemException 422 with an error for each invalid parameter
     */
    public function list(array $query, string $path): array
    {
        $errors = [];
        $list = null;
        try {
            $list = ListQuery::parse($query, self::SORTABLE, '-created_at');
        } catch (ProblemException $e) {
            $errors = $e->errors;
        }
        $filters = ['category_id' => null, 'active' => null, 'min_price' => null, 'max_price' => null];
        if (array_key_exists('category_id', $query)) {
            if (is_string($query['category_id']) && Str::isUuid($query['category_id'])) {
                $filters['category_id'] = strtolower($query['category_id']);
            } else {
                $errors[] = ProblemDetails::error('category_id', 'invalid_format');
            }
        }
        if (array_key_exists('active', $query)) {
            if (in_array($query['active'], ['true', 'false'], true)) {
                $filters['active'] = $query['active'] === 'true';
            } else {
                $errors[] = ProblemDetails::error('active', 'invalid_value');
            }
        }
        foreach (['min_price_cents' => 'min_price', 'max_price_cents' => 'max_price'] as $param => $key) {
            if (! array_key_exists($param, $query)) {
                continue;
            }
            $value = $query[$param];
            if (! is_string($value) || preg_match('/^-?\d+$/', $value) !== 1) {
                $errors[] = ProblemDetails::error($param, 'invalid_format');
            } elseif (($number = filter_var($value, FILTER_VALIDATE_INT)) === false || $number < 0) {
                $errors[] = ProblemDetails::error($param, 'out_of_range');
            } else {
                $filters[$key] = $number;
            }
        }
        if ($errors !== [] || $list === null) {
            throw ProblemException::validation($errors);
        }

        [$rows, $total] = $this->repository->search($filters, $list);

        return $list->envelope(array_map(self::present(...), $rows), $total, $path);
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        $row = Str::isUuid($id) ? $this->repository->find(strtolower($id)) : null;
        if ($row === null) {
            throw ProblemException::notFound();
        }

        return self::present($row);
    }

    /**
     * @param  array<string, mixed>  $input  sku, name, price_cents, category_id and optionally description, stock, active
     * @return array<string, mixed>
     *
     * @throws ProblemException 409 when the sku is taken, 422 when the category does not exist
     */
    public function create(string $actorId, array $input): array
    {
        $id = (string) Str::uuid();
        $now = self::stamp(Carbon::now());

        return $this->repository->transaction(function () use ($actorId, $input, $id, $now): array {
            $categoryId = strtolower((string) $input['category_id']);
            $this->assertCategory($categoryId);
            $sku = (string) $input['sku'];
            if ($this->repository->skuTaken($sku) || ! $this->repository->insert([
                'id' => $id, 'sku' => $sku, 'name' => trim((string) $input['name']),
                'description' => isset($input['description']) ? (string) $input['description'] : null,
                'price_cents' => (int) $input['price_cents'], 'category_id' => $categoryId,
                'stock' => (int) ($input['stock'] ?? 0), 'active' => (bool) ($input['active'] ?? true),
                'created_at' => $now, 'updated_at' => $now,
            ])) {
                throw ProblemException::conflict('The sku is already in use.');
            }
            $created = self::present($this->row($id));
            $this->audit->recordCreate($actorId, 'product', $id, $created);

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $input  any input field of a product
     * @return array<string, mixed>
     *
     * @throws ProblemException 404, 409 when the sku is taken, 422 when the category does not exist
     */
    public function update(string $actorId, string $id, array $input): array
    {
        if (! Str::isUuid($id)) {
            throw ProblemException::notFound();
        }
        $id = strtolower($id);
        $now = self::stamp(Carbon::now());

        return $this->repository->transaction(function () use ($actorId, $id, $input, $now): array {
            $row = $this->repository->locked($id) ?? throw ProblemException::notFound();
            $before = self::present($row);

            $values = [];
            if (array_key_exists('category_id', $input)) {
                $values['category_id'] = strtolower((string) $input['category_id']);
                $this->assertCategory($values['category_id']);
            }
            if (array_key_exists('sku', $input)) {
                $values['sku'] = (string) $input['sku'];
                if ($this->repository->skuTaken($values['sku'], $id)) {
                    throw ProblemException::conflict('The sku is already in use.');
                }
            }
            if (array_key_exists('name', $input)) {
                $values['name'] = trim((string) $input['name']);
            }
            if (array_key_exists('description', $input)) {
                $values['description'] = $input['description'] === null ? null : (string) $input['description'];
            }
            if (array_key_exists('price_cents', $input)) {
                $values['price_cents'] = (int) $input['price_cents'];
            }
            if (array_key_exists('stock', $input)) {
                $values['stock'] = (int) $input['stock'];
            }
            if (array_key_exists('active', $input)) {
                $values['active'] = (bool) $input['active'];
            }
            $values['updated_at'] = $now;
            if (! $this->repository->update($id, $values)) {
                throw ProblemException::conflict('The sku is already in use.');
            }
            $after = self::present($this->row($id));
            $this->audit->recordUpdate($actorId, 'product', $id, $before, $after);

            return $after;
        });
    }

    /** @throws ProblemException 404 */
    public function delete(string $actorId, string $id): void
    {
        if (! Str::isUuid($id)) {
            throw ProblemException::notFound();
        }
        $id = strtolower($id);

        $this->repository->transaction(function () use ($actorId, $id): void {
            $row = $this->repository->locked($id) ?? throw ProblemException::notFound();
            $this->repository->delete($id);
            $this->audit->recordDelete($actorId, 'product', $id, self::present($row));
        });
    }

    /** @throws ProblemException 422 unknown_reference; keeps the category locked until the transaction ends */
    private function assertCategory(string $categoryId): void
    {
        if (! $this->repository->categoryExistsLocked($categoryId)) {
            throw ProblemException::validation([ProblemDetails::error('category_id', 'unknown_reference')]);
        }
    }

    private function row(string $id): stdClass
    {
        return $this->repository->find($id) ?? throw ProblemException::notFound();
    }

    /** @return array<string, mixed> */
    private static function present(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'sku' => (string) $row->sku,
            'name' => (string) $row->name,
            'description' => $row->description === null ? null : (string) $row->description,
            'price_cents' => (int) $row->price_cents,
            'category_id' => (string) $row->category_id,
            'stock' => (int) $row->stock,
            'active' => (bool) $row->active,
            'created_at' => self::stamp(Carbon::parse((string) $row->created_at)),
            'updated_at' => self::stamp(Carbon::parse((string) $row->updated_at)),
        ];
    }

    private static function stamp(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
