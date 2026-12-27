<?php

namespace Tests\Unit\User;

use App\Common\ProblemException;
use App\Features\Auth\AuthService;
use App\Features\User\UserRepository;
use App\Features\User\UserService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Unit\Audit\InMemoryAuditDatabase;

class UserServiceTest extends TestCase
{
    use InMemoryAuditDatabase;

    private UserService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuditDatabase();
        $this->service = $this->app->make(UserService::class);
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

    /** @return list<array<string, mixed>> */
    private function entries(): array
    {
        return array_values(array_map(fn ($row) => (array) $row, DB::table('audit_entries')->orderBy('occurred_at')->get()->all()));
    }

    public function test_an_admin_cannot_demote_deactivate_or_delete_their_own_account(): void
    {
        $me = $this->makeUser('a@example.com', 'secret-password', 'admin');
        $this->makeUser('b@example.com', 'secret-password', 'admin');

        $this->assertProblem(409, fn () => $this->service->update($me, $me, ['role' => 'user']));
        $this->assertProblem(409, fn () => $this->service->update($me, $me, ['active' => false]));
        $this->assertProblem(409, fn () => $this->service->delete($me, $me));

        $this->assertSame('admin', DB::table('users')->where('id', $me)->value('role'));
        $this->assertEquals(1, DB::table('users')->where('id', $me)->value('active'));
        $this->assertSame([], $this->entries());
    }

    public function test_an_admin_can_still_edit_their_own_name_and_keep_their_role(): void
    {
        $me = $this->makeUser('a@example.com', 'secret-password', 'admin');

        $user = $this->service->update($me, $me, ['name' => ' Ada ', 'role' => 'admin', 'active' => true]);

        $this->assertSame('Ada', $user['name']);
    }

    public function test_the_last_active_admin_cannot_be_demoted_deactivated_or_deleted_by_another_admin(): void
    {
        $actor = $this->makeUser('a@example.com', 'secret-password', 'admin', false);
        $last = $this->makeUser('b@example.com', 'secret-password', 'admin');

        $this->assertProblem(409, fn () => $this->service->update($actor, $last, ['role' => 'user']));
        $this->assertProblem(409, fn () => $this->service->update($actor, $last, ['active' => false]));
        $this->assertProblem(409, fn () => $this->service->delete($actor, $last));

        $this->assertSame(1, DB::table('users')->where('role', 'admin')->where('active', true)->count());
        $this->assertSame([], $this->entries());
    }

    public function test_an_admin_can_go_when_another_active_admin_remains(): void
    {
        $actor = $this->makeUser('a@example.com', 'secret-password', 'admin');
        $other = $this->makeUser('b@example.com', 'secret-password', 'admin');
        $third = $this->makeUser('c@example.com', 'secret-password', 'admin');

        $this->assertSame('user', $this->service->update($actor, $other, ['role' => 'user'])['role']);
        $this->service->delete($actor, $third);

        $this->assertNull(DB::table('users')->where('id', $third)->first());
    }

    public function test_an_inactive_or_plain_user_can_be_changed_freely(): void
    {
        $actor = $this->makeUser('a@example.com', 'secret-password', 'admin');
        $off = $this->makeUser('off@example.com', 'secret-password', 'admin', false);
        $plain = $this->makeUser('u@example.com');

        $this->assertSame('user', $this->service->update($actor, $off, ['role' => 'user'])['role']);
        $this->assertFalse($this->service->update($actor, $plain, ['active' => false])['active']);
        $this->service->delete($actor, $plain);
    }

