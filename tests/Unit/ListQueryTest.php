<?php

namespace Tests\Unit;

use App\Common\ListQuery;
use App\Common\ProblemException;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Builder;
use Tests\TestCase;

class ListQueryTest extends TestCase
{
    private const SORTABLE = ['name', 'created_at'];

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    private function errors(array $query): array
    {
        try {
            ListQuery::parse($query, self::SORTABLE);
        } catch (ProblemException $e) {
            $this->assertSame(422, $e->status);
            $out = [];
            foreach ($e->errors as $error) {
                $out[$error['field']] = $error['code'];
            }

            return $out;
        }
        $this->fail('Expected a 422');
    }

    /** A query builder that compiles PostgreSQL SQL and never connects. */
    private function builder(): Builder
    {
        $connection = new PostgresConnection(fn () => throw new \LogicException('No connection in unit tests'));

        return $connection->query()->from('products');
    }

    public function test_defaults(): void
    {
        $q = ListQuery::parse([], self::SORTABLE);
        $this->assertSame([1, 20, null, false, null], [$q->page, $q->perPage, $q->sortField, $q->descending, $q->q]);
        $this->assertSame(0, $q->offset());
    }

    public function test_page_and_per_page_bounds_and_formats(): void
    {
        $this->assertSame(['page' => 'out_of_range'], $this->errors(['page' => '0']));
        $this->assertSame(['page' => 'out_of_range'], $this->errors(['page' => '-3']));
        $this->assertSame(['per_page' => 'out_of_range'], $this->errors(['per_page' => '0']));
        $this->assertSame(['per_page' => 'out_of_range'], $this->errors(['per_page' => '101']));
        $this->assertSame(['page' => 'out_of_range'], $this->errors(['page' => '99999999999999999999']));
        $this->assertSame(['page' => 'invalid_format', 'per_page' => 'invalid_format'], $this->errors(['page' => 'abc', 'per_page' => '1.5']));
        $this->assertSame(['page' => 'invalid_format'], $this->errors(['page' => ['1']]));
        $this->assertSame(['page' => 'invalid_format'], $this->errors(['page' => '']));
        $q = ListQuery::parse(['page' => '3', 'per_page' => '100'], self::SORTABLE);
        $this->assertSame(200, $q->offset());
    }

    public function test_sort_accepts_only_listed_values_with_a_descending_prefix(): void
    {
        $q = ListQuery::parse(['sort' => '-name'], self::SORTABLE);
        $this->assertSame(['name', true], [$q->sortField, $q->descending]);
        $this->assertSame(['sort' => 'invalid_value'], $this->errors(['sort' => 'price']));
        $this->assertSame(['sort' => 'invalid_value'], $this->errors(['sort' => '--name']));
        $this->assertSame(['sort' => 'invalid_value'], $this->errors(['sort' => '']));
        $this->assertSame(['sort' => 'invalid_value'], $this->errors(['sort' => ['name']]));
    }

    public function test_sort_names_can_map_to_qualified_columns_and_have_a_default(): void
    {
        $q = ListQuery::parse([], ['price' => 'products.price_cents'], '-price');
        $this->assertSame(['products.price_cents', true], [$q->sortField, $q->descending]);
    }

    public function test_q_empty_is_ignored_and_u0000_is_invalid_format(): void
    {
        $this->assertNull(ListQuery::parse(['q' => ''], self::SORTABLE)->q);
        $this->assertSame(' a ', ListQuery::parse(['q' => ' a '], self::SORTABLE)->q);
        $this->assertSame(['q' => 'invalid_format'], $this->errors(['q' => "a\0b"]));
        $this->assertSame(['q' => 'invalid_format'], $this->errors(['q' => ['a']]));
    }

    public function test_all_invalid_parameters_are_reported_together(): void
    {
        $this->assertSame(['page' => 'out_of_range', 'sort' => 'invalid_value', 'q' => 'invalid_format'], $this->errors(['page' => '0', 'sort' => 'x', 'q' => "\0"]));
    }

