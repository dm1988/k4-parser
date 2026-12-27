<?php

namespace App\Actions\Schedule;

use App\Actions\Extract\HandleExtractExecution;
use App\DTOs\ExtractedResultData;
use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use App\Exceptions\ExtractSourceResolutionException;
use App\Jobs\ProcessScheduleExtraction;
use App\Models\ScheduleExtraction;
use App\Services\Calendar\ScheduleEventSerializer;
use App\Services\Schedule\Extractor\PdfTextExtractor;
use App\Services\Schedule\ScheduleExtractionFiles;
use App\Services\Schedule\ScheduleExtractionWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns one accepted upload into calendar events. Every attempt claims the extraction with its own token
 * and may only publish while it still holds that claim, so duplicate deliveries cannot conflict.
 */
class RunScheduleExtraction
{
    public function __construct(
        private readonly HandleExtractExecution $handleExtractExecution,
        private readonly PdfTextExtractor $pdfTextExtractor,
        private readonly ScheduleEventSerializer $scheduleEventSerializer,
        private readonly ScheduleExtractionFiles $files,
        private readonly ScheduleExtractionWorkflow $workflow,
    ) {}

    /**
     * @throws Throwable When the failure may be transient and the attempt should be retried.
     */
    public function handle(string $uuid): void
    {
        $attemptToken = (string) Str::uuid();
        $extraction = $this->claim($uuid, $attemptToken);

        if ($extraction === null) {
            return;
        }

        try {
            $events = $this->extractEvents($extraction);
            $eventsPath = $this->files->storeEvents($uuid, $attemptToken, $events);
        } catch (Throwable $throwable) {
            if ($throwable instanceof ExtractSourceResolutionException && $throwable->reason !== ScheduleExtractionError::TemporarilyUnavailable) {
                $this->finish($extraction, $attemptToken, [
                    'status' => ScheduleExtractionStatus::Failed,
                    'error_code' => $throwable->reason ?? ScheduleExtractionError::UnreadableFile,
                    'error_file_position' => $throwable->filePosition,
                ]);

                return;
            }

            $this->finish($extraction, $attemptToken, ['status' => ScheduleExtractionStatus::Pending, 'finished_at' => null]);

            throw $throwable;
        }

        $published = $this->finish($extraction, $attemptToken, [
            'status' => ScheduleExtractionStatus::Completed,
            'events_path' => $eventsPath,
            'event_count' => count($events),
        ]);

        if (! $published) {
            $this->files->disk()->delete($eventsPath);
        }
    }

    /** Ends an extraction whose attempts are exhausted. */
    public function abandon(string $uuid, ScheduleExtractionError $error): void
    {
        $extraction = ScheduleExtraction::query()->where('uuid', $uuid)->first();

        if ($extraction === null) {
            return;
        }

        ScheduleExtraction::query()->whereKey($extraction->id)->whereIn('status', ScheduleExtractionStatus::active())->update([
            'status' => ScheduleExtractionStatus::Failed,
            'error_code' => $error,
            'attempt_token' => null,
            'finished_at' => now(),
        ]);
        $this->files->deleteInputs($extraction);
    }

    /** Takes a waiting extraction, or one whose previous worker has outlived the job timeout. */
    private function claim(string $uuid, string $attemptToken): ?ScheduleExtraction
    {
        $claimed = ScheduleExtraction::query()
            ->unexpired()
            ->where('uuid', $uuid)
            ->where(fn ($query) => $query
                ->where('status', ScheduleExtractionStatus::Pending)
                ->orWhere(fn ($query) => $query
                    ->where('status', ScheduleExtractionStatus::Processing)
                    ->where('started_at', '<=', now()->subSeconds(ProcessScheduleExtraction::TIMEOUT_SECONDS))))
            ->update([
                'status' => ScheduleExtractionStatus::Processing,
                'attempt_token' => $attemptToken,
                'started_at' => now(),
            ]);

        return $claimed === 1 ? ScheduleExtraction::query()->with('user')->where('uuid', $uuid)->first() : null;
    }

