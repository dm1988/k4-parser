<?php

namespace Tests\Feature;

use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use App\Exceptions\ExtractSourceResolutionException;
use App\Jobs\ProcessScheduleExtraction;
use App\Models\ExtractRequest;
use App\Models\ScheduleExtraction;
use App\Models\User;
use App\Services\Calendar\ScheduleEventSerializer;
use App\Services\Schedule\ScheduleInputResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProcessScheduleExtractionTest extends TestCase
{
    use RefreshDatabase;

    private const string DUTY = "July 2026\nDetails\nDuty start 07:00\nFri R1 LAX-LAX 07:00 15:00 07:00 15:00 -\n24Jul Duty end 15:00";

    private const string FLIGHT = "October 2026\nDetails\nOct 10 09:00 - Oct 10 11:00\nK4 240\nLAX - AUS | FO 77X 2:00h";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('schedule_extractions');
        Http::fake(['*' => Http::response([], 404)]);
    }

    public function test_a_screenshot_batch_becomes_one_event_list_and_its_uploads_are_deleted(): void
    {
        $extraction = $this->extraction([self::DUTY, self::FLIGHT]);

        $this->process($extraction);

        $extraction->refresh();
        $this->assertSame(ScheduleExtractionStatus::Completed, $extraction->status);
        $this->assertSame(2, $extraction->event_count);
        $this->assertSame(['duty', 'flight'], array_column($this->events($extraction), 'type'));
        $this->assertNull($extraction->input_paths);
        $this->assertSame([$extraction->events_path], Storage::disk('schedule_extractions')->allFiles());
        $this->assertGuest();
        $request = ExtractRequest::query()->sole();
        $this->assertSame('success', $request->status);
        $this->assertSame($extraction->user_id, $request->user_id);
    }

    public function test_event_types_limit_the_events(): void
    {
        $extraction = $this->extraction([self::DUTY, self::FLIGHT], ['event_types' => ['flight']]);

        $this->process($extraction);

        $this->assertSame(1, $extraction->refresh()->event_count);
        $this->assertSame(['flight'], array_column($this->events($extraction), 'type'));
    }

    public function test_flight_links_follow_the_owners_tracker_preference(): void
    {
        $extraction = $this->extraction([self::FLIGHT]);
        $extraction->user->update(['flight_tracker_preference' => 'flightradar24']);

        $this->process($extraction);

        $this->assertStringContainsString('flightradar24', $this->events($extraction->refresh())[0]['url']);
    }

    /**
     * @param  list<string|null>  $texts  The text of each file; null for an unreadable file.
     * @param  list<string>  $eventTypes
     */
    #[DataProvider('failedSchedules')]
    public function test_an_incomplete_schedule_fails_with_a_specific_code_and_no_events(array $texts, array $eventTypes, ScheduleExtractionError $error, ?int $position): void
    {
        $extraction = $this->extraction($texts, ['event_types' => $eventTypes]);

        $this->process($extraction);

        $extraction->refresh();
        $this->assertSame(ScheduleExtractionStatus::Failed, $extraction->status);
        $this->assertSame($error, $extraction->error_code);
        $this->assertSame($position, $extraction->error_file_position);
        $this->assertSame([], Storage::disk('schedule_extractions')->allFiles());
        $this->assertSame('failed', ExtractRequest::query()->sole()->status);
    }

    /** @return array<string, array{list<string|null>, list<string>, ScheduleExtractionError, int|null}> */
    public static function failedSchedules(): array
    {
        return [
            'single unreadable file' => [[null], [], ScheduleExtractionError::UnreadableFile, null],
            'single file without events' => [['Nothing here'], [], ScheduleExtractionError::NoEventsFound, null],
            'second image unreadable' => [[self::DUTY, null], [], ScheduleExtractionError::UnreadableFile, 2],
            'second image without events' => [[self::DUTY, 'Nothing here'], [], ScheduleExtractionError::NoEventsFound, 2],
            'every image unreadable' => [[null, null], [], ScheduleExtractionError::UnreadableFile, 1],
            'every image without events' => [['Nothing', 'Nothing'], [], ScheduleExtractionError::NoEventsFound, 1],
            'filter removes everything' => [[self::DUTY], ['flight'], ScheduleExtractionError::NoMatchingEvents, null],
        ];
    }

    public function test_a_pdf_over_the_page_limit_fails_before_it_is_parsed(): void
    {
        config(['schedule.api.max_pdf_pages' => 0]);
        $this->mock(ScheduleInputResolver::class)->shouldNotReceive('resolve');
        $extraction = ScheduleExtraction::factory()->create(['input_paths' => ['schedule/input-1.pdf']]);
        Storage::disk('schedule_extractions')->put('schedule/input-1.pdf', file_get_contents(base_path('tests/Fixtures/crew-bids/submitted-before.pdf')));

        $this->process($extraction);

        $this->assertSame(ScheduleExtractionError::PdfTooLong, $extraction->refresh()->error_code);
    }

    public function test_screenshot_text_is_never_cached(): void
    {
        $script = tempnam(sys_get_temp_dir(), 'tesseract-');
        file_put_contents($script, "#!/bin/sh\ncat <<'TEXT'\n".self::DUTY."\nTEXT\n");
        chmod($script, 0755);
        config(['services.ocr.tesseract_path' => $script]);
        $image = UploadedFile::fake()->image('input-1.png', 30, 20);
        $extraction = ScheduleExtraction::factory()->create(['input_paths' => ['schedule/input-1.png']]);
        Storage::disk('schedule_extractions')->put('schedule/input-1.png', $image->getContent());

        try {
            $this->process($extraction);
        } finally {
            unlink($script);
        }

        $this->assertSame(ScheduleExtractionStatus::Completed, $extraction->refresh()->status);
        $this->assertFalse(Cache::has('roster-source-resolver:ocr-text:psm6:'.hash('sha256', $image->getContent())));
    }

    public function test_a_transient_failure_is_retried_and_reported_once_attempts_run_out(): void
    {
        $extraction = $this->extraction([self::DUTY]);
        $this->mock(ScheduleEventSerializer::class)->shouldReceive('serialize')->andThrow(new RuntimeException('Disk unavailable'));

        try {
            $this->process($extraction);
            $this->fail('A transient failure must reach the queue.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Disk unavailable', $exception->getMessage());
        }

        $this->assertSame(ScheduleExtractionStatus::Pending, $extraction->refresh()->status);
        $this->assertCount(1, Storage::disk('schedule_extractions')->allFiles());

        (new ProcessScheduleExtraction($extraction->uuid))->failed($exception);

        $this->assertSame(ScheduleExtractionStatus::Failed, $extraction->refresh()->status);
        $this->assertSame(ScheduleExtractionError::ProcessingFailed, $extraction->error_code);
        $this->assertSame([], Storage::disk('schedule_extractions')->allFiles());
    }

    public function test_missing_ocr_software_is_retried_instead_of_blaming_the_file(): void
    {
        config(['services.ocr.tesseract_path' => '/missing/tesseract']);
        $extraction = ScheduleExtraction::factory()->create(['input_paths' => ['schedule/input-1.png']]);
        Storage::disk('schedule_extractions')->put('schedule/input-1.png', UploadedFile::fake()->image('a.png', 30, 20)->getContent());

        try {
            $this->process($extraction);
            $this->fail('An unavailable service must reach the queue.');
        } catch (ExtractSourceResolutionException $exception) {
            (new ProcessScheduleExtraction($extraction->uuid))->failed($exception);
        }

        $this->assertSame(ScheduleExtractionError::TemporarilyUnavailable, $extraction->refresh()->error_code);
    }

    public function test_a_duplicate_delivery_does_nothing_while_another_attempt_runs_or_after_it_ends(): void
    {
        $this->mock(ScheduleInputResolver::class)->shouldNotReceive('resolve');
        $running = ScheduleExtraction::factory()->processing()->create();
        $completed = ScheduleExtraction::factory()->completed()->create();

        $this->process($running);
        $this->process($completed);

        $this->assertSame(ScheduleExtractionStatus::Processing, $running->refresh()->status);
        $this->assertSame(ScheduleExtractionStatus::Completed, $completed->refresh()->status);
    }

    public function test_an_attempt_that_lost_its_claim_cannot_publish(): void
    {
        $extraction = $this->extraction([self::DUTY], afterResolve: function (ScheduleExtraction $extraction): void {
            ScheduleExtraction::query()->whereKey($extraction->id)->update(['attempt_token' => fake()->uuid()]);
        });

        $this->process($extraction);

        $this->assertSame(ScheduleExtractionStatus::Processing, $extraction->refresh()->status);
        $this->assertNull($extraction->events_path);
        $this->assertSame($extraction->input_paths, Storage::disk('schedule_extractions')->allFiles());
    }

    public function test_a_redelivered_job_takes_over_from_a_worker_that_died(): void
    {
        $extraction = $this->extraction([self::DUTY]);
        $extraction->update(['status' => ScheduleExtractionStatus::Processing, 'attempt_token' => fake()->uuid(), 'started_at' => now()->subSeconds(300)]);

        $this->process($extraction);

        $this->assertSame(ScheduleExtractionStatus::Completed, $extraction->refresh()->status);
    }

    /**
     * @param  list<string|null>  $texts
     * @param  array<string, mixed>  $attributes
     * @param  \Closure(ScheduleExtraction): void|null  $afterResolve
     */
    private function extraction(array $texts, array $attributes = [], ?\Closure $afterResolve = null): ScheduleExtraction
    {
        $paths = [];

        foreach (array_keys($texts) as $index) {
            $paths[] = $path = 'schedule/input-'.($index + 1).'.png';
            Storage::disk('schedule_extractions')->put($path, UploadedFile::fake()->image('a.png', 30, 20)->getContent());
        }

        $extraction = ScheduleExtraction::factory()->for(User::factory())->create([...$attributes, 'input_paths' => $paths]);
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock) use ($texts, $extraction, $afterResolve): void {
            $mock->shouldReceive('resolve')->andReturnUsing(function (UploadedFile $file) use ($texts, $extraction, $afterResolve): array {
                $this->assertSame($extraction->user_id, Auth::id());
                $text = $texts[(int) filter_var($file->getClientOriginalName(), FILTER_SANITIZE_NUMBER_INT) * -1 - 1];

                if ($text === null) {
                    throw ExtractSourceResolutionException::forFile('OCR did not find any text in that image.');
                }

                if ($afterResolve !== null) {
                    $afterResolve($extraction);
                }

                return ['source' => 'image', 'document_type' => null, 'file' => null, 'mime' => 'image/png', 'raw_text' => $text, 'meta' => null];
            });
        });

        return $extraction;
    }

    /** @return list<array<string, mixed>> */
    private function events(ScheduleExtraction $extraction): array
    {
        return Storage::disk('schedule_extractions')->json($extraction->events_path);
    }

    private function process(ScheduleExtraction $extraction): void
    {
        $this->app->call([new ProcessScheduleExtraction($extraction->uuid), 'handle']);
    }
}
