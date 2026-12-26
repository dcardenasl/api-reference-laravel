<?php

namespace Tests\Unit\Product;

use App\Common\ProblemException;
use App\Features\Audit\AuditService;
use App\Features\Category\CategoryService;
use App\Features\Product\ProductRepository;
use App\Features\Product\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductServiceTest extends TestCase
{
    use InMemoryCatalogDatabase;

    private ProductService $products;

    private CategoryService $categories;

    private string $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCatalogDatabase();
        $this->products = $this->app->make(ProductService::class);
        $this->categories = $this->app->make(CategoryService::class);
        $this->actor = $this->makeUser();
    }

    private function assertProblem(int $status, callable $call): ProblemException
    {
        try {
            $call();
        } catch (ProblemException $e) {
            $this->assertSame($status, $e->status);

            return $e;
        }
        $this->fail("Expected problem {$status}.");
    }

    public function test_a_create_stores_the_product_and_one_audit_entry_in_the_same_transaction(): void
    {
        $category = $this->makeCategory();

        $product = $this->products->create($this->actor, ['sku' => 'ABC-1', 'name' => ' Widget ', 'price_cents' => 10, 'category_id' => strtoupper($category)]);

        $this->assertSame('Widget', $product['name']);
        $this->assertSame($category, $product['category_id']);
        $entry = DB::table('audit_entries')->sole();
        $this->assertSame('create', $entry->action);
        $this->assertSame($product['id'], $entry->entity_id);
        $this->assertSame(['before' => null, 'after' => $product], json_decode((string) $entry->changes, true));
    }

    public function test_a_failed_create_leaves_neither_a_product_nor_an_audit_entry(): void
    {
        $category = $this->makeCategory();
        $input = ['sku' => 'ABC-1', 'name' => 'W', 'price_cents' => 10, 'category_id' => $category];
        $this->products->create($this->actor, $input);

        $this->assertProblem(409, fn () => $this->products->create($this->actor, [...$input, 'sku' => 'abc-1']));
        $error = $this->assertProblem(422, fn () => $this->products->create($this->actor, [...$input, 'sku' => 'NEW-1', 'category_id' => (string) Str::uuid()]));

        $this->assertSame([['field' => 'category_id', 'code' => 'unknown_reference']], array_map(fn ($e) => ['field' => $e['field'], 'code' => $e['code']], $error->errors));
        $this->assertSame(1, DB::table('products')->count());
        $this->assertSame(1, DB::table('audit_entries')->count());
    }

    public function test_a_unique_violation_that_slips_past_the_check_is_still_409(): void
    {
        // The race of two creates: the check saw no sku, so the unique index decides.
        $category = $this->makeCategory();
        $repository = new class extends ProductRepository
        {
            public function skuTaken(string $sku, ?string $exceptId = null): bool
            {
                return false;
            }
        };
        $service = new ProductService($repository, $this->app->make(AuditService::class));
        $input = ['sku' => 'ABC-1', 'name' => 'W', 'price_cents' => 10, 'category_id' => $category];
        $service->create($this->actor, $input);

        $this->assertProblem(409, fn () => $service->create($this->actor, [...$input, 'sku' => 'ABC-1']));
        $this->assertProblem(409, function () use ($service, $input): void {
            $other = $service->create($this->actor, [...$input, 'sku' => 'OTHER-1']);
            $service->update($this->actor, $other['id'], ['sku' => 'abc-1']);
        });
        $this->assertSame(2, DB::table('products')->count());
        $this->assertSame(2, DB::table('audit_entries')->count());
    }

    public function test_update_records_only_the_changed_fields_and_moves_updated_at(): void
    {
        $category = $this->makeCategory();
        $product = $this->products->create($this->actor, ['sku' => 'ABC-1', 'name' => 'W', 'price_cents' => 10, 'category_id' => $category]);
        DB::table('products')->where('id', $product['id'])->update(['updated_at' => '2020-01-01T00:00:00Z']);

        $updated = $this->products->update($this->actor, $product['id'], ['stock' => 4]);

        $this->assertSame(4, $updated['stock']);
        $this->assertNotSame('2020-01-01T00:00:00Z', $updated['updated_at']);
        $this->assertSame($product['created_at'], $updated['created_at']);
        $entry = DB::table('audit_entries')->where('action', 'update')->sole();
        $changes = json_decode((string) $entry->changes, true);
        $this->assertSame(0, $changes['before']['stock']);
        $this->assertSame(4, $changes['after']['stock']);
        $this->assertArrayNotHasKey('sku', $changes['after']);
    }

    public function test_deleting_a_product_audits_it_and_unknown_ids_are_404(): void
    {
        $category = $this->makeCategory();
        $product = $this->products->create($this->actor, ['sku' => 'ABC-1', 'name' => 'W', 'price_cents' => 10, 'category_id' => $category]);

        $this->products->delete($this->actor, $product['id']);

        $this->assertSame(0, DB::table('products')->count());
        $this->assertSame(['create', 'delete'], DB::table('audit_entries')->orderBy('occurred_at')->pluck('action')->all());
        $this->assertProblem(404, fn () => $this->products->delete($this->actor, $product['id']));
        $this->assertProblem(404, fn () => $this->products->delete($this->actor, 'nope'));
        $this->assertProblem(404, fn () => $this->products->get('nope'));
        $this->assertProblem(404, fn () => $this->products->update($this->actor, (string) Str::uuid(), ['stock' => 1]));
    }

    public function test_a_category_with_a_product_cannot_be_deleted_until_the_product_goes(): void
    {
        $category = $this->makeCategory();
        $product = $this->products->create($this->actor, ['sku' => 'ABC-1', 'name' => 'W', 'price_cents' => 10, 'category_id' => $category]);

        $this->assertProblem(409, fn () => $this->categories->delete($this->actor, $category));
        $this->products->delete($this->actor, $product['id']);
        $this->categories->delete($this->actor, $category);

        $this->assertSame(0, DB::table('categories')->count());
        $this->assertProblem(422, fn () => $this->products->create($this->actor, ['sku' => 'ABC-2', 'name' => 'W', 'price_cents' => 10, 'category_id' => $category]));
    }
}
