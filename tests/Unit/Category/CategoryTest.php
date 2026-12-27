<?php

namespace Tests\Unit\Category;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Unit\Product\InMemoryCatalogDatabase;

class CategoryTest extends TestCase
{
    use InMemoryCatalogDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCatalogDatabase();
    }

    public function test_every_route_needs_a_token_and_any_role_may_use_it(): void
    {
        $id = (string) Str::uuid();
        foreach ([['get', '/categories'], ['post', '/categories'], ['get', "/categories/{$id}"], ['patch', "/categories/{$id}"], ['delete', "/categories/{$id}"]] as [$verb, $path]) {
            $this->json(strtoupper($verb), '/api/v1'.$path, ['name' => 'x'])->assertStatus(401);
        }
        [, $user] = $this->signIn('user');
        $this->postJson('/api/v1/categories', ['name' => 'Toys'], $user)->assertStatus(201);
    }

    public function test_create_read_update_and_delete_a_category_with_audit(): void
    {
        [$actor, $headers] = $this->signIn('user');

        $created = $this->postJson('/api/v1/categories', ['name' => '  Toys ', 'description' => 'Play'], $headers);
        $created->assertStatus(201)->assertJsonPath('name', 'Toys')->assertJsonPath('description', 'Play');
        $id = $created->json('id');
        $this->assertSame("/api/v1/categories/{$id}", $created->headers->get('Location'));
        $keys = array_keys($created->json());
        sort($keys);
        $this->assertSame(['created_at', 'description', 'id', 'name', 'updated_at'], $keys);

        $this->postJson('/api/v1/categories', ['name' => 'Nodesc'], $headers)->assertStatus(201)->assertJsonPath('description', null);
        $this->getJson("/api/v1/categories/{$id}", $headers)->assertOk()->assertJsonPath('name', 'Toys');
        $this->getJson('/api/v1/categories/not-a-uuid', $headers)->assertStatus(404);
        $this->getJson('/api/v1/categories/'.Str::uuid(), $headers)->assertStatus(404);

        $this->patchJson("/api/v1/categories/{$id}", ['description' => null], $headers)->assertOk()->assertJsonPath('description', null)->assertJsonPath('name', 'Toys');
        $this->patchJson("/api/v1/categories/{$id}", ['name' => 'Games'], $headers)->assertOk()->assertJsonPath('name', 'Games');
        $this->patchJson('/api/v1/categories/'.Str::uuid(), ['name' => 'X'], $headers)->assertStatus(404);

        $this->deleteJson("/api/v1/categories/{$id}", [], $headers)->assertNoContent();
        $this->getJson("/api/v1/categories/{$id}", $headers)->assertStatus(404);
        $this->deleteJson("/api/v1/categories/{$id}", [], $headers)->assertStatus(404);

        $entries = DB::table('audit_entries')->where('entity_id', $id)->orderBy('occurred_at')->get();
        $this->assertSame(['create', 'update', 'update', 'delete'], $entries->pluck('action')->all());
        $this->assertSame([$actor], $entries->pluck('actor_id')->unique()->values()->all());
        $this->assertSame('category', $entries[0]->entity_type);
    }

    public function test_a_duplicate_name_is_409_ignoring_case_on_create_and_update(): void
    {
        [, $headers] = $this->signIn();
        $this->postJson('/api/v1/categories', ['name' => 'Toys'], $headers)->assertStatus(201);
        $other = $this->postJson('/api/v1/categories', ['name' => 'Games'], $headers)->json('id');

        $this->postJson('/api/v1/categories', ['name' => 'TOYS'], $headers)->assertStatus(409);
        $this->patchJson("/api/v1/categories/{$other}", ['name' => 'toys'], $headers)->assertStatus(409);
        $this->patchJson("/api/v1/categories/{$other}", ['name' => 'GAMES'], $headers)->assertOk();
        $this->assertSame(2, DB::table('categories')->count());
        // Two creates and one update are audited; the two conflicts left nothing behind.
        $this->assertSame(3, DB::table('audit_entries')->where('entity_type', 'category')->count());
    }

    public function test_deleting_a_category_with_products_is_409_and_leaves_no_audit_entry(): void
    {
        [, $headers] = $this->signIn();
        $id = $this->makeCategory('Books');
        $product = (string) Str::uuid();
        DB::table('products')->insert(['id' => $product, 'sku' => 'ABC-1', 'name' => 'P', 'price_cents' => 1, 'category_id' => $id, 'stock' => 0, 'active' => 1, 'created_at' => '2026-12-26T00:00:00Z', 'updated_at' => '2026-12-26T00:00:00Z']);

        $this->deleteJson("/api/v1/categories/{$id}", [], $headers)->assertStatus(409)->assertJsonPath('type', 'urn:api-reference:problem:conflict');
        $this->assertSame(0, DB::table('audit_entries')->count());
        DB::table('products')->where('id', $product)->delete();
        $this->deleteJson("/api/v1/categories/{$id}", [], $headers)->assertNoContent();
    }

    public function test_names_are_trimmed_before_validation_and_storage(): void
    {
        [, $headers] = $this->signIn();
        $padded = '  '.str_repeat('a', 80).'  ';

        $id = $this->postJson('/api/v1/categories', ['name' => $padded], $headers)->assertStatus(201)->assertJsonPath('name', str_repeat('a', 80))->json('id');
        $this->postJson('/api/v1/categories', ['name' => " \t "], $headers)->assertStatus(422);
        $this->postJson('/api/v1/categories', ['name' => '  '.str_repeat('A', 80)], $headers)->assertStatus(409);
        $other = $this->postJson('/api/v1/categories', ['name' => 'Games'], $headers)->json('id');
        $this->patchJson("/api/v1/categories/{$other}", ['name' => $padded], $headers)->assertStatus(409);
        $this->patchJson("/api/v1/categories/{$other}", ['name' => '   '], $headers)->assertStatus(422);
        $this->patchJson("/api/v1/categories/{$id}", ['name' => '  Toys  '], $headers)->assertOk()->assertJsonPath('name', 'Toys');
    }

    public function test_the_body_is_validated_strictly(): void
    {
        [, $headers] = $this->signIn();
        $id = $this->postJson('/api/v1/categories', ['name' => 'Toys'], $headers)->json('id');

        $this->call('POST', '/api/v1/categories', [], [], [], ['HTTP_AUTHORIZATION' => $headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(422)->assertJsonPath('errors.0.code', 'required');
        $this->postJson('/api/v1/categories', ['name' => '   '], $headers)->assertStatus(422);
        $this->postJson('/api/v1/categories', ['name' => str_repeat('a', 81)], $headers)->assertStatus(422)->assertJsonPath('errors.0.code', 'too_long');
        $this->postJson('/api/v1/categories', ['name' => 'A', 'description' => str_repeat('a', 501)], $headers)->assertStatus(422)->assertJsonPath('errors.0.field', 'description');
        $this->postJson('/api/v1/categories', ['name' => 'A', 'id' => 'x'], $headers)->assertStatus(422)->assertJsonPath('errors.0.code', 'unknown_field');
        $this->postJson('/api/v1/categories', ['name' => 5], $headers)->assertStatus(422);
        $this->call('PATCH', "/api/v1/categories/{$id}", [], [], [], ['HTTP_AUTHORIZATION' => $headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(422)->assertJsonPath('errors.0.field', 'body');
        $this->call('POST', '/api/v1/categories', [], [], [], ['HTTP_AUTHORIZATION' => $headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{bad')->assertStatus(400);
        $this->assertSame(1, DB::table('categories')->count());
    }

    public function test_the_list_filters_sorts_and_paginates(): void
    {
        [, $headers] = $this->signIn();
        foreach ([['Zeta', 'last one'], ['Alpha', null], ['Beta', 'Contains ALPHA text']] as [$name, $description]) {
            $this->postJson('/api/v1/categories', ['name' => $name, 'description' => $description], $headers)->assertStatus(201);
        }

        $names = fn (string $query): array => array_column($this->getJson('/api/v1/categories'.$query, $headers)->assertOk()->json('data'), 'name');
        $this->assertSame(['Alpha', 'Beta', 'Zeta'], $names(''));
        $this->assertSame(['Zeta', 'Beta', 'Alpha'], $names('?sort=-name'));
        $this->assertSame(['Alpha', 'Beta'], $names('?q=alpha'));
        $this->assertSame([], $names('?q=%25'));
        $this->assertSame(['Beta'], $names('?per_page=1&page=2'));
        $this->getJson('/api/v1/categories?per_page=1', $headers)->assertJsonPath('meta.total', 3)->assertJsonPath('meta.total_pages', 3);
        $this->getJson('/api/v1/categories?sort=description', $headers)->assertStatus(422)->assertJsonPath('errors.0.field', 'sort');
    }
}
