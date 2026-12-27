<?php

namespace App\Features\Export;

use App\Common\ProblemException;
use App\Features\Auth\AuthenticatedUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

/**
 * Product exports (annex A.6). A request stores a pending job and queues its message after the commit, so a worker
 * never sees a message without its row. The worker moves the job pending to running to succeeded or failed (it only
 * advances), reads the products page by page with a (created_at, id) cursor and stores the CSV in the job.
 * A running job whose start is older than STALE_AFTER_SECONDS lost its worker for good and is failed; one that is
 * younger is redelivered after a worker restart and is simply run again, which gives the same file.
 */
class ExportService
{
    public const HEADER = ['id', 'sku', 'name', 'description', 'price_cents', 'category_id', 'stock', 'active', 'created_at', 'updated_at'];

    /** Longer than the queue's retry_after, so a redelivered message is never mistaken for a lost one. */
    public const STALE_AFTER_SECONDS = 300;

    public const PAGE_SIZE = 200;

    public function __construct(private readonly ExportRepository $repository) {}

    /**
     * @param  array<string, mixed>  $input  the optional category_id and active filters
     * @return array<string, mixed> the pending job
     */
    public function create(AuthenticatedUser $caller, array $input): array
    {
        $id = (string) Str::uuid();
        $now = self::stamp(Carbon::now());

        return $this->repository->transaction(function () use ($caller, $input, $id, $now): array {
            $this->repository->insert([
                'id' => $id, 'owner_id' => $caller->id, 'type' => 'products_export', 'status' => 'pending',
                'filter_category_id' => isset($input['category_id']) ? strtolower((string) $input['category_id']) : null,
                'filter_active' => isset($input['active']) ? (bool) $input['active'] : null,
                'created_at' => $now,
            ]);
            // Held until this transaction commits and dropped if it rolls back.
            ExportJob::dispatch($id)->afterCommit();

            return self::present($this->repository->find($id) ?? throw ProblemException::notFound());
        });
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ProblemException 404 for a job that does not exist or is not the caller's (an admin sees every job)
     */
    public function get(AuthenticatedUser $caller, string $id): array
    {
        return self::present($this->visible($caller, $id));
    }

    /**
     * @throws ProblemException 404 as for get(), 409 until the job has succeeded
     */
    public function result(AuthenticatedUser $caller, string $id): string
    {
        $row = $this->visible($caller, $id);
        if ($row->status !== 'succeeded') {
            throw ProblemException::conflict('The export has not succeeded.');
        }

        return (string) $row->result;
    }

    /** Runs one export for the worker. Never throws for a failed export: the failure is the job's state. */
    public function process(string $id): void
    {
        $this->failStale();
        $row = $this->repository->find($id);
        if ($row === null || ! in_array($row->status, ['pending', 'running'], true)) {
            return;
        }
        if ($row->status === 'pending' && ! $this->repository->claim($id, self::stamp(Carbon::now()))) {
            // Another worker claimed it between the read and the update; it owns the run.
            return;
        }

        try {
            $csv = $this->build($row);
        } catch (Throwable $e) {
            report($e);
            $this->repository->fail($id, 'The export could not be produced.', self::stamp(Carbon::now()));

            return;
        }
        $this->repository->succeed($id, $csv, self::stamp(Carbon::now()));
    }

    /** Fails the running jobs whose worker is gone. @return int how many */
    public function failStale(): int
    {
        $now = Carbon::now();

        return $this->repository->failStale(
            self::stamp($now->copy()->subSeconds(self::STALE_AFTER_SECONDS)),
            'The export did not finish in time.',
            self::stamp($now),
        );
    }

    /** The queue gave up on the message: the export fails with it. */
    public function abandon(string $id): void
    {
        $this->repository->fail($id, 'The export was abandoned after repeated attempts.', self::stamp(Carbon::now()));
    }

    private function visible(AuthenticatedUser $caller, string $id): stdClass
    {
        $row = Str::isUuid($id) ? $this->repository->find(strtolower($id)) : null;
        if ($row === null || (! $caller->isAdmin() && $row->owner_id !== $caller->id)) {
            throw ProblemException::notFound();
        }

        return $row;
    }

    private function build(stdClass $job): string
    {
        $filters = [
            'category_id' => $job->filter_category_id === null ? null : (string) $job->filter_category_id,
            'active' => $job->filter_active === null ? null : (bool) $job->filter_active,
        ];
        $csv = Csv::row(self::HEADER);
        $after = null;
        do {
            $rows = $this->repository->productsAfter($filters, $after, self::PAGE_SIZE);
            foreach ($rows as $product) {
                $csv .= self::line($product);
            }
            $last = end($rows);
            $after = $last === false ? null : [(string) $last->created_at, (string) $last->id];
        } while (count($rows) === self::PAGE_SIZE);

        return $csv;
    }

    private static function line(stdClass $p): string
    {
        return implode(',', [
            Csv::field((string) $p->id),
            Csv::text((string) $p->sku),
            Csv::text((string) $p->name),
            Csv::text($p->description === null ? null : (string) $p->description),
            Csv::field((int) $p->price_cents),
            Csv::field((string) $p->category_id),
            Csv::field((int) $p->stock),
            Csv::field((bool) $p->active),
            Csv::field(self::stamp(Carbon::parse((string) $p->created_at))),
            Csv::field(self::stamp(Carbon::parse((string) $p->updated_at))),
        ]).Csv::EOL;
    }

    /** @return array<string, mixed> */
    private static function present(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'type' => (string) $row->type,
            'status' => (string) $row->status,
            'created_at' => self::stamp(Carbon::parse((string) $row->created_at)),
            'started_at' => $row->started_at === null ? null : self::stamp(Carbon::parse((string) $row->started_at)),
            'finished_at' => $row->finished_at === null ? null : self::stamp(Carbon::parse((string) $row->finished_at)),
            'error' => $row->error === null ? null : (string) $row->error,
            'result_url' => $row->status === 'succeeded' ? "/api/v1/jobs/{$row->id}/result" : null,
        ];
    }

    private static function stamp(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
