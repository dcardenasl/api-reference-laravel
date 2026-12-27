<?php

namespace Tests\Unit\Export;

use App\Features\Export\ExportJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExportHttpTest extends TestCase
{
    use InMemoryExportDatabase;

    /** @var array<string, string> */
    private array $headers;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpExportDatabase();
        [$this->owner, $this->headers] = $this->signIn('user');
        Queue::fake();
    }

    public function test_every_route_needs_a_token(): void
    {
        $id = (string) Str::uuid();
        foreach ([['POST', '/products/exports'], ['GET', "/jobs/{$id}"], ['GET', "/jobs/{$id}/result"]] as [$verb, $path]) {
            $this->json($verb, '/api/v1'.$path)->assertStatus(401);
        }
    }

    public function test_an_export_answers_202_with_the_pending_job_and_location_and_queues_it(): void
    {
        $response = $this->post('/api/v1/products/exports', [], $this->headers);

        $response->assertStatus(202)
            ->assertJsonPath('type', 'products_export')->assertJsonPath('status', 'pending')
            ->assertJsonPath('started_at', null)->assertJsonPath('finished_at', null)
            ->assertJsonPath('error', null)->assertJsonPath('result_url', null);
        $id = $response->json('id');
        $response->assertHeader('Location', "/api/v1/jobs/{$id}");
        $this->assertSame($this->owner, DB::table('jobs')->where('id', $id)->value('owner_id'));
        Queue::assertPushed(ExportJob::class, fn (ExportJob $job) => $job->jobId === $id && $job->afterCommit === true);
        $this->assertSame(0, DB::table('audit_entries')->count());
    }

    public function test_an_absent_body_is_the_same_as_an_empty_object_and_filters_are_stored(): void
    {
        $this->post('/api/v1/products/exports', [], $this->headers)->assertStatus(202);
        $this->call('POST', '/api/v1/products/exports', [], [], [], ['HTTP_AUTHORIZATION' => $this->headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{}')
            ->assertStatus(202);
        $category = $this->makeCategory();
        $id = $this->postJson('/api/v1/products/exports', ['category_id' => strtoupper($category), 'active' => false], $this->headers)
            ->assertStatus(202)->json('id');

        $row = DB::table('jobs')->where('id', $id)->sole();
        $this->assertSame($category, $row->filter_category_id);
        $this->assertEquals(0, $row->filter_active);
    }

    public function test_invalid_filters_and_bodies_are_rejected_without_creating_a_job(): void
    {
        $this->postJson('/api/v1/products/exports', ['category_id' => 'nope'], $this->headers)->assertStatus(422);
        $this->postJson('/api/v1/products/exports', ['active' => 'yes'], $this->headers)->assertStatus(422);
        $this->postJson('/api/v1/products/exports', ['other' => 1], $this->headers)->assertStatus(422);
        $this->call('POST', '/api/v1/products/exports', [], [], [], ['HTTP_AUTHORIZATION' => $this->headers['Authorization'], 'CONTENT_TYPE' => 'application/json'], '{bad')
            ->assertStatus(400);
        $this->assertSame(0, DB::table('jobs')->count());
        Queue::assertNothingPushed();
    }

    public function test_the_owner_reads_the_job_and_another_user_gets_404(): void
    {
        $id = $this->post('/api/v1/products/exports', [], $this->headers)->json('id');
        $this->getJson("/api/v1/jobs/{$id}", $this->headers)->assertOk()->assertJsonPath('id', $id);

        $other = $this->otherHeaders('other@example.com', 'user');
        $this->getJson("/api/v1/jobs/{$id}", $other)->assertStatus(404);
        $this->getJson("/api/v1/jobs/{$id}/result", $other)->assertStatus(404);
    }

    public function test_an_admin_reads_any_job(): void
    {
        $id = $this->post('/api/v1/products/exports', [], $this->headers)->json('id');
        $admin = $this->otherHeaders('admin@example.com', 'admin');

        $this->getJson("/api/v1/jobs/{$id}", $admin)->assertOk()->assertJsonPath('id', $id);
        $this->getJson("/api/v1/jobs/{$id}/result", $admin)->assertStatus(409);
    }

    public function test_an_unknown_or_malformed_id_is_404(): void
    {
        $this->getJson('/api/v1/jobs/'.Str::uuid(), $this->headers)->assertStatus(404);
        $this->getJson('/api/v1/jobs/not-a-uuid', $this->headers)->assertStatus(404);
        $this->getJson('/api/v1/jobs/not-a-uuid/result', $this->headers)->assertStatus(404);
    }

    public function test_the_result_is_409_until_the_job_succeeded(): void
    {
        foreach (['pending', 'running', 'failed'] as $status) {
            $id = $this->makeExportJob($this->owner, ['status' => $status, 'result' => null]);
            $this->getJson("/api/v1/jobs/{$id}/result", $this->headers)->assertStatus(409)
                ->assertHeader('Content-Type', 'application/problem+json');
        }
    }

    public function test_a_succeeded_job_serves_the_csv_with_its_headers_and_a_result_url(): void
    {
        $id = $this->makeExportJob($this->owner, ['status' => 'succeeded', 'result' => "id\r\n1\r\n", 'finished_at' => '2026-12-26T00:00:01Z']);

        $this->getJson("/api/v1/jobs/{$id}", $this->headers)->assertOk()
            ->assertJsonPath('status', 'succeeded')->assertJsonPath('result_url', "/api/v1/jobs/{$id}/result");
        $response = $this->get("/api/v1/jobs/{$id}/result", $this->headers)->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $response->assertHeader('Content-Disposition', "attachment; filename=\"products-{$id}.csv\"");
        $this->assertSame("id\r\n1\r\n", $response->getContent());
    }

    /** @return array<string, string> */
    private function otherHeaders(string $email, string $role): array
    {
        $this->makeUser($email, 'secret-password', $role);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'secret-password'])->json('access_token');

        return ['Authorization' => 'Bearer '.$token];
    }
}
