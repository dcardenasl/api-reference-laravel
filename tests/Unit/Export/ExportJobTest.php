<?php

namespace Tests\Unit\Export;

use App\Features\Auth\AuthenticatedUser;
use App\Features\Export\ExportJob;
use App\Features\Export\ExportRepository;
use App\Features\Export\ExportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ExportJobTest extends TestCase
{
    use InMemoryExportDatabase;

    private ExportService $exports;

    private string $owner;

    private string $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpExportDatabase();
        config(['queue.default' => 'database']);
        $this->exports = $this->app->make(ExportService::class);
        $this->owner = $this->makeUser();
        $this->category = $this->makeCategory();
    }

    private function work(string $id): void
    {
        (new ExportJob($id))->handle($this->exports);
    }

    /** @return list<list<string|null>> the rows of the CSV, header included */
    private function rows(string $id): array
    {
        $csv = (string) DB::table('jobs')->where('id', $id)->value('result');
        $this->assertStringEndsWith("\r\n", $csv);

        return array_map(str_getcsv(...), explode("\r\n", substr($csv, 0, -2)));
    }

    public function test_the_job_is_queued_only_after_the_commit(): void
    {
        $caller = new AuthenticatedUser($this->owner, 'user');

        $created = $this->exports->create($caller, []);
        $this->assertSame(1, DB::table('queue_jobs')->count());
        $this->assertStringContainsString($created['id'], (string) DB::table('queue_jobs')->value('payload'));

        try {
            DB::transaction(function () use ($caller): void {
                $this->exports->create($caller, []);
                $this->assertSame(1, DB::table('queue_jobs')->count(), 'nothing is queued before the commit');
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame(1, DB::table('queue_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_a_pending_job_runs_to_succeeded_with_the_header_and_every_product(): void
    {
        $this->makeProduct($this->category, ['sku' => 'AAA-1', 'name' => 'A', 'created_at' => '2026-12-26T00:00:02Z']);
        $this->makeProduct($this->category, ['sku' => 'AAA-2', 'name' => 'B', 'created_at' => '2026-12-26T00:00:01Z', 'active' => false]);
        $id = $this->makeExportJob($this->owner);

        $this->work($id);

        $job = DB::table('jobs')->where('id', $id)->sole();
        $this->assertSame('succeeded', $job->status);
        $this->assertNotNull($job->started_at);
        $this->assertNotNull($job->finished_at);
        $rows = $this->rows($id);
        $this->assertSame(['id', 'sku', 'name', 'description', 'price_cents', 'category_id', 'stock', 'active', 'created_at', 'updated_at'], $rows[0]);
        $this->assertSame(['AAA-2', 'AAA-1'], array_column(array_slice($rows, 1), 1));
        $this->assertSame('false', $rows[1][7]);
        $this->assertSame('2026-12-26T00:00:01Z', $rows[1][8]);
        $this->assertSame('', $rows[1][3], 'a null description is empty');
    }

    public function test_rows_are_ordered_by_created_at_then_id_across_pages(): void
    {
        $same = '2026-12-26T00:00:00Z';
        $ids = [];
        for ($i = 0; $i < ExportService::PAGE_SIZE * 2 + 5; $i++) {
            $ids[] = $this->makeProduct($this->category, ['created_at' => $same]);
        }
        $late = $this->makeProduct($this->category, ['created_at' => '2026-12-27T00:00:00Z']);
        sort($ids);
        $job = $this->makeExportJob($this->owner);

        $this->work($job);

        $exported = array_column(array_slice($this->rows($job), 1), 0);
        $this->assertSame([...$ids, $late], $exported);
    }

    public function test_pages_seek_with_a_cursor_not_an_offset(): void
    {
        for ($i = 0; $i < ExportService::PAGE_SIZE + 1; $i++) {
            $this->makeProduct($this->category);
        }
        $job = $this->makeExportJob($this->owner);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'from "products"')) {
                $queries[] = $query->sql;
            }
        });

        $this->work($job);

        $this->assertCount(2, $queries);
        $this->assertStringNotContainsString('offset', $queries[1]);
        $this->assertStringContainsString('("created_at", "id") > (?, ?)', str_replace('(created_at, id)', '("created_at", "id")', $queries[1]));
    }

    public function test_filters_limit_the_rows(): void
    {
        $other = $this->makeCategory('Toys');
        $keep = $this->makeProduct($this->category, ['active' => true]);
        $this->makeProduct($this->category, ['active' => false]);
        $this->makeProduct($other, ['active' => true]);
        $job = $this->makeExportJob($this->owner, ['filter_category_id' => $this->category, 'filter_active' => true]);

        $this->work($job);

        $this->assertSame([$keep], array_column(array_slice($this->rows($job), 1), 0));
    }

    public function test_text_columns_are_guarded_and_quoted(): void
    {
        $this->makeProduct($this->category, ['sku' => 'F-1', 'name' => '=HYPERLINK("x")', 'description' => "+1,\nline"]);
        $job = $this->makeExportJob($this->owner);

        $this->work($job);

        $row = $this->rows($job)[1];
        $this->assertSame('\'=HYPERLINK("x")', $row[2]);
        $this->assertSame("'+1,\nline", $row[3]);
    }

    public function test_an_empty_catalog_gives_only_the_header(): void
    {
        $job = $this->makeExportJob($this->owner);

        $this->work($job);

        $this->assertCount(1, $this->rows($job));
    }

    public function test_a_running_job_that_a_restarted_worker_picks_up_runs_again_to_the_same_file(): void
    {
        $this->makeProduct($this->category);
        $job = $this->makeExportJob($this->owner, ['status' => 'running', 'started_at' => Carbon::now()->subSeconds(60)->utc()->format('Y-m-d\TH:i:s\Z')]);

        $this->work($job);

        $this->assertSame('succeeded', DB::table('jobs')->where('id', $job)->value('status'));
        $this->assertCount(2, $this->rows($job));
    }

    public function test_a_stale_running_job_is_failed_and_not_run(): void
    {
        $this->makeProduct($this->category);
        $stale = Carbon::now()->subSeconds(ExportService::STALE_AFTER_SECONDS + 5)->utc()->format('Y-m-d\TH:i:s\Z');
        $job = $this->makeExportJob($this->owner, ['status' => 'running', 'started_at' => $stale]);
        $pending = $this->makeExportJob($this->owner);

        $this->work($pending);

        $row = DB::table('jobs')->where('id', $job)->sole();
        $this->assertSame('failed', $row->status);
        $this->assertNotNull($row->error);
        $this->assertNotNull($row->finished_at);
        $this->assertNull($row->result);
        $this->assertSame('succeeded', DB::table('jobs')->where('id', $pending)->value('status'));
        $this->work($job);
        $this->assertSame('failed', DB::table('jobs')->where('id', $job)->value('status'));
    }

    public function test_status_only_advances(): void
    {
        $done = $this->makeExportJob($this->owner, ['status' => 'succeeded', 'result' => 'kept', 'finished_at' => '2026-12-26T00:00:01Z']);
        $failed = $this->makeExportJob($this->owner, ['status' => 'failed', 'error' => 'x', 'finished_at' => '2026-12-26T00:00:01Z']);

        $this->work($done);
        $this->work($failed);
        $this->exports->abandon($done);

        $this->assertSame('succeeded', DB::table('jobs')->where('id', $done)->value('status'));
        $this->assertSame('kept', DB::table('jobs')->where('id', $done)->value('result'));
        $this->assertSame('failed', DB::table('jobs')->where('id', $failed)->value('status'));
        $repository = $this->app->make(ExportRepository::class);
        $this->assertFalse($repository->claim($done, '2026-12-27T00:00:00Z'));
        $this->assertFalse($repository->succeed($failed, 'late', '2026-12-27T00:00:00Z'));
    }

    public function test_an_unknown_job_is_ignored(): void
    {
        $this->work('00000000-0000-4000-8000-000000000000');
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_an_export_that_breaks_fails_the_job(): void
    {
        $job = $this->makeExportJob($this->owner);
        DB::unprepared('DROP TABLE products');

        $this->work($job);

        $row = DB::table('jobs')->where('id', $job)->sole();
        $this->assertSame('failed', $row->status);
        $this->assertSame('The export could not be produced.', $row->error);
    }

    public function test_the_queue_giving_up_fails_the_job(): void
    {
        $job = $this->makeExportJob($this->owner, ['status' => 'running', 'started_at' => '2026-12-26T00:00:00Z']);

        (new ExportJob($job))->failed(new RuntimeException('attempts'));

        $this->assertSame('failed', DB::table('jobs')->where('id', $job)->value('status'));
    }
}
