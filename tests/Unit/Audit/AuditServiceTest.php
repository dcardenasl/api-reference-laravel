<?php

namespace Tests\Unit\Audit;

use App\Features\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class AuditServiceTest extends TestCase
{
    use InMemoryAuditDatabase;

    private AuditService $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuditDatabase();
        $this->audit = $this->app->make(AuditService::class);
    }

    /** @return array<string, mixed> */
    private function lastEntry(): array
    {
        $row = DB::table('audit_entries')->orderByDesc('occurred_at')->first();
        $this->assertNotNull($row);

        return (array) $row;
    }

    public function test_create_records_the_actor_and_the_new_fields(): void
    {
        $actor = (string) Str::uuid();
        $entity = (string) Str::uuid();

        DB::transaction(fn () => $this->audit->recordCreate($actor, 'product', $entity, ['sku' => 'A-1', 'price_cents' => 100]));

        $entry = $this->lastEntry();
        $this->assertSame($actor, $entry['actor_id']);
        $this->assertSame('create', $entry['action']);
        $this->assertSame('product', $entry['entity_type']);
        $this->assertSame($entity, $entry['entity_id']);
        $this->assertSame(['before' => null, 'after' => ['sku' => 'A-1', 'price_cents' => 100]], json_decode($entry['changes'], true));
    }

    public function test_update_keeps_only_the_changed_fields_with_the_same_keys(): void
    {
        DB::transaction(fn () => $this->audit->recordUpdate(null, 'product', (string) Str::uuid(), ['name' => 'Old', 'price_cents' => 100, 'stock' => 3], ['name' => 'Old', 'price_cents' => 90, 'stock' => 3]));

        $entry = $this->lastEntry();
        $this->assertNull($entry['actor_id']);
        $this->assertSame('update', $entry['action']);
        $this->assertSame(['before' => ['price_cents' => 100], 'after' => ['price_cents' => 90]], json_decode($entry['changes'], true));
    }

    public function test_update_records_a_field_removed_or_added(): void
    {
        DB::transaction(fn () => $this->audit->recordUpdate(null, 'product', (string) Str::uuid(), ['name' => 'Same', 'note' => 'gone'], ['name' => 'Same', 'tag' => 'new']));

        $this->assertSame(['before' => ['note' => 'gone', 'tag' => null], 'after' => ['note' => null, 'tag' => 'new']], json_decode($this->lastEntry()['changes'], true));
    }

    public function test_delete_records_the_removed_fields(): void
    {
        DB::transaction(fn () => $this->audit->recordDelete((string) Str::uuid(), 'category', (string) Str::uuid(), ['name' => 'Books']));

        $entry = $this->lastEntry();
        $this->assertSame('delete', $entry['action']);
        $this->assertSame(['before' => ['name' => 'Books'], 'after' => null], json_decode($entry['changes'], true));
    }

    public function test_a_password_never_reaches_the_log(): void
    {
        $id = (string) Str::uuid();
        DB::transaction(function () use ($id): void {
            $this->audit->recordCreate(null, 'user', $id, ['email' => 'a@example.com', 'password' => 'secret-one', 'password_hash' => '$argon2id$x']);
            $this->audit->recordUpdate(null, 'user', $id, ['password_hash' => 'old', 'name' => 'A'], ['password_hash' => 'new', 'current_password' => 'secret-two', 'name' => 'B']);
            $this->audit->recordDelete(null, 'user', $id, ['email' => 'a@example.com', 'password_hash' => 'new']);
        });

        $all = DB::table('audit_entries')->pluck('changes')->implode(' ');
        $this->assertStringNotContainsString('password', $all);
        $this->assertStringNotContainsString('secret', $all);
        $this->assertStringNotContainsString('argon2id', $all);
        $this->assertSame(3, DB::table('audit_entries')->count());
    }

    public function test_the_entry_belongs_to_the_callers_transaction(): void
    {
        try {
            DB::transaction(function (): void {
                $this->audit->recordCreate(null, 'user', (string) Str::uuid(), ['name' => 'A']);
                throw new LogicException('the write failed');
            });
        } catch (LogicException) {
        }

        $this->assertSame(0, DB::table('audit_entries')->count());
    }

    public function test_it_refuses_to_write_outside_a_transaction(): void
    {
        $this->expectException(LogicException::class);

        $this->audit->recordCreate(null, 'user', (string) Str::uuid(), ['name' => 'A']);
    }

    public function test_it_refuses_an_unknown_entity_type(): void
    {
        $this->expectException(LogicException::class);

        DB::transaction(fn () => $this->audit->recordCreate(null, 'order', (string) Str::uuid(), ['name' => 'A']));
    }
}
