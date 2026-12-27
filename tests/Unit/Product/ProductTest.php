<?php

namespace Tests\Unit\Product;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use InMemoryCatalogDatabase;

    /** @var array<string, string> */
    private array $headers;

    private string $actor;

    private string $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCatalogDatabase();
        [$this->actor, $this->headers] = $this->signIn('user');
        $this->category = $this->makeCategory();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return [...['sku' => 'ABC-1', 'name' => 'Widget', 'price_cents' => 1500, 'category_id' => $this->category], ...$overrides];
    }

    public function test_every_route_needs_a_token(): void
    {
        $id = (string) Str::uuid();
        foreach ([['get', '/products'], ['post', '/products'], ['get', "/products/{$id}"], ['patch', "/products/{$id}"], ['delete', "/products/{$id}"]] as [$verb, $path]) {
            $this->json(strtoupper($verb), '/api/v1'.$path, ['x' => 1])->assertStatus(401);
        }
    }

    public function test_create_read_update_and_delete_a_product_with_audit(): void
    {
        $created = $this->postJson('/api/v1/products', $this->body(), $this->headers);
        $created->assertStatus(201)
            ->assertJsonPath('sku', 'ABC-1')->assertJsonPath('price_cents', 1500)->assertJsonPath('stock', 0)
            ->assertJsonPath('active', true)->assertJsonPath('description', null)->assertJsonPath('category_id', $this->category);
        $id = $created->json('id');
        $this->assertSame("/api/v1/products/{$id}", $created->headers->get('Location'));
        $keys = array_keys($created->json());
        sort($keys);
        $this->assertSame(['active', 'category_id', 'created_at', 'description', 'id', 'name', 'price_cents', 'sku', 'stock', 'updated_at'], $keys);

        $this->getJson("/api/v1/products/{$id}", $this->headers)->assertOk()->assertJsonPath('name', 'Widget');
        $this->getJson('/api/v1/products/not-a-uuid', $this->headers)->assertStatus(404);
        $this->getJson('/api/v1/products/'.Str::uuid(), $this->headers)->assertStatus(404);

        $updated = $this->patchJson("/api/v1/products/{$id}", ['price_cents' => 0, 'stock' => 7, 'active' => false, 'description' => 'New'], $this->headers);
        $updated->assertOk()->assertJsonPath('price_cents', 0)->assertJsonPath('stock', 7)->assertJsonPath('active', false)->assertJsonPath('sku', 'ABC-1');
        $this->assertSame($created->json('created_at'), $updated->json('created_at'));
        $this->patchJson('/api/v1/products/'.Str::uuid(), ['stock' => 1], $this->headers)->assertStatus(404);

        $this->deleteJson("/api/v1/products/{$id}", [], $this->headers)->assertNoContent();
        $this->getJson("/api/v1/products/{$id}", $this->headers)->assertStatus(404);
        $this->deleteJson("/api/v1/products/{$id}", [], $this->headers)->assertStatus(404);

        $entries = DB::table('audit_entries')->where('entity_id', $id)->orderBy('occurred_at')->get();
        $this->assertSame(['create', 'update', 'delete'], $entries->pluck('action')->all());
        $this->assertSame('product', $entries[0]->entity_type);
        $this->assertSame($this->actor, $entries[0]->actor_id);
        $changes = json_decode((string) $entries[1]->changes, true);
        $changed = array_keys($changes['before']);
        sort($changed);
        $this->assertSame(['active', 'description', 'price_cents', 'stock'], array_values(array_diff($changed, ['updated_at'])));
        $this->assertArrayNotHasKey('sku', $changes['after']);
    }

    public function test_a_duplicate_sku_is_409_ignoring_case_on_create_and_update(): void
    {
        $this->postJson('/api/v1/products', $this->body(), $this->headers)->assertStatus(201);
        $other = $this->postJson('/api/v1/products', $this->body(['sku' => 'XYZ-2']), $this->headers)->json('id');

        $this->postJson('/api/v1/products', $this->body(['sku' => 'abc-1']), $this->headers)->assertStatus(409);
        $this->patchJson("/api/v1/products/{$other}", ['sku' => 'Abc-1'], $this->headers)->assertStatus(409);
        $this->patchJson("/api/v1/products/{$other}", ['sku' => 'xyz-2'], $this->headers)->assertOk();
        $this->assertSame(2, DB::table('products')->count());
        $this->assertSame(3, DB::table('audit_entries')->where('entity_type', 'product')->count());
    }

    public function test_a_missing_category_is_422_unknown_reference_and_a_non_uuid_is_invalid_format(): void
    {
        $this->postJson('/api/v1/products', $this->body(['category_id' => (string) Str::uuid()]), $this->headers)
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'category_id')->assertJsonPath('errors.0.code', 'unknown_reference');
        $this->postJson('/api/v1/products', $this->body(['category_id' => 'nope']), $this->headers)
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'category_id')->assertJsonPath('errors.0.code', 'invalid_format');
        $id = $this->postJson('/api/v1/products', $this->body(), $this->headers)->json('id');
        $this->patchJson("/api/v1/products/{$id}", ['category_id' => (string) Str::uuid()], $this->headers)->assertStatus(422)->assertJsonPath('errors.0.code', 'unknown_reference');
        $this->patchJson("/api/v1/products/{$id}", ['category_id' => 'nope'], $this->headers)->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_format');
        $other = $this->makeCategory('Toys');
        $this->patchJson("/api/v1/products/{$id}", ['category_id' => strtoupper($other)], $this->headers)->assertOk()->assertJsonPath('category_id', $other);
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_names_are_trimmed_before_validation_and_storage(): void
    {
        $letters = str_repeat('a', 120);
        $created = $this->postJson('/api/v1/products', $this->body(['name' => "  {$letters}  "]), $this->headers);
        $created->assertStatus(201)->assertJsonPath('name', $letters);
        $id = $created->json('id');

        $this->postJson('/api/v1/products', $this->body(['sku' => 'BLANK-1', 'name' => '   ']), $this->headers)->assertStatus(422);
        $this->patchJson("/api/v1/products/{$id}", ['name' => '   '], $this->headers)->assertStatus(422);
        $this->patchJson("/api/v1/products/{$id}", ['name' => "  {$letters}  "], $this->headers)->assertOk()->assertJsonPath('name', $letters);
        $this->patchJson("/api/v1/products/{$id}", ['name' => '  Widget '], $this->headers)->assertOk()->assertJsonPath('name', 'Widget');
    }

    public function test_the_body_is_validated_strictly(): void
    {
        $id = $this->postJson('/api/v1/products', $this->body(), $this->headers)->json('id');
        $cases = [
            [['sku' => 'ab'], 'sku', 'too_short'],
            [['sku' => str_repeat('a', 41)], 'sku', 'too_long'],
            [['sku' => 'has space'], 'sku', 'invalid_format'],
            [['sku' => "abc\n"], 'sku', 'invalid_format'],
            [['name' => ''], 'name', 'required'],
            [['name' => str_repeat('a', 121)], 'name', 'too_long'],
            [['description' => str_repeat('a', 2001)], 'description', 'too_long'],
            [['price_cents' => 12.5], 'price_cents', 'invalid_format'],
            [['price_cents' => '100'], 'price_cents', 'invalid_format'],
            [['price_cents' => -1], 'price_cents', 'out_of_range'],
            [['price_cents' => 100000001], 'price_cents', 'out_of_range'],
            [['stock' => -1], 'stock', 'out_of_range'],
            [['stock' => 'x'], 'stock', 'invalid_format'],
            [['active' => 'true'], 'active', 'invalid_format'],
            [['id' => 'x'], 'id', 'unknown_field'],
            [['created_at' => 'x'], 'created_at', 'unknown_field'],
        ];
        foreach ($cases as [$override, $field, $code]) {
            $response = $this->postJson('/api/v1/products', $this->body($override), $this->headers)->assertStatus(422);
            $this->assertSame($field, $response->json('errors.0.field'), var_export($override, true));
            $this->assertSame($code, $response->json('errors.0.code'), var_export($override, true));
        }
        $this->postJson('/api/v1/products', ['sku' => 'OK-1'], $this->headers)->assertStatus(422)->assertJsonCount(3, 'errors');
        $this->postJson('/api/v1/products', $this->body(['sku' => 'MAX-1', 'price_cents' => 100000000, 'stock' => 5, 'active' => false, 'description' => null]), $this->headers)->assertStatus(201);
        $this->patchJson("/api/v1/products/{$id}", ['price_cents' => 1.5], $this->headers)->assertStatus(422);
        $this->call('PATCH', "/api/v1/products/{$id}", [], [], [], ['HTTP_AUTHORIZATION' => $this->headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(422)->assertJsonPath('errors.0.field', 'body');
        $this->call('POST', '/api/v1/products', [], [], [], ['HTTP_AUTHORIZATION' => $this->headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '[]')->assertStatus(400);
        $this->assertSame(2, DB::table('products')->count());
    }

    public function test_the_list_filters_sorts_and_searches(): void
    {
        $toys = $this->makeCategory('Toys');
        $items = [
            ['sku' => 'AAA-1', 'name' => 'Red ball', 'price_cents' => 500, 'category_id' => $toys, 'description' => 'Bouncy'],
            ['sku' => 'BBB-2', 'name' => 'Blue book', 'price_cents' => 2500, 'category_id' => $this->category, 'active' => false],
            ['sku' => 'CCC-3', 'name' => 'Green pen', 'price_cents' => 1000, 'category_id' => $this->category, 'description' => 'writes in RED'],
        ];
        foreach ($items as $item) {
            $this->postJson('/api/v1/products', $item, $this->headers)->assertStatus(201);
        }
        $skus = fn (string $query): array => array_column($this->getJson('/api/v1/products'.$query, $this->headers)->assertOk()->json('data'), 'sku');

        $this->assertEqualsCanonicalizing(['AAA-1', 'BBB-2', 'CCC-3'], $skus(''));
        $this->assertSame(['AAA-1', 'CCC-3', 'BBB-2'], $skus('?sort=price_cents'));
        $this->assertSame(['BBB-2', 'CCC-3', 'AAA-1'], $skus('?sort=-price_cents'));
        $this->assertSame(['AAA-1', 'CCC-3', 'BBB-2'], $skus('?sort=-name'));
        $this->assertSame(['BBB-2', 'CCC-3'], $skus('?category_id='.$this->category.'&sort=name'));
        $this->assertSame(['AAA-1'], $skus('?category_id='.strtoupper($toys)));
        $this->assertSame(['AAA-1', 'CCC-3'], $skus('?active=true&sort=-name'));
        $this->assertSame(['BBB-2'], $skus('?active=false'));
        $this->assertSame(['CCC-3', 'BBB-2'], $skus('?min_price_cents=1000&sort=price_cents'));
        $this->assertSame(['AAA-1', 'CCC-3'], $skus('?max_price_cents=1000&sort=price_cents'));
        $this->assertSame(['CCC-3'], $skus('?min_price_cents=1000&max_price_cents=1000'));
        $this->assertEqualsCanonicalizing(['AAA-1', 'CCC-3'], $skus('?q=red'));
        $this->assertSame(['BBB-2'], $skus('?q=bbb-'));
        $this->assertSame([], $skus('?q=%25'));
        $this->assertSame(['CCC-3'], $skus('?q=red&category_id='.$this->category));
        $this->getJson('/api/v1/products?per_page=2&sort=name', $this->headers)->assertJsonPath('meta.total', 3)->assertJsonPath('meta.total_pages', 2)->assertJsonCount(2, 'data');
    }

    public function test_every_invalid_query_parameter_is_reported(): void
    {
        $response = $this->getJson('/api/v1/products?category_id=nope&active=maybe&min_price_cents=abc&max_price_cents=-1&sort=sku', $this->headers)->assertStatus(422);
        $errors = [];
        foreach ($response->json('errors') as $error) {
            $errors[$error['field']] = $error['code'];
        }
        ksort($errors);
        $this->assertSame(['active' => 'invalid_value', 'category_id' => 'invalid_format', 'max_price_cents' => 'out_of_range', 'min_price_cents' => 'invalid_format', 'sort' => 'invalid_value'], $errors);
        $this->getJson('/api/v1/products?min_price_cents=99999999999999999999', $this->headers)->assertStatus(422)->assertJsonPath('errors.0.code', 'out_of_range');
    }
}