    public function test_like_pattern_escapes_wildcards(): void
    {
        $this->assertSame('%50\%\_a\\\\b%', ListQuery::parse(['q' => '50%_a\\b'], self::SORTABLE)->likePattern());
        $this->assertNull(ListQuery::parse([], self::SORTABLE)->likePattern());
    }

    public function test_it_builds_the_search_order_and_window(): void
    {
        $q = ListQuery::parse(['q' => 'Ab', 'sort' => '-name', 'page' => '2', 'per_page' => '10'], self::SORTABLE);
        $builder = $this->builder();
        $q->applySearch($builder, ['name', 'sku']);
        $q->paginate($builder);
        $this->assertSame('select * from "products" where ("name"::text ilike ? or "sku"::text ilike ?) order by "name" desc, "id" asc limit 10 offset 10', $builder->toSql());
        $this->assertSame(['%Ab%', '%Ab%'], $builder->getBindings());
    }

    public function test_without_sort_the_order_is_by_id_only(): void
    {
        $builder = $this->builder();
        $q = ListQuery::parse([], self::SORTABLE);
        $q->applySearch($builder, ['name']);
        $q->paginate($builder);
        $this->assertSame('select * from "products" order by "id" asc limit 20 offset 0', $builder->toSql());
    }

    public function test_envelope_for_the_first_middle_and_last_pages(): void
    {
        $path = '/api/v1/products';
        $first = ListQuery::parse(['per_page' => '2'], self::SORTABLE)->envelope([1, 2], 5, $path);
        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 5, 'total_pages' => 3], $first['meta']);
        $this->assertSame([
            'self' => "$path?page=1&per_page=2", 'first' => "$path?page=1&per_page=2", 'prev' => null,
            'next' => "$path?page=2&per_page=2", 'last' => "$path?page=3&per_page=2",
        ], $first['links']);

        $middle = ListQuery::parse(['per_page' => '2', 'page' => '2'], self::SORTABLE)->envelope([3, 4], 5, $path);
        $this->assertSame("$path?page=1&per_page=2", $middle['links']['prev']);
        $this->assertSame("$path?page=3&per_page=2", $middle['links']['next']);

        $last = ListQuery::parse(['per_page' => '2', 'page' => '3'], self::SORTABLE)->envelope([5], 5, $path);
        $this->assertNull($last['links']['next']);
        $this->assertSame("$path?page=2&per_page=2", $last['links']['prev']);
    }

    public function test_envelope_with_no_results_and_past_the_last_page(): void
    {
        $empty = ListQuery::parse([], self::SORTABLE)->envelope([], 0, '/x');
        $this->assertSame(['page' => 1, 'per_page' => 20, 'total' => 0, 'total_pages' => 0], $empty['meta']);
        $this->assertSame([], $empty['data']);
        $this->assertSame('/x?page=1&per_page=20', $empty['links']['last']);
        $this->assertNull($empty['links']['next']);
        $this->assertNull($empty['links']['prev']);

        $past = ListQuery::parse(['page' => '9'], self::SORTABLE)->envelope([], 3, '/x');
        $this->assertSame(1, $past['meta']['total_pages']);
        $this->assertNull($past['links']['next']);
        $this->assertSame('/x?page=1&per_page=20', $past['links']['prev']);
        $this->assertSame('/x?page=9&per_page=20', $past['links']['self']);
    }

    public function test_exact_multiple_total_pages(): void
    {
        $this->assertSame(2, ListQuery::parse(['per_page' => '5'], self::SORTABLE)->envelope([], 10, '/x')['meta']['total_pages']);
    }

    public function test_links_keep_filters_sort_and_search_encoded(): void
    {
        $q = ListQuery::parse(['category_id' => 'abc', 'sort' => '-name', 'q' => 'a b&c', 'page' => '1'], self::SORTABLE);
        $this->assertSame('/x?page=1&per_page=20&category_id=abc&sort=-name&q=a%20b%26c', $q->envelope([], 0, '/x')['links']['self']);
    }
}
