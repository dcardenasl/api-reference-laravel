<?php

namespace Tests\Unit\User;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Unit\Audit\InMemoryAuditDatabase;

class UserHttpTest extends TestCase
{
    use InMemoryAuditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuditDatabase();
    }

    /** @return array{0: string, 1: array<string, string>} the id and the headers of a signed in user */
    private function signIn(string $role, ?string $email = null): array
    {
        $email ??= "{$role}@example.com";
        $id = $this->makeUser($email, 'secret-password', $role);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'secret-password'])->json('access_token');

        return [$id, ['Authorization' => 'Bearer '.$token]];
    }

    public function test_users_get_403_on_every_admin_route_and_without_a_token_401(): void
    {
        [, $user] = $this->signIn('user');
        $id = (string) Str::uuid();

        foreach ([['get', '/users'], ['post', '/users'], ['get', "/users/{$id}"], ['patch', "/users/{$id}"], ['delete', "/users/{$id}"], ['get', '/users/not-a-uuid']] as [$verb, $path]) {
            $this->json(strtoupper($verb), '/api/v1'.$path, ['x' => 1], $user)->assertStatus(403);
            $this->json(strtoupper($verb), '/api/v1'.$path, ['x' => 1])->assertStatus(401);
        }
        $this->getJson('/api/v1/users/me')->assertStatus(401);
        $this->patchJson('/api/v1/users/me', ['name' => 'X'])->assertStatus(401);
    }

    public function test_an_admin_creates_reads_updates_lists_and_deletes_users(): void
    {
        [, $admin] = $this->signIn('admin');

        $created = $this->postJson('/api/v1/users', ['email' => 'Ana@Example.com', 'name' => 'Ana', 'password' => 'a-long-password'], $admin);
        $created->assertStatus(201)->assertJsonPath('email', 'ana@example.com')->assertJsonPath('role', 'user')->assertJsonPath('active', true);
        $id = $created->json('id');
        $this->assertSame("/api/v1/users/{$id}", $created->headers->get('Location'));
        $this->assertSame(['active', 'created_at', 'email', 'id', 'name', 'role', 'updated_at'], $this->sortedKeys($created->json()));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $created->json('created_at'));

        $this->getJson("/api/v1/users/{$id}", $admin)->assertOk()->assertJsonPath('name', 'Ana');
        $this->getJson('/api/v1/users/not-a-uuid', $admin)->assertStatus(404);
        $this->getJson('/api/v1/users/'.Str::uuid(), $admin)->assertStatus(404);
        $this->patchJson("/api/v1/users/{$id}", ['name' => 'Ana Pérez', 'active' => false], $admin)->assertOk()->assertJsonPath('active', false);
        $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'a-long-password'])->assertStatus(401);

        $this->getJson('/api/v1/users?role=user', $admin)->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/users?active=true', $admin)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.email', 'admin@example.com');
        $this->getJson('/api/v1/users?q=P%C3%A9rez&sort=-email', $admin)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/users?q=ANA@', $admin)->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/users?q=%25', $admin)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/users?sort=-name', $admin)->assertOk()->assertJsonPath('data.0.name', 'Ana Pérez');
        $this->getJson('/api/v1/users?role=root&active=maybe&sort=bad', $admin)->assertStatus(422)->assertJsonCount(3, 'errors');

        $this->deleteJson("/api/v1/users/{$id}", [], $admin)->assertNoContent();
        $this->getJson("/api/v1/users/{$id}", $admin)->assertStatus(404);
        $this->assertSame(['create', 'update', 'delete'], DB::table('audit_entries')->orderBy('occurred_at')->pluck('action')->all());
    }

    public function test_the_name_length_is_checked_after_trimming(): void
    {
        [$me, $admin] = $this->signIn('admin');
        $base = ['email' => 'long@example.com', 'name' => 'X', 'password' => 'a-long-password'];
        $padded = '  '.str_repeat('a', 99).'  ';

        $created = $this->postJson('/api/v1/users', [...$base, 'name' => $padded], $admin)->assertCreated()->assertJsonPath('name', str_repeat('a', 99));
        $this->postJson('/api/v1/users', [...$base, 'email' => 'too@example.com', 'name' => str_repeat('a', 101)], $admin)
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'name')->assertJsonPath('errors.0.code', 'too_long');

        $this->patchJson('/api/v1/users/'.$created->json('id'), ['name' => $padded], $admin)->assertOk();
        $this->patchJson("/api/v1/users/{$me}", ['name' => str_repeat('a', 101)], $admin)->assertStatus(422)->assertJsonPath('errors.0.code', 'too_long');

        $this->patchJson('/api/v1/users/me', ['name' => $padded], $admin)->assertOk()->assertJsonPath('name', str_repeat('a', 99));
        $this->patchJson('/api/v1/users/me', ['name' => str_repeat('a', 101)], $admin)->assertStatus(422)->assertJsonPath('errors.0.code', 'too_long');
    }

    public function test_create_and_update_validate_their_body(): void
    {
        [$me, $admin] = $this->signIn('admin');
        $base = ['email' => 'x@example.com', 'name' => 'X', 'password' => 'a-long-password'];

        $this->postJson('/api/v1/users', ['email' => 'x@example.com'], $admin)->assertStatus(422);
        $this->postJson('/api/v1/users', [...$base, 'password' => 'short'], $admin)->assertStatus(422)->assertJsonPath('errors.0.code', 'too_short');
        $this->postJson('/api/v1/users', [...$base, 'name' => '   '], $admin)->assertStatus(422);
        $this->postJson('/api/v1/users', [...$base, 'role' => 'root'], $admin)->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_value');
        $this->postJson('/api/v1/users', [...$base, 'active' => true], $admin)->assertStatus(422)->assertJsonPath('errors.0.code', 'unknown_field');
        $this->postJson('/api/v1/users', [...$base, 'email' => 'ADMIN@example.com'], $admin)->assertStatus(409);
        $this->call('PATCH', "/api/v1/users/{$me}", [], [], [], ['HTTP_AUTHORIZATION' => $admin['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(422)->assertJsonPath('errors.0.field', 'body');
        $this->patchJson("/api/v1/users/{$me}", ['active' => 'yes'], $admin)->assertStatus(422);
        $this->patchJson("/api/v1/users/{$me}", ['id' => 'x'], $admin)->assertStatus(422)->assertJsonPath('errors.0.code', 'unknown_field');
        $this->call('PATCH', "/api/v1/users/{$me}", [], [], [], ['HTTP_AUTHORIZATION' => $admin['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{bad')->assertStatus(400);
    }

    public function test_the_rules_about_the_own_account_and_the_last_admin_answer_409(): void
    {
        [$me, $admin] = $this->signIn('admin');

        $this->patchJson("/api/v1/users/{$me}", ['role' => 'user'], $admin)->assertStatus(409);
        $this->patchJson("/api/v1/users/{$me}", ['active' => false], $admin)->assertStatus(409);
        $this->deleteJson("/api/v1/users/{$me}", [], $admin)->assertStatus(409);
        $this->assertSame('urn:api-reference:problem:conflict', $this->deleteJson("/api/v1/users/{$me}", [], $admin)->json('type'));
    }

    public function test_me_reads_and_updates_the_profile(): void
    {
        [$id, $headers] = $this->signIn('user');

        $this->getJson('/api/v1/users/me', $headers)->assertOk()->assertJsonPath('id', $id)->assertJsonPath('role', 'user')->assertJsonMissingPath('password_hash');
        $this->patchJson('/api/v1/users/me', ['name' => 'Nueva'], $headers)->assertOk()->assertJsonPath('name', 'Nueva');
        $this->patchJson('/api/v1/users/me', ['current_password' => 'secret-password', 'new_password' => 'a-brand-new-password'], $headers)->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'user@example.com', 'password' => 'a-brand-new-password'])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'user@example.com', 'password' => 'secret-password'])->assertStatus(401);
    }

    public function test_me_rejects_role_email_and_active_as_unknown_fields(): void
    {
        [$id, $headers] = $this->signIn('user');

        foreach (['role' => 'admin', 'email' => 'new@example.com', 'active' => false] as $field => $value) {
            $response = $this->patchJson('/api/v1/users/me', [$field => $value], $headers)->assertStatus(422);
            $this->assertSame($field, $response->json('errors.0.field'));
            $this->assertSame('unknown_field', $response->json('errors.0.code'));
        }
        $this->call('PATCH', '/api/v1/users/me', [], [], [], ['HTTP_AUTHORIZATION' => $headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(422)->assertJsonPath('errors.0.field', 'body');
        $this->assertSame('user', DB::table('users')->where('id', $id)->value('role'));
    }

    public function test_me_answers_422_for_a_wrong_current_password(): void
    {
        [, $headers] = $this->signIn('user');

        $this->patchJson('/api/v1/users/me', ['current_password' => 'wrong', 'new_password' => 'a-brand-new-password'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'current_password')
            ->assertJsonPath('errors.0.code', 'invalid_value');
        $this->patchJson('/api/v1/users/me', ['new_password' => 'a-brand-new-password'], $headers)->assertStatus(422)->assertJsonPath('errors.0.code', 'required');
        $this->patchJson('/api/v1/users/me', ['current_password' => 'secret-password', 'new_password' => 'short'], $headers)->assertStatus(422)->assertJsonPath('errors.0.code', 'too_short');
    }

    public function test_an_admin_also_uses_me(): void
    {
        [$id, $headers] = $this->signIn('admin');

        $this->getJson('/api/v1/users/me', $headers)->assertOk()->assertJsonPath('id', $id)->assertJsonPath('role', 'admin');
        $this->patchJson('/api/v1/users/me', ['role' => 'user'], $headers)->assertStatus(422);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<string>
     */
    private function sortedKeys(array $body): array
    {
        $keys = array_keys($body);
        sort($keys);

        return $keys;
    }
}