    /**
     * Records an outcome only while this attempt still holds the claim.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function finish(ScheduleExtraction $extraction, string $attemptToken, array $attributes): bool
    {
        $updated = ScheduleExtraction::query()
            ->whereKey($extraction->id)
            ->where('attempt_token', $attemptToken)
            ->update(['finished_at' => now(), ...$attributes, 'attempt_token' => null]) === 1;

        if ($updated && $attributes['status'] !== ScheduleExtractionStatus::Pending) {
            // The outcome is already saved, so a failed deletion is left to the maintenance command.
            rescue(fn () => $this->files->deleteInputs($extraction));
        }

        return $updated;
    }

    /** @return list<array<string, mixed>> */
    private function extractEvents(ScheduleExtraction $extraction): array
    {
        $files = $this->files->inputs($extraction);
        $events = [];
        // Airline codes and flight tracker links follow the preferences of the signed-in user.
        Auth::setUser($extraction->user);

        try {
            $this->handleExtractExecution->handle(
                userId: $extraction->user_id,
                sourceType: $this->isPdf($files) ? 'pdf' : 'image',
                parserType: $this->isPdf($files) ? 'unknown' : 'screenshot',
                file: $files,
                operation: function () use ($extraction, $files, &$events): array {
                    $this->ensurePdfLength($files);
                    $payload = $this->workflow->extract($files, null, $extraction->event_types, retainText: false);
                    $this->ensureComplete($payload, count($files));
                    $events = $this->scheduleEventSerializer->serialize($payload['result']->parsed['calendar_events']);

                    return $payload;
                },
            );
        } finally {
            Auth::forgetUser();
        }

        return $events;
    }

    /** @param list<UploadedFile> $files */
    private function ensurePdfLength(array $files): void
    {
        if ($this->isPdf($files) && $this->pdfTextExtractor->pageCount((string) $files[0]->getRealPath()) > (int) config('schedule.api.max_pdf_pages')) {
            throw $this->failure(ScheduleExtractionError::PdfTooLong);
        }
    }

    /**
     * The web page shows partial results for review. The app adds every event at once, so an
     * incomplete schedule is refused instead.
     *
     * @param  array{parsed: array<string, mixed>, result: ExtractedResultData, failed_files: list<array{filename: string, error: string}>, failed_positions: list<int>, unreadable_positions: list<int>}  $payload
     */
    private function ensureComplete(array $payload, int $fileCount): void
    {
        if (($payload['parsed']['calendar_events'] ?? []) === []) {
            throw $this->failure(ScheduleExtractionError::NoEventsFound, $fileCount > 1 ? $payload['failed_positions'][0] ?? null : null, max(1, count($payload['failed_files'])));
        }

        if ($payload['failed_positions'] !== []) {
            $position = $payload['failed_positions'][0];
            $error = in_array($position, $payload['unreadable_positions'], true) ? ScheduleExtractionError::UnreadableFile : ScheduleExtractionError::NoEventsFound;

            throw $this->failure($error, $position, count($payload['failed_files']));
        }

        if (($payload['result']->parsed['calendar_events'] ?? []) === []) {
            throw $this->failure(ScheduleExtractionError::NoMatchingEvents);
        }
    }

    private function failure(ScheduleExtractionError $error, ?int $filePosition = null, ?int $failedFileCount = null): ExtractSourceResolutionException
    {
        return new ExtractSourceResolutionException(
            $error->message($filePosition),
            ['file' => $error->message($filePosition)],
            failedFileCount: $failedFileCount,
            reason: $error,
            filePosition: $filePosition,
        );
    }

    /** @param list<UploadedFile> $files */
    private function isPdf(array $files): bool
    {
        return ($files[0] ?? null)?->getMimeType() === 'application/pdf';
    }
}
