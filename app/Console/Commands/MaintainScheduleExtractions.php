<?php

namespace App\Console\Commands;

use App\Actions\Schedule\RunScheduleExtraction;
use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use App\Jobs\ProcessScheduleExtraction;
use App\Models\ScheduleExtraction;
use App\Services\Schedule\ScheduleExtractionFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('schedule-extractions:maintain')]
#[Description('Purges expired iPhone API extractions and recovers interrupted ones')]
class MaintainScheduleExtractions extends Command
{
    private const int STALLED_MINUTES = 15;

    private const int ABANDONED_FILE_MINUTES = 60;

    public function __construct(
        private readonly ScheduleExtractionFiles $files,
        private readonly RunScheduleExtraction $runScheduleExtraction,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        ScheduleExtraction::query()->where('expires_at', '<=', now())
            ->eachById(fn (ScheduleExtraction $extraction) => rescue(fn () => $this->files->purge($extraction)));

        $this->recoverInterrupted();
        $this->deleteAbandonedFiles();

        return Command::SUCCESS;
    }

    private function recoverInterrupted(): void
    {
        $stalledSince = now()->subMinutes(self::STALLED_MINUTES);

        // The dispatch failed or the queue lost the job. A duplicate delivery is harmless.
        ScheduleExtraction::query()->where('status', ScheduleExtractionStatus::Pending)->where('updated_at', '<=', $stalledSince)
            ->eachById(function (ScheduleExtraction $extraction): void {
                ProcessScheduleExtraction::dispatch($extraction->uuid);
                $extraction->touch();
            });

        // The worker died and the queue's own redelivery did not finish the work.
        ScheduleExtraction::query()->where('status', ScheduleExtractionStatus::Processing)->where('started_at', '<=', $stalledSince)
            ->eachById(fn (ScheduleExtraction $extraction) => $this->runScheduleExtraction->abandon($extraction->uuid, ScheduleExtractionError::ProcessingFailed));

        ScheduleExtraction::query()->whereNotIn('status', ScheduleExtractionStatus::active())->whereNotNull('input_paths')
            ->eachById(fn (ScheduleExtraction $extraction) => rescue(fn () => $this->files->deleteInputs($extraction)));
    }

    private function deleteAbandonedFiles(): void
    {
        $abandonedSince = now()->subMinutes(self::ABANDONED_FILE_MINUTES)->timestamp;
        $disk = $this->files->disk();

        foreach ($disk->directories() as $uuid) {
            if (File::lastModified($disk->path($uuid)) <= $abandonedSince && ScheduleExtraction::query()->where('uuid', $uuid)->doesntExist()) {
                $this->files->deleteDirectory($uuid);
            }
        }

        // OCR working images left behind when a worker is killed.
        foreach (File::glob(storage_path('app/ocr-*')) as $path) {
            if (File::lastModified($path) <= $abandonedSince) {
                File::delete($path);
            }
        }
    }
}
