<?php

namespace App\Jobs;

use App\Actions\Schedule\RunScheduleExtraction;
use App\Enums\ScheduleExtractionError;
use App\Exceptions\ExtractSourceResolutionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessScheduleExtraction implements ShouldQueue
{
    use Queueable;

    /** Covers five 30-second OCR runs; kept below the connection's 300-second reservation. */
    public const int TIMEOUT_SECONDS = 240;

    public int $tries = 3;

    public int $timeout = self::TIMEOUT_SECONDS;

    /** A schedule that runs out of time once would do so again, so timeouts are not retried. */
    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public string $extractionUuid)
    {
        $this->onConnection('schedule-extractions');
        $this->onQueue('schedule-extractions');
    }

    public function handle(RunScheduleExtraction $runScheduleExtraction): void
    {
        $runScheduleExtraction->handle($this->extractionUuid);
    }

    public function failed(?Throwable $exception): void
    {
        $reason = $exception instanceof ExtractSourceResolutionException ? $exception->reason : null;

        app(RunScheduleExtraction::class)->abandon($this->extractionUuid, $reason ?? ScheduleExtractionError::ProcessingFailed);
    }
}
