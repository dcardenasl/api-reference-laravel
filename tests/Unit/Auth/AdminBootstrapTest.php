<?php

namespace Tests\Unit\Auth;

use App\Features\Auth\AdminBootstrapService;
use App\Features\Auth\AuthRepository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminBootstrapTest extends TestCase
{
    use InMemoryAuthDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
    }

    public function test_with_no_users_the_admin_is_created_from_the_environment(): void
    {
        $this->assertSame(0, Artisan::call('auth:bootstrap-admin'));
        $this->assertStringContainsString('Initial admin created.', Artisan::output());

        $admin = DB::table('users')->sole();
        $this->assertSame('admin@example.com', $admin->email);
        $this->assertSame('admin', $admin->role);
        $this->assertTrue((bool) $admin->active);
        $this->assertTrue(password_verify('admin-password-123', $admin->password_hash));
        $this->assertStringStartsWith('$argon2id$', $admin->password_hash);
    }

    public function test_the_admin_can_sign_in(): void
    {
        $this->assertSame(0, Artisan::call('auth:bootstrap-admin'));

        $this->postJson('/api/v1/auth/login', ['email' => 'admin@example.com', 'password' => 'admin-password-123'])->assertOk();
    }

    public function test_it_is_idempotent_and_never_overwrites(): void
    {
        $this->assertSame(0, Artisan::call('auth:bootstrap-admin'));
        DB::table('users')->update(['name' => 'Renamed']);
        config(['reference.admin_password' => 'another-password-456']);

        Artisan::call('auth:bootstrap-admin');
        $this->assertStringContainsString('Users already exist; nothing to do.', Artisan::output());

        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame('Renamed', DB::table('users')->value('name'));
        $this->assertTrue(password_verify('admin-password-123', (string) DB::table('users')->value('password_hash')));
    }

    public function test_it_does_nothing_when_another_user_exists(): void
    {
        $this->makeUser('ana@example.com');

        $this->assertFalse($this->app->make(AdminBootstrapService::class)->ensureAdmin());
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_a_concurrent_bootstrap_that_hits_the_unique_violation_reports_existing_users_and_exits_0(): void
    {
        // The count was 0 when this process looked, but the other bootstrap inserted the admin before this insert.
        $this->makeUser('admin@example.com');
        $this->app->bind(AuthRepository::class, fn () => new class extends AuthRepository
        {
            public function userCount(): int
            {
                return 0;
            }
        });

        $this->assertSame(0, Artisan::call('auth:bootstrap-admin'));
        $this->assertStringContainsString('Users already exist; nothing to do.', Artisan::output());
        $this->assertSame(1, DB::table('users')->count());
    }
}
