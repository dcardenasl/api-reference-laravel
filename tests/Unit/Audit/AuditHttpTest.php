<?php

namespace Tests\Unit\Audit;

use App\Features\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditHttpTest extends TestCase
{
    use InMemoryAuditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuditDatabase();
    }

    /** @return array<string, string> */
    private function as(string $role): array
    {
        $this->makeUser("{$role}@example.com", 'secret-password', $role);
        $token = $this->postJson('/api/v1/auth/login', ['email' => "{$role}@example.com", 'password' => 'secret-password'])->json('access_token');

        return ['Authorization' => 'Bearer '.$token];
    }

    private function entry(string $id, string $at, string $action = 'create', string $type = 'product', ?string $entity = null, ?string $actor = null): void
    {
        DB::table('audit_entries')->insert([
            'id' => $id, 'occurred_at' => $at, 'actor_id' => $actor, 'action' => $action, 'entity_type' => $type,
            'entity_id' => $entity ?? (string) Str::uuid(), 'changes' => '{"before":null,"after":{"sku":"A"}}',
        ]);
    }

    public function test_only_two_read_routes_exist(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'audit-entries'));

        $this->assertSame(['GET|HEAD api/v1/audit-entries', 'GET|HEAD api/v1/audit-entries/{id}'], $routes->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri())->sort()->values()->all());
        $headers = $this->as('admin');
        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            $this->{$verb.'Json'}('/api/v1/audit-entries', [], $headers)->assertStatus(405);
            $this->{$verb.'Json'}('/api/v1/audit-entries/'.Str::uuid(), [], $headers)->assertStatus(405);
        }
    }

    public function test_it_needs_a_token_and_the_admin_role(): void
    {
        $this->getJson('/api/v1/audit-entries')->assertStatus(401);
        $this->getJson('/api/v1/audit-entries/'.Str::uuid())->assertStatus(401);
        $user = $this->as('user');
        $this->getJson('/api/v1/audit-entries', $user)->assertStatus(403);
        $this->getJson('/api/v1/audit-entries/'.Str::uuid(), $user)->assertStatus(403);
        $this->getJson('/api/v1/audit-entries?per_page=0', $user)->assertStatus(403);
    }

    public function test_the_list_pages_sorts_and_links(): void
    {
        $ids = [];
        foreach (['2026-12-21T10:00:00.000000Z', '2026-12-21T11:00:00.000000Z', '2026-12-21T12:00:00.000000Z'] as $at) {
            $this->entry($ids[] = (string) Str::uuid(), $at);
        }
        $admin = $this->as('admin');

        $default = $this->getJson('/api/v1/audit-entries?per_page=2', $admin)->assertOk();
        $this->assertSame([$ids[2], $ids[1]], array_column($default->json('data'), 'id'));
        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 3, 'total_pages' => 2], $default->json('meta'));
        $this->assertSame('/api/v1/audit-entries?page=2&per_page=2', $default->json('links.next'));
        $this->assertNull($default->json('links.prev'));
        $this->assertSame('2026-12-21T12:00:00.000000Z', $default->json('data.0.occurred_at'));

        $asc = $this->getJson('/api/v1/audit-entries?sort=occurred_at&page=2&per_page=2', $admin)->assertOk();
        $this->assertSame([$ids[2]], array_column($asc->json('data'), 'id'));
        $this->assertStringContainsString('sort=occurred_at', $asc->json('links.prev'));
    }

    public function test_the_entry_has_the_documented_shape(): void
    {
        $id = (string) Str::uuid();
        $actor = (string) Str::uuid();
        $entity = (string) Str::uuid();
        $this->entry($id, '2026-12-21T15:04:05.000000Z', 'update', 'user', $entity, $actor);
        DB::table('audit_entries')->where('id', $id)->update(['changes' => '{"before":{"name":"A"},"after":{"name":"B"}}']);

        $this->getJson("/api/v1/audit-entries/{$id}", $this->as('admin'))->assertOk()->assertExactJson([
            'id' => $id, 'occurred_at' => '2026-12-21T15:04:05.000000Z', 'actor_id' => $actor, 'action' => 'update',
            'entity_type' => 'user', 'entity_id' => $entity, 'changes' => ['before' => ['name' => 'A'], 'after' => ['name' => 'B']],
        ]);
    }

    public function test_an_empty_change_set_stays_an_object(): void
    {
        $id = (string) Str::uuid();
        $this->entry($id, '2026-12-21T15:04:05.000000Z');
        DB::table('audit_entries')->where('id', $id)->update(['changes' => '{"before":{},"after":{}}']);

        $response = $this->getJson("/api/v1/audit-entries/{$id}", $this->as('admin'))->assertOk();
        $this->assertStringContainsString('"changes":{"before":{},"after":{}}', (string) $response->getContent());
    }

    public function test_get_of_an_unknown_or_malformed_id_is_404(): void
    {
        $admin = $this->as('admin');

        $this->getJson('/api/v1/audit-entries/'.Str::uuid(), $admin)->assertStatus(404);
        $this->getJson('/api/v1/audit-entries/not-a-uuid', $admin)->assertStatus(404);
    }

    public function test_filters_narrow_the_list(): void
    {
        $actor = (string) Str::uuid();
        $entity = (string) Str::uuid();
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        $c = (string) Str::uuid();
        $this->entry($a, '2026-12-21T10:00:00.000000Z', 'create', 'product', $entity, $actor);
        $this->entry($b, '2026-12-21T11:00:00.000000Z', 'delete', 'category');
        $this->entry($c, '2026-12-21T12:00:00.000000Z', 'update', 'user');
        $admin = $this->as('admin');
        $ids = fn (string $query) => array_column($this->getJson("/api/v1/audit-entries?{$query}&sort=occurred_at", $admin)->assertOk()->json('data'), 'id');

        $this->assertSame([$b], $ids('entity_type=category'));
        $this->assertSame([$a], $ids('entity_id='.$entity));
        $this->assertSame([$a], $ids('actor_id='.$actor));
        $this->assertSame([$c], $ids('action=update'));
        $this->assertSame([$b, $c], $ids('from=2026-12-21T11:00:00Z'));
        $this->assertSame([$a, $b], $ids('to=2026-12-21T11:00:00Z'));
        $this->assertSame([$b], $ids('from=2026-12-21T13:00:00%2B02:00&to=2026-12-21T09:00:00-02:00'));
        $this->assertSame([], $ids('entity_type=user&action=create'));
    }

    public function test_occurred_at_keeps_its_microseconds_so_from_and_to_can_select_an_entry(): void
    {
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        $c = (string) Str::uuid();
        $this->entry($a, '2026-12-21T10:00:00.123456Z');
        $this->entry($b, '2026-12-21T10:00:00.123457Z');
        $this->entry($c, '2026-12-21T10:00:00.123458Z');
        $admin = $this->as('admin');

        $list = $this->getJson('/api/v1/audit-entries?sort=occurred_at', $admin)->assertOk()->json('data');
        $this->assertSame('2026-12-21T10:00:00.123457Z', $list[1]['occurred_at']);

        $at = $list[1]['occurred_at'];
        $found = $this->getJson('/api/v1/audit-entries?sort=occurred_at&from='.$at.'&to='.$at, $admin)->assertOk()->json('data');
        $this->assertSame([$b], array_column($found, 'id'));
        $this->assertSame($at, $found[0]['occurred_at']);
    }

    public function test_invalid_parameters_are_422_with_field_and_code(): void
    {
        $admin = $this->as('admin');
        $cases = [
            'entity_type=order' => ['entity_type', 'invalid_value'],
            'action=read' => ['action', 'invalid_value'],
            'entity_id=nope' => ['entity_id', 'invalid_format'],
            'actor_id=nope' => ['actor_id', 'invalid_format'],
            'from=yesterday' => ['from', 'invalid_format'],
            'to=2026-02-30T00:00:00Z' => ['to', 'invalid_format'],
            'from=2026-12-21' => ['from', 'invalid_format'],
            'sort=action' => ['sort', 'invalid_value'],
            'per_page=101' => ['per_page', 'out_of_range'],
            'page=x' => ['page', 'invalid_format'],
        ];

        foreach ($cases as $query => [$field, $code]) {
            $errors = $this->getJson("/api/v1/audit-entries?{$query}", $admin)->assertStatus(422)->json('errors');
            $this->assertContains(['field' => $field, 'code' => $code], array_map(fn ($e) => ['field' => $e['field'], 'code' => $e['code']], $errors), $query);
        }
    }

    public function test_the_service_entries_are_readable_through_the_api(): void
    {
        $entity = (string) Str::uuid();
        DB::transaction(fn () => $this->app->make(AuditService::class)->recordCreate(null, 'category', $entity, ['name' => 'Books']));

        $data = $this->getJson('/api/v1/audit-entries?entity_id='.$entity, $this->as('admin'))->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame(['before' => null, 'after' => ['name' => 'Books']], $data[0]['changes']);
        $this->assertNull($data[0]['actor_id']);
    }
}
