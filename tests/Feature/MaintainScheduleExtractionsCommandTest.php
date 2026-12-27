<?php

namespace Tests\Feature;

use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use App\Jobs\ProcessScheduleExtraction;
use App\Models\ScheduleExtraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaintainScheduleExtractionsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_extractions_and_their_files_are_purged(): void
    {
        $disk = Storage::fake('schedule_extractions');
        $expired = ScheduleExtraction::factory()->completed()->expired()->create();
        $current = ScheduleExtraction::factory()->completed()->create();
        $disk->put($expired->events_path, 'expired');
        $disk->put($current->events_path, 'current');

        $this->artisan('schedule-extractions:maintain')->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertModelExists($current);
        $this->assertSame([$current->events_path], $disk->allFiles());
    }

    public function test_an_extraction_left_pending_is_queued_again_once(): void
    {
        Storage::fake('schedule_extractions');
        Queue::fake([ProcessScheduleExtraction::class]);
        $stalled = ScheduleExtraction::factory()->create(['updated_at' => now()->subMinutes(16)]);
        ScheduleExtraction::factory()->create();

        $this->artisan('schedule-extractions:maintain')->assertSuccessful();
        $this->artisan('schedule-extractions:maintain')->assertSuccessful();

        Queue::assertPushedTimes(ProcessScheduleExtraction::class, 1);
        Queue::assertPushed(ProcessScheduleExtraction::class, fn (ProcessScheduleExtraction $job): bool => $job->extractionUuid === $stalled->uuid);
    }

    public function test_an_extraction_whose_worker_died_fails_and_loses_its_uploads(): void
    {
        $disk = Storage::fake('schedule_extractions');
        $dead = ScheduleExtraction::factory()->processing()->create(['started_at' => now()->subMinutes(16), 'input_paths' => ['dead/input-1.png']]);
        $running = ScheduleExtraction::factory()->processing()->create(['input_paths' => ['running/input-1.png']]);
        $disk->put('dead/input-1.png', 'upload');
        $disk->put('running/input-1.png', 'upload');

        $this->artisan('schedule-extractions:maintain')->assertSuccessful();

        $this->assertSame(ScheduleExtractionStatus::Failed, $dead->refresh()->status);
        $this->assertSame(ScheduleExtractionError::ProcessingFailed, $dead->error_code);
        $this->assertSame(ScheduleExtractionStatus::Processing, $running->refresh()->status);
        $this->assertSame(['running/input-1.png'], $disk->allFiles());
    }

    public function test_uploads_left_after_an_outcome_and_abandoned_directories_are_deleted(): void
    {
        $disk = Storage::fake('schedule_extractions');
        ScheduleExtraction::factory()->failed()->create(['input_paths' => ['finished/input-1.png']]);
        foreach (['finished', 'abandoned', 'uploading'] as $directory) {
            $disk->put("{$directory}/input-1.png", 'upload');
        }
        touch($disk->path('abandoned'), now()->subMinutes(61)->timestamp);

        $this->artisan('schedule-extractions:maintain')->assertSuccessful();

        $this->assertSame(['uploading/input-1.png'], $disk->allFiles());
    }
}
