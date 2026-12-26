<?php

namespace App\Features\Export;

use Closure;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Storage of the export jobs and the keyset reads of the products they export. */
class ExportRepository
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function transaction(Closure $callback): mixed
    {
        return DB::transaction(fn () => $callback());
    }

    /** @param  array<string, mixed>  $values  every column of the new job */
    public function insert(array $values): void
    {
        DB::table('jobs')->insert($values);
    }

    public function find(string $id): ?stdClass
    {
        return DB::table('jobs')->where('id', $id)->first();
    }

    /** @return bool true when this call moved the job from pending to running */
    public function claim(string $id, string $now): bool
    {
        return DB::table('jobs')->where('id', $id)->where('status', 'pending')
            ->update(['status' => 'running', 'started_at' => $now]) === 1;
    }

    /** @return bool true when the job was running and now is succeeded */
    public function succeed(string $id, string $csv, string $now): bool
    {
        return DB::table('jobs')->where('id', $id)->where('status', 'running')
            ->update(['status' => 'succeeded', 'finished_at' => $now, 'result' => $csv, 'error' => null]) === 1;
    }

    /** @return bool true when the job was not finished and now is failed */
    public function fail(string $id, string $error, string $now): bool
    {
        return DB::table('jobs')->where('id', $id)->whereIn('status', ['pending', 'running'])
            ->update(['status' => 'failed', 'finished_at' => $now, 'error' => $error]) === 1;
    }

    /** @return int how many running jobs started before the cutoff and were failed */
    public function failStale(string $cutoff, string $error, string $now): int
    {
        return DB::table('jobs')->where('status', 'running')->where('started_at', '<', $cutoff)
            ->update(['status' => 'failed', 'finished_at' => $now, 'error' => $error]);
    }

    /**
     * The next products after a position, ordered by (created_at, id). It seeks with a row comparison, so the cost
     * of a page does not grow with the pages already read, and rows written meanwhile cannot shift it.
     *
     * @param  array{category_id: ?string, active: ?bool}  $filters
     * @param  array{0: string, 1: string}|null  $after  created_at and id of the last product read
     * @return list<stdClass>
     */
    public function productsAfter(array $filters, ?array $after, int $limit): array
    {
        $query = DB::table('products')->orderBy('created_at')->orderBy('id')->limit($limit);
        if ($filters['category_id'] !== null) {
            $query->where('category_id', $filters['category_id']);
        }
        if ($filters['active'] !== null) {
            $query->where('active', $filters['active']);
        }
        if ($after !== null) {
            $query->whereRaw('(created_at, id) > (?, ?)', $after);
        }

        return array_values($query->get()->all());
    }
}
