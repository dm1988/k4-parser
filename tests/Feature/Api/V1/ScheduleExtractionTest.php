<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use App\Jobs\ProcessScheduleExtraction;
use App\Models\ScheduleExtraction;
use App\Models\User;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\UsesScheduleApi;
use Tests\TestCase;

class ScheduleExtractionTest extends TestCase
{
    use RefreshDatabase, UsesScheduleApi;

    private const string KEY = 'E8A26BF0-891A-4638-892A-714CF5E282A1';

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableScheduleApi();
        Storage::fake('schedule_extractions');
        Queue::fake([ProcessScheduleExtraction::class]);
    }

    public function test_an_accepted_upload_returns_202_and_queues_its_stored_files_in_order(): void
    {
        $this->travelTo('2026-12-27 12:00:00');
        $user = User::factory()->create();
        $first = UploadedFile::fake()->image('secret-name.PNG', 30, 20);
        $second = UploadedFile::fake()->image('second.jpg', 40, 20);

        $response = $this->withDeviceToken($user)->submit([$first, $second], ['event_types' => ['flight', 'duty', 'flight']]);

        $extraction = $user->scheduleExtractions()->sole();
        $response->assertAccepted()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson(['data' => [
            'id' => $extraction->uuid,
            'status' => 'pending',
            'status_url' => "/api/v1/schedule-extractions/{$extraction->uuid}",
            'expires_at' => '2026-12-28T12:00:00Z',
        ]]);
        $this->assertSame(["{$extraction->uuid}/input-1.png", "{$extraction->uuid}/input-2.jpg"], $extraction->input_paths);
        $this->assertSame(['duty', 'flight'], $extraction->event_types);
        $this->assertSame($first->getContent(), Storage::disk('schedule_extractions')->get($extraction->input_paths[0]));
        $this->assertSame($second->getContent(), Storage::disk('schedule_extractions')->get($extraction->input_paths[1]));
        Queue::assertPushedOn('schedule-extractions', ProcessScheduleExtraction::class, fn (ProcessScheduleExtraction $job): bool => $job->extractionUuid === $extraction->uuid && $job->connection === 'schedule-extractions');
    }

    public function test_retrying_the_same_upload_returns_200_with_the_original_extraction(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('roster.png', 30, 20);
        $id = $this->withDeviceToken($user)->submit([$file], ['event_types' => ['flight', 'duty']])->json('data.id');
        ScheduleExtraction::query()->update(['status' => ScheduleExtractionStatus::Processing]);

        $this->submit([$file], ['event_types' => ['duty', 'flight']], strtolower(self::KEY))
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.status', 'processing');

        $this->assertDatabaseCount('schedule_extractions', 1);
        $this->assertSame([$id], Storage::disk('schedule_extractions')->directories());
        Queue::assertPushedTimes(ProcessScheduleExtraction::class, 1);
    }

    public function test_reusing_a_key_for_a_different_upload_returns_409(): void
    {
        $this->withDeviceToken(User::factory()->create());
        $file = UploadedFile::fake()->image('roster.png', 30, 20);
        $this->submit([$file])->assertAccepted();

        $this->submit([UploadedFile::fake()->image('roster.png', 31, 20)])->assertConflict()->assertJsonPath('error.code', 'idempotency_key_reused');
        $this->submit([$file], ['event_types' => ['flight']])->assertConflict();

        $this->assertDatabaseCount('schedule_extractions', 1);
    }

    public function test_a_concurrent_submission_that_wins_the_race_is_returned_without_leaving_files(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('roster.png', 30, 20);
        $fingerprint = hash('sha256', json_encode(['files' => [hash('sha256', $file->getContent())], 'event_types' => []]));
        $this->withDeviceToken($user);
        Event::listen(TransactionBeginning::class, function () use ($user, $fingerprint): void {
            ScheduleExtraction::factory()->for($user)->create(['idempotency_key' => strtolower(self::KEY), 'payload_fingerprint' => $fingerprint]);
        });

        $this->submit([$file])->assertOk()->assertJsonPath('data.id', ScheduleExtraction::query()->sole()->uuid);

        $this->assertSame([], Storage::disk('schedule_extractions')->directories());
        Queue::assertNotPushed(ProcessScheduleExtraction::class);
    }

    public function test_two_users_can_use_the_same_key_and_an_expired_key_can_be_used_again(): void
    {
        $file = UploadedFile::fake()->image('roster.png', 30, 20);
        $user = User::factory()->create();
        $expired = ScheduleExtraction::factory()->expired()->for($user)->create(['idempotency_key' => strtolower(self::KEY)]);
        Storage::disk('schedule_extractions')->put("{$expired->uuid}/events.json", 'old');

        $this->withDeviceToken($user)->submit([$file])->assertAccepted();
        $this->withDeviceToken(User::factory()->create())->submit([$file])->assertAccepted();

        $this->assertModelMissing($expired);
        Storage::disk('schedule_extractions')->assertMissing("{$expired->uuid}/events.json");
        $this->assertDatabaseCount('schedule_extractions', 2);
    }

    public function test_an_upload_beyond_the_active_limit_returns_429_and_keeps_no_files(): void
    {
        config(['schedule.api.max_active' => 1]);
        $user = User::factory()->create();
        ScheduleExtraction::factory()->processing()->for($user)->create();
        ScheduleExtraction::factory()->completed()->for($user)->create();

        $this->withDeviceToken($user)->submit([UploadedFile::fake()->image('roster.png', 30, 20)])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After', '15')
            ->assertJsonPath('error.code', 'too_many_active_extractions');

        $this->assertSame([], Storage::disk('schedule_extractions')->directories());
    }

    public function test_a_queue_outage_still_accepts_the_upload(): void
    {
        Exceptions::fake();
        Queue::shouldReceive('connection')->andThrow(new RuntimeException('Queue unavailable'));

        $this->withDeviceToken(User::factory()->create())->submit([UploadedFile::fake()->image('roster.png', 30, 20)])->assertAccepted();

        $this->assertSame(ScheduleExtractionStatus::Pending, ScheduleExtraction::query()->sole()->status);
        Exceptions::assertReported(RuntimeException::class);
    }

    /** @param \Closure(): list<UploadedFile> $files */
    #[DataProvider('invalidUploads')]
    public function test_an_invalid_upload_returns_422(\Closure $files, string $field, string $message): void
    {
        config(['schedule.api.max_image_pixels' => 10_000]);

        $response = $this->withDeviceToken(User::factory()->create())->submit($files())
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.message', $message);

        $this->assertSame([$field => [$message]], $response->json('error.details'));
        $this->assertDatabaseEmpty('schedule_extractions');
    }

    /** @return array<string, array{\Closure(): list<UploadedFile>, string, string}> */
    public static function invalidUploads(): array
    {
        $mismatch = 'Upload a PDF, JPEG, PNG, or WebP file whose extension matches its contents.';

        return [
            'no files' => [fn (): array => [], 'files', 'Upload one PDF or at least one screenshot.'],
            'six images' => [fn (): array => array_fill(0, 6, UploadedFile::fake()->image('a.png', 5, 5)), 'files', 'Upload no more than 5 screenshots.'],
            'PDF with an image' => [fn (): array => [UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'), UploadedFile::fake()->image('a.png', 5, 5)], 'files', 'A PDF must be uploaded by itself.'],
            'unsupported type' => [fn (): array => [UploadedFile::fake()->create('a.heic', 1, 'image/heic')], 'files.0', $mismatch],
            'extension that hides another type' => [fn (): array => [UploadedFile::fake()->create('a.png', 1, 'image/jpeg')], 'files.0', $mismatch],
            'undecodable image' => [fn (): array => [UploadedFile::fake()->create('a.png', 1, 'image/png')], 'files.0', 'This image could not be read.'],
            'too many pixels' => [fn (): array => [UploadedFile::fake()->image('a.png', 101, 100)], 'files.0', 'This image has too many pixels. Upload a smaller screenshot.'],
        ];
    }

    public function test_an_unknown_event_type_or_a_malformed_key_returns_422(): void
    {
        $this->withDeviceToken(User::factory()->create());
        $file = UploadedFile::fake()->image('roster.png', 30, 20);

        $this->submit([$file], ['event_types' => ['layover']])->assertUnprocessable()->assertJsonPath('error.details', ['event_types.0' => ['The selected event type is invalid.']]);
        $this->submit([$file], key: 'not-a-uuid')->assertUnprocessable()->assertJsonPath('error.details.idempotency_key.0', 'The Idempotency-Key header must be a UUID.');
    }

    public function test_an_oversized_file_or_request_returns_413(): void
    {
        $this->withDeviceToken(User::factory()->create());

        $this->submit([UploadedFile::fake()->create('a.pdf', 12289, 'application/pdf')])->assertStatus(413)->assertJsonPath('error.code', 'file_too_large');
        $this->submit([UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')], server: ['CONTENT_LENGTH' => 18 * 1024 * 1024 + 1])
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'payload_too_large');

        $this->assertDatabaseEmpty('schedule_extractions');
    }

    public function test_a_completed_extraction_returns_its_event_count_and_events(): void
    {
        $user = User::factory()->create();
        $extraction = ScheduleExtraction::factory()->completed()->for($user)->create(['event_count' => 7]);
        Storage::disk('schedule_extractions')->put($extraction->events_path, '[{"title":"CKS 240 LAX-AUS"}]');
        $this->withDeviceToken($user);

        $eventsUrl = $this->getJson('/api/v1/schedule-extractions/'.strtoupper($extraction->uuid))
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.event_count', 7)
            ->json('data.events_url');

        $this->getJson($eventsUrl)
            ->assertOk()
            ->assertExactJson(['data' => [['title' => 'CKS 240 LAX-AUS']]])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_a_failed_extraction_returns_200_with_its_error_and_409_for_its_events(): void
    {
        $user = User::factory()->create();
        $extraction = ScheduleExtraction::factory()->failed(ScheduleExtractionError::UnreadableFile, 2)->for($user)->create();
        $this->withDeviceToken($user);

        $this->getJson("/api/v1/schedule-extractions/{$extraction->uuid}")->assertOk()->assertJsonPath('data.error', [
            'code' => 'unreadable_file',
            'message' => 'File 2 could not be read. Replace it with a clearer copy and try again.',
            'file_position' => 2,
        ]);
        $this->getJson("/api/v1/schedule-extractions/{$extraction->uuid}/events")->assertConflict()->assertJsonPath('error.code', 'events_not_available');
    }

    public function test_another_users_or_an_expired_extraction_returns_404(): void
    {
        $user = User::factory()->create();
        $foreign = ScheduleExtraction::factory()->completed()->create();
        $expired = ScheduleExtraction::factory()->completed()->expired()->for($user)->create();
        $this->withDeviceToken($user);

        foreach ([$foreign, $expired] as $extraction) {
            Storage::disk('schedule_extractions')->put($extraction->events_path, 'private');
            $this->getJson("/api/v1/schedule-extractions/{$extraction->uuid}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
            $this->getJson("/api/v1/schedule-extractions/{$extraction->uuid}/events")->assertNotFound();
        }
    }

    public function test_requests_without_a_token_return_401_even_without_a_json_accept_header(): void
    {
        $this->post('/api/v1/schedule-extractions')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->get('/api/v1/schedule-extractions/'.ScheduleExtraction::factory()->create()->uuid)->assertUnauthorized();
    }

    public function test_deleting_an_account_removes_its_stored_events(): void
    {
        $extraction = ScheduleExtraction::factory()->completed()->create();
        Storage::disk('schedule_extractions')->put($extraction->events_path, 'private');

        $extraction->user->delete();

        $this->assertModelMissing($extraction);
        Storage::disk('schedule_extractions')->assertMissing($extraction->events_path);
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $server
     */
    private function submit(array $files, array $fields = [], string $key = self::KEY, array $server = []): TestResponse
    {
        return $this->withServerVariables($server)
            ->post('/api/v1/schedule-extractions', [...$fields, 'files' => $files], ['Idempotency-Key' => $key]);
    }
}
