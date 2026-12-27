<?php

namespace App\Common;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Http\Request;

/**
 * Pagination, sort and search of every listing (annex A.3).
 *
 * @phpstan-import-type FieldError from ProblemException
 */
final class ListQuery
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    /** Longest accepted q, in code points. */
    public const MAX_Q_LENGTH = 200;

    /** @param  array<array-key, mixed>  $params  the query string as received, to rebuild the links */
    private function __construct(
        public readonly int $page,
        public readonly int $perPage,
        public readonly ?string $sortField,
        public readonly bool $descending,
        public readonly ?string $q,
        private readonly array $params,
    ) {}

    /**
     * @param  list<string>|array<string, string>  $sortable  allowed sort names, or name => column
     */
    public static function fromRequest(Request $request, array $sortable, ?string $defaultSort = null): self
    {
        return self::parse($request->query(), $sortable, $defaultSort);
    }

    /**
     * @param  array<array-key, mixed>  $query
     * @param  list<string>|array<string, string>  $sortable  allowed sort names, or name => column
     * @param  string|null  $defaultSort  a sort name, with `-` for descending; only the id order when null
     *
     * @throws ProblemException 422 with an error for each invalid parameter
     */
    public static function parse(array $query, array $sortable, ?string $defaultSort = null): self
    {
        $errors = [];
        $page = self::integer($query, 'page', 1, 1, PHP_INT_MAX / self::MAX_PER_PAGE, $errors);
        $perPage = self::integer($query, 'per_page', self::DEFAULT_PER_PAGE, 1, self::MAX_PER_PAGE, $errors);

        $sort = $defaultSort;
        if (array_key_exists('sort', $query)) {
            $sort = $query['sort'];
            if (! is_string($sort) || str_contains($sort, "\0")) {
                $errors[] = ProblemDetails::error('sort', is_string($sort) ? 'invalid_format' : 'invalid_value');
            }
        }
        $names = array_is_list($sortable) ? $sortable : array_keys($sortable);
        $field = null;
        $descending = false;
        if (is_string($sort) && ! str_contains($sort, "\0")) {
            $descending = str_starts_with($sort, '-');
            $field = $descending ? substr($sort, 1) : $sort;
            if (! in_array($field, $names, true)) {
                $errors[] = ProblemDetails::error('sort', 'invalid_value');
                $field = null;
            }
        }

        $q = null;
        if (array_key_exists('q', $query)) {
            if (! is_string($query['q']) || str_contains($query['q'], "\0")) {
                $errors[] = ProblemDetails::error('q', 'invalid_format');
            } elseif (mb_strlen($query['q'], 'UTF-8') > self::MAX_Q_LENGTH) {
                $errors[] = ProblemDetails::error('q', 'too_long');
            } elseif ($query['q'] !== '') {
                $q = $query['q'];
            }
        }

        if ($errors !== []) {
            throw ProblemException::validation($errors);
        }
        $column = $field === null ? null : (array_is_list($sortable) ? $field : $sortable[$field]);

        return new self((int) $page, (int) $perPage, $column, $descending, $q, $query);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** The ILIKE pattern of q for a substring search; null when there is no search. */
    public function likePattern(): ?string
    {
        return $this->q === null ? null : '%'.addcslashes($this->q, '\\%_').'%';
    }

    /**
     * Adds the search over $searchColumns. Count the query after this, then call paginate().
     *
     * @param  list<string>  $searchColumns
     */
    public function applySearch(BuilderContract $query, array $searchColumns): void
    {
        $pattern = $this->likePattern();
        if ($pattern !== null && $searchColumns !== []) {
            $query->where(function ($where) use ($searchColumns, $pattern): void {
                foreach ($searchColumns as $column) {
                    $where->orWhere($column, 'ilike', $pattern);
                }
            });
        }
    }

    /**
     * Adds the order (ties broken by id ascending) and the page window; call after counting the filtered query.
     */
    public function paginate(BuilderContract $query, string $idColumn = 'id'): void
    {
        if ($this->sortField !== null) {
            $query->orderBy($this->sortField, $this->descending ? 'desc' : 'asc');
        }
        $query->orderBy($idColumn, 'asc')->offset($this->offset())->limit($this->perPage);
    }

    /**
     * @param  list<mixed>  $items
     * @return array{data: list<mixed>, meta: array{page: int, per_page: int, total: int, total_pages: int}, links: array<string, string|null>}
     */
    public function envelope(array $items, int $total, string $path): array
    {
        $totalPages = $total > 0 ? (int) ceil($total / $this->perPage) : 0;
        $last = max($totalPages, 1);

        return [
            'data' => $items,
            'meta' => ['page' => $this->page, 'per_page' => $this->perPage, 'total' => $total, 'total_pages' => $totalPages],
            'links' => [
                'self' => $this->link($path, $this->page),
                'first' => $this->link($path, 1),
                'prev' => $this->page > 1 ? $this->link($path, min($this->page - 1, $last)) : null,
                'next' => $this->page < $totalPages ? $this->link($path, $this->page + 1) : null,
                'last' => $this->link($path, $last),
            ],
        ];
    }

    private function link(string $path, int $page): string
    {
        $others = array_diff_key($this->params, ['page' => 1, 'per_page' => 1]);

        return $path.'?'.http_build_query(['page' => $page, 'per_page' => $this->perPage] + $others, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param  array<array-key, mixed>  $query
     * @param  list<FieldError>  $errors
     */
    private static function integer(array $query, string $name, int $default, int $min, int|float $max, array &$errors): int
    {
        if (! array_key_exists($name, $query)) {
            return $default;
        }
        $value = $query[$name];
        if (! is_string($value) || preg_match('/^-?\d+$/', $value) !== 1) {
            $errors[] = ProblemDetails::error($name, 'invalid_format');

            return $default;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false || $number < $min || $number > $max) {
            $errors[] = ProblemDetails::error($name, 'out_of_range');

            return $default;
        }

        return $number;
    }
}
