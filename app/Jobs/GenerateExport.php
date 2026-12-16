<?php

namespace App\Jobs;

use App\Services\Exports\Exporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Builds one background export (R-8). The payload is the export id only — no parameters, names or figures. The
 * Exporter re-checks the owner and the export permission and builds only a queued export, so a retry or a second
 * worker never makes a second file or notification.
 */
class GenerateExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public int $backoff = 30;

    public function __construct(public readonly string $exportId) {}

    public function handle(Exporter $exporter): void
    {
        $exporter->generate($this->exportId);
    }

    public function failed(?Throwable $e): void
    {
        app(Exporter::class)->failed($this->exportId);
    }
}
