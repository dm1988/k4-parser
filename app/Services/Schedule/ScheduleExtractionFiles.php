<?php

namespace App\Services\Schedule;

use App\Models\ScheduleExtraction;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Private storage for API extractions. Each extraction owns one directory, named by its UUID, that
 * holds the ordered uploads until processing ends and the events until the extraction expires.
 */
class ScheduleExtractionFiles
{
    private const string DISK = 'schedule_extractions';

    public function disk(): FilesystemAdapter
    {
        return Storage::disk(self::DISK);
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<string>
     */
    public function storeInputs(string $uuid, array $files): array
    {
        $paths = [];

        foreach ($files as $index => $file) {
            $path = $uuid.'/input-'.($index + 1).'.'.strtolower($file->getClientOriginalExtension());
            $this->disk()->putFileAs('', $file, $path);
            $paths[] = $path;
        }

        return $paths;
    }

    /**
     * The stored uploads in their original order, named by storage path so no client filename is kept.
     *
     * @return list<UploadedFile>
     */
    public function inputs(ScheduleExtraction $extraction): array
    {
        return array_map(
            fn (string $path): UploadedFile => new UploadedFile($this->disk()->path($path), basename($path), test: true),
            $extraction->input_paths ?? [],
        );
    }

    public function deleteInputs(ScheduleExtraction $extraction): void
    {
        $this->disk()->delete($extraction->input_paths ?? []);
        ScheduleExtraction::query()->whereKey($extraction->id)->update(['input_paths' => null]);
    }

    /**
     * Stores events under a name unique to one attempt, so concurrent attempts cannot overwrite each
     * other. OCR text may hold invalid UTF-8, which JSON cannot carry.
     *
     * @param  list<array<string, mixed>>  $events
     */
    public function storeEvents(string $uuid, string $attemptToken, array $events): string
    {
        $path = "{$uuid}/events-{$attemptToken}.json";
        $this->disk()->put($path, json_encode($events, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

        return $path;
    }

    public function deleteDirectory(string $uuid): void
    {
        $this->disk()->deleteDirectory($uuid);
    }

    /** Files go first: if removing them fails, the row remains and a later purge tries again. */
    public function purge(ScheduleExtraction $extraction): void
    {
        $this->deleteDirectory($extraction->uuid);
        $extraction->delete();
    }

    public function purgeFor(User $user): void
    {
        $user->scheduleExtractions()->get()->each($this->purge(...));
    }
}
