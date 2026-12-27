<?php

namespace App\Actions\Schedule;

use App\Enums\ScheduleExtractionStatus;
use App\Exceptions\ApiException;
use App\Jobs\ProcessScheduleExtraction;
use App\Models\ScheduleExtraction;
use App\Models\User;
use App\Services\Schedule\ScheduleExtractionFiles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SubmitScheduleExtraction
{
    public function __construct(private readonly ScheduleExtractionFiles $files) {}

    /**
     * Accepts an upload once per idempotency key. A retry of the same payload returns the original
     * extraction, for which `wasRecentlyCreated` is false.
     *
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $eventTypes
     */
    public function handle(User $user, string $idempotencyKey, array $files, array $eventTypes): ScheduleExtraction
    {
        sort($eventTypes);
        $fingerprint = $this->fingerprint($files, $eventTypes);
        $existing = $this->existing($user, $idempotencyKey);

        if ($existing !== null) {
            return $this->matching($existing, $fingerprint);
        }

        $uuid = (string) Str::uuid();

        try {
            $inputPaths = $this->files->storeInputs($uuid, $files);
            $extraction = DB::transaction(function () use ($user, $idempotencyKey, $eventTypes, $fingerprint, $uuid, $inputPaths): ScheduleExtraction {
                // Serializes one user's submissions, so the active limit holds under concurrent uploads.
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                return $this->existing($user, $idempotencyKey) ?? $this->create($user, [
                    'uuid' => $uuid,
                    'idempotency_key' => $idempotencyKey,
                    'payload_fingerprint' => $fingerprint,
                    'status' => ScheduleExtractionStatus::Pending,
                    'event_types' => $eventTypes,
                    'input_paths' => $inputPaths,
                    'expires_at' => now()->addHours((int) config('schedule.api.retention_hours')),
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->files->deleteDirectory($uuid);

            return $this->matching($this->existing($user, $idempotencyKey) ?? throw $exception, $fingerprint);
        } catch (Throwable $throwable) {
            $this->files->deleteDirectory($uuid);

            throw $throwable;
        }

        if (! $extraction->wasRecentlyCreated) {
            $this->files->deleteDirectory($uuid);

            return $this->matching($extraction, $fingerprint);
        }

        // The extraction is already durable, so a queue outage is left to the maintenance command.
        rescue(fn () => Bus::dispatch(new ProcessScheduleExtraction($extraction->uuid)));

        return $extraction;
    }

    /** @param array<string, mixed> $attributes */
    private function create(User $user, array $attributes): ScheduleExtraction
    {
        $active = $user->scheduleExtractions()->unexpired()->whereIn('status', ScheduleExtractionStatus::active())->count();

        if ($active >= (int) config('schedule.api.max_active')) {
            throw new ApiException(429, 'too_many_active_extractions', 'Wait for your current uploads to finish, then try again.', ['Retry-After' => '15']);
        }

        return $user->scheduleExtractions()->create($attributes);
    }

    private function existing(User $user, string $idempotencyKey): ?ScheduleExtraction
    {
        $extraction = $user->scheduleExtractions()->where('idempotency_key', $idempotencyKey)->first();

        if ($extraction?->expires_at->isPast()) {
            $this->files->purge($extraction);

            return null;
        }

        return $extraction;
    }

    private function matching(ScheduleExtraction $extraction, string $fingerprint): ScheduleExtraction
    {
        if (! hash_equals($extraction->payload_fingerprint, $fingerprint)) {
            throw new ApiException(409, 'idempotency_key_reused', 'This Idempotency-Key was already used for a different upload.');
        }

        return $extraction;
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $eventTypes
     */
    private function fingerprint(array $files, array $eventTypes): string
    {
        return hash('sha256', (string) json_encode([
            'files' => array_map(static fn (UploadedFile $file): string|false => hash_file('sha256', (string) $file->getRealPath()), $files),
            'event_types' => $eventTypes,
        ]));
    }
}
