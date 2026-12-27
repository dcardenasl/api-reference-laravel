<?php

namespace App\Features\Category;

use App\Common\ListQuery;
use App\Common\ProblemException;
use App\Features\Audit\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use stdClass;

/**
 * Categories (annex A.6). Every write runs in one transaction with its audit entry. A delete locks the category row
 * and then looks for products, so a product created at the same time either is seen (409) or fails its own
 * reference check (422), never both succeed.
 */
class CategoryService
{
    public function __construct(
        private readonly CategoryRepository $repository,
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
        $list = ListQuery::parse($query, ['name', 'created_at'], 'name');
        [$rows, $total] = $this->repository->search($list);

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
     * @param  array<string, mixed>  $input  name and optionally description
     * @return array<string, mixed>
     *
     * @throws ProblemException 409 when the name is taken
     */
    public function create(string $actorId, array $input): array
    {
        $id = (string) Str::uuid();
        $now = self::stamp(Carbon::now());

        return $this->repository->transaction(function () use ($actorId, $input, $id, $now): array {
            $name = trim((string) $input['name']);
            $description = isset($input['description']) ? (string) $input['description'] : null;
            if ($this->repository->nameTaken($name) || ! $this->repository->insert($id, $name, $description, $now)) {
                throw ProblemException::conflict('The category name is already in use.');
            }
            $created = self::present($this->row($id));
            $this->audit->recordCreate($actorId, 'category', $id, $created);

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $input  any of name, description
     * @return array<string, mixed>
     *
     * @throws ProblemException 404, or 409 when the name is taken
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
            if (array_key_exists('name', $input)) {
                $name = trim((string) $input['name']);
                if ($this->repository->nameTaken($name, $id)) {
                    throw ProblemException::conflict('The category name is already in use.');
                }
                $values['name'] = $name;
            }
            if (array_key_exists('description', $input)) {
                $values['description'] = $input['description'] === null ? null : (string) $input['description'];
            }
            $values['updated_at'] = $now;
            if (! $this->repository->update($id, $values)) {
                throw ProblemException::conflict('The category name is already in use.');
            }
            $after = self::present($this->row($id));
            $this->audit->recordUpdate($actorId, 'category', $id, $before, $after);

            return $after;
        });
    }

    /** @throws ProblemException 404, or 409 when the category has products */
    public function delete(string $actorId, string $id): void
    {
        if (! Str::isUuid($id)) {
            throw ProblemException::notFound();
        }
        $id = strtolower($id);

        $this->repository->transaction(function () use ($actorId, $id): void {
            $row = $this->repository->locked($id) ?? throw ProblemException::notFound();
            if ($this->repository->hasProducts($id)) {
                throw ProblemException::conflict('The category still has products.');
            }
            $this->repository->delete($id);
            $this->audit->recordDelete($actorId, 'category', $id, self::present($row));
        });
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
            'name' => (string) $row->name,
            'description' => $row->description === null ? null : (string) $row->description,
            'created_at' => self::stamp(Carbon::parse((string) $row->created_at)),
            'updated_at' => self::stamp(Carbon::parse((string) $row->updated_at)),
        ];
    }

    private static function stamp(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
