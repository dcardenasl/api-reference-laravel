<?php

namespace App\Features\Export;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** The queue message of one product export; the work is in ExportService::process. */
class ExportJob implements ShouldQueue
{
    use Queueable;

    /** A message that was taken again after a lost worker is tried a few times, then the export is failed. */
    public int $tries = 3;

    public function __construct(public readonly string $jobId)
    {
        $this->afterCommit();
    }

    public function handle(ExportService $service): void
    {
        $service->process($this->jobId);
    }

    public function failed(?Throwable $exception): void
    {
        app(ExportService::class)->abandon($this->jobId);
    }
}