    public function test_the_admin_rows_are_locked_before_the_target_with_for_no_key_update(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.host' => 'unused.invalid',
            'database.connections.pgsql.database' => 'unused',
        ]);
        DB::purge('pgsql');

        // The query is only compiled: the PostgreSQL connection opens lazily and is never used.
        $sql = $this->app->make(UserRepository::class)->lockedAdminsQuery()->toSql();

        $this->assertStringContainsString('for no key update', $sql);
        $this->assertStringContainsString('order by "id"', $sql);
    }

    public function test_a_demotion_reads_the_admins_and_then_the_target_through_the_locking_methods(): void
    {
        $actor = $this->makeUser('a@example.com', 'secret-password', 'admin');
        $other = $this->makeUser('b@example.com', 'secret-password', 'admin');
        $recorder = new class extends UserRepository
        {
            /** @var list<string> */
            public array $calls = [];

            public function lockedAdmins(): array
            {
                $this->calls[] = 'admins';

                return parent::lockedAdmins();
            }

            public function lockedUser(string $id): ?\stdClass
            {
                $this->calls[] = 'user';

                return parent::lockedUser($id);
            }
        };
        $this->app->instance(UserRepository::class, $recorder);

        $this->app->make(UserService::class)->update($actor, $other, ['role' => 'user']);

        $this->assertSame(['admins', 'user'], $recorder->calls);
    }

    public function test_writes_are_audited_without_the_password(): void
    {
        $actor = $this->makeUser('a@example.com', 'secret-password', 'admin');

        $created = $this->service->create($actor, ['email' => 'New@Example.com', 'name' => ' New ', 'password' => 'a-long-password', 'role' => 'user']);
        $this->travel(5)->seconds();
        $this->service->update($actor, $created['id'], ['name' => 'Renamed', 'password' => 'another-long-password']);
        $this->service->delete($actor, $created['id']);
        $this->travelBack();

        $entries = $this->entries();
        $this->assertSame(['create', 'update', 'delete'], array_column($entries, 'action'));
        $this->assertSame([$actor, $actor, $actor], array_column($entries, 'actor_id'));
        $this->assertSame(['user', 'user', 'user'], array_column($entries, 'entity_type'));
        $this->assertSame([$created['id'], $created['id'], $created['id']], array_column($entries, 'entity_id'));
        $this->assertSame('new@example.com', json_decode($entries[0]['changes'], true)['after']['email']);
        $update = json_decode($entries[1]['changes'], true);
        $this->assertSame('New', $update['before']['name']);
        $this->assertSame('Renamed', $update['after']['name']);
        $this->assertSame(['name', 'updated_at'], array_keys($update['after']));
        $this->assertNull(json_decode($entries[2]['changes'], true)['after']);
        foreach ($entries as $entry) {
            $this->assertStringNotContainsStringIgnoringCase('password', $entry['changes']);
            $this->assertStringNotContainsString('argon', $entry['changes']);
        }
    }

    public function test_a_rejected_write_leaves_neither_a_change_nor_an_entry(): void
    {
        $actor = $this->makeUser('a@example.com', 'secret-password', 'admin');
        $taken = $this->makeUser('t@example.com');

        $this->assertProblem(409, fn () => $this->service->create($actor, ['email' => 'T@EXAMPLE.com', 'name' => 'X', 'password' => 'a-long-password']));
        $this->assertProblem(409, fn () => $this->service->update($actor, $taken, ['email' => 'A@example.com']));
        $this->assertProblem(404, fn () => $this->service->update($actor, (string) Str::uuid(), ['name' => 'X']));
        $this->assertProblem(404, fn () => $this->service->update($actor, 'not-a-uuid', ['name' => 'X']));
        $this->assertProblem(404, fn () => $this->service->delete($actor, (string) Str::uuid()));

        $this->assertSame(2, DB::table('users')->count());
        $this->assertSame([], $this->entries());
    }

    public function test_deactivating_or_changing_the_password_revokes_the_refresh_tokens_and_deleting_removes_them(): void
    {
        $actor = $this->makeUser('a@example.com', 'secret-password', 'admin');
        $one = $this->makeUser('1@example.com');
        $two = $this->makeUser('2@example.com');
        $auth = $this->app->make(AuthService::class);
        foreach (['1@example.com', '2@example.com'] as $email) {
            $auth->login($email, 'secret-password');
        }

        $this->service->update($actor, $one, ['name' => 'Same']);
        $this->assertSame(2, DB::table('refresh_tokens')->whereNull('revoked_at')->count());
        $this->service->update($actor, $one, ['active' => false]);
        $this->assertSame(0, DB::table('refresh_tokens')->where('user_id', $one)->whereNull('revoked_at')->count());
        $this->service->update($actor, $two, ['password' => 'another-long-password']);
        $this->assertSame(0, DB::table('refresh_tokens')->where('user_id', $two)->whereNull('revoked_at')->count());
        $this->assertTrue(password_verify('another-long-password', (string) DB::table('users')->where('id', $two)->value('password_hash')));
    }

    public function test_the_own_profile_changes_the_name_and_the_password(): void
    {
        $me = $this->makeUser('a@example.com', 'secret-password');
        $this->app->make(AuthService::class)->login('a@example.com', 'secret-password');

        $this->assertSame('Bea', $this->service->updateMe($me, ['name' => 'Bea'])['name']);
        $this->assertSame(1, DB::table('refresh_tokens')->whereNull('revoked_at')->count());
        $this->service->updateMe($me, ['current_password' => 'secret-password', 'new_password' => 'a-brand-new-password']);

        $this->assertTrue(password_verify('a-brand-new-password', (string) DB::table('users')->where('id', $me)->value('password_hash')));
        $this->assertSame(0, DB::table('refresh_tokens')->whereNull('revoked_at')->count());
        $this->assertCount(2, $this->entries());
        $this->assertSame([$me, $me], array_column($this->entries(), 'actor_id'));
    }

    public function test_a_wrong_current_password_or_a_lone_password_is_422(): void
    {
        $me = $this->makeUser('a@example.com', 'secret-password');

        $wrong = $this->assertProblem(422, fn () => $this->service->updateMe($me, ['current_password' => 'nope', 'new_password' => 'a-brand-new-password']));
        $this->assertSame('current_password', $wrong->errors[0]['field']);
        $this->assertSame('invalid_value', $wrong->errors[0]['code']);
        $lone = $this->assertProblem(422, fn () => $this->service->updateMe($me, ['new_password' => 'a-brand-new-password']));
        $this->assertSame(['current_password', 'required'], [$lone->errors[0]['field'], $lone->errors[0]['code']]);
        $lone = $this->assertProblem(422, fn () => $this->service->updateMe($me, ['current_password' => 'secret-password']));
        $this->assertSame(['new_password', 'required'], [$lone->errors[0]['field'], $lone->errors[0]['code']]);

        $this->assertTrue(password_verify('secret-password', (string) DB::table('users')->where('id', $me)->value('password_hash')));
        $this->assertSame([], $this->entries());
    }
}
