<?php

namespace Tests\Feature\Livewire;

use App\Actions\ShouldPromptForCoffee;
use App\DTOs\AirportResolution;
use App\DTOs\ExtractedResultData;
use App\Exceptions\ExtractSourceResolutionException;
use App\Livewire\ScheduleExtractor;
use App\Models\ExtractRequest;
use App\Models\User;
use App\Services\Clients\AirportLookupClient;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\Schedule\Extractor\ScheduleFormatParser;
use App\Services\Schedule\JcaScheduleProcessor;
use App\Services\Schedule\ScheduleInputResolver;
use App\Services\Schedule\Validity\ScheduleValidityEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class ScheduleExtractorTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_starts_on_the_upload_view_without_a_cached_result(): void
    {
        config()->set('mail.admin_address', 'bugs@example.test');

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->assertSet('view', 'upload')
            ->assertSet('parseKey', null)
            ->assertSeeHtml('wire:key="schedule-extractor-upload"')
            ->assertSee('Schedule Extractor')
            ->assertSee('Drop your schedule here')
            ->assertSee('System online: Ready to process')
            ->assertDontSee('bugs@example.test')
            ->assertSee('Flights only')
            ->assertDontSee('Extracted Schedule');

        $this->assertNull($component->viewData('viewModel'));
    }

    public function test_upload_dropzone_displays_the_selected_file_name_size_and_ready_action(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->assertSee('Drop your schedule here')
            ->assertSee('Select up to 5 images, or one PDF. Click to browse your files.')
            ->assertSeeHtml('wire:target="extractRoster"');

        $this->assertExtractButtonDisabled($component->html());

        $component
            ->set('files', [UploadedFile::fake()->create('published-roster.pdf', 512, 'application/pdf')])
            ->assertSee('published-roster.pdf')
            ->assertSee('512 KB')
            ->assertSee('Click to change')
            ->assertSee('Files ready to extract')
            ->assertSee('Extract Schedule');

        $this->assertExtractButtonEnabled($component->html());
    }

    public function test_selected_uploads_can_be_removed_individually(): void
    {
        $this->mockResolvedSource('image/png', 'Remaining image OCR');
        $this->mockParsedEvents([$this->event('Remaining duty')]);

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [
                UploadedFile::fake()->image('first-page.png', 300, 200),
                UploadedFile::fake()->image('second-page.png', 300, 200),
            ])
            ->assertSee('Remove first-page.png')
            ->assertSee('Remove second-page.png');

        $firstUpload = $component->get('files')[0];

        $this->assertInstanceOf(TemporaryUploadedFile::class, $firstUpload);

        $component
            ->call('_removeUpload', 'files', $firstUpload->getFilename())
            ->assertCount('files', 1)
            ->assertDontSee('first-page.png')
            ->assertDontSee('Remove first-page.png')
            ->assertSee('second-page.png')
            ->assertSee('Remove second-page.png');

        $this->assertSame(0, ExtractRequest::query()->count());

        $component->call('extractRoster')->assertHasNoErrors();

        $this->assertSame(1, ExtractRequest::query()->sole()->uploaded_file_count);
    }

    private function assertExtractButtonDisabled(string $html): void
    {
        $button = $this->extractButtonHtml($html);

        $this->assertMatchesRegularExpression('/\sdisabled(?:\s|>)/', $button);
    }

    private function assertExtractButtonEnabled(string $html): void
    {
        $button = $this->extractButtonHtml($html);

        $this->assertDoesNotMatchRegularExpression('/\sdisabled(?:\s|>)/', $button);
    }

    private function extractButtonHtml(string $html): string
    {
        $matched = preg_match('/<button\b[^>]*\bid="extractBtn"[^>]*>/s', $html, $matches);

        $this->assertSame(1, $matched);

        return $matches[0];
    }

    public function test_the_view_state_cannot_be_changed_by_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->expectExceptionMessage('Cannot update locked property: [view]');

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('view', 'tampered');
    }

    public function test_it_restores_the_latest_cached_result_on_mount(): void
    {
        $result = $this->cacheResult('01JCACHEDPARSEKEYABC12', 'Cached duty');

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->assertSet('view', 'results')
            ->assertSet('parseKey', $result->parseKey)
            ->assertSeeHtml('wire:key="schedule-extractor-results-'.$result->parseKey.'"')
            ->assertSee('Extracted Schedule')
            ->assertSee('Cached duty')
            ->assertSee('Duty and rest were not checked for this result.')
            ->assertSee('Extract another roster')
            ->assertNotDispatched('open-modal');

        $this->assertSame(0, ExtractRequest::query()->count());
    }

    public function test_it_falls_back_to_the_latest_result_when_the_component_parse_key_is_stale(): void
    {
        $staleResult = $this->cacheResult('01JSTALEPARSEKEYABC123', 'Stale duty');
        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->assertSet('parseKey', $staleResult->parseKey)
            ->assertSee('Stale duty');

        $namespace = session('parsed_results_namespace');
        $this->assertIsString($namespace);

        Cache::memo()->forget("sessions:{$namespace}:parsed_results:{$staleResult->parseKey}");
        Cache::memo()->forget("parsed_results:{$staleResult->parseKey}");

        $latestResult = $this->cacheResult('01JLATESTPARSEKEYABC12', 'Latest duty');

        $component
            ->refresh()
            ->assertSet('parseKey', $staleResult->parseKey)
            ->assertSee('Latest duty')
            ->assertDontSee('Stale duty');

        $this->assertSame($latestResult->parseKey, app(EngineResultCache::class)->latest()?->parseKey);
    }

    public function test_it_uses_the_shared_roster_validation_rules_and_messages(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertHasErrors([
                'files' => 'required_without',
                'text' => 'required_without',
            ])
            ->assertSee('Please provide either roster text or one or more uploaded files.')
            ->set('text', 'Roster text')
            ->set('eventTypes', ['not-a-real-type'])
            ->call('extractRoster')
            ->assertHasErrors(['eventTypes.0' => 'in'])
            ->assertSee('The selected event type is invalid.');

        $this->assertSame(0, ExtractRequest::query()->count());
    }

    public function test_it_rejects_an_unsupported_upload(): void
    {
        config()->set('mail.admin_address', 'bugs@example.test');

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [UploadedFile::fake()->create('roster.csv', 10, 'text/csv')])
            ->call('extractRoster')
            ->assertHasErrors(['files.0' => 'mimes'])
            ->assertSeeHtml('mailto:bugs@example.test?subject=Upload%20bug%20report')
            ->assertSet('view', 'upload');

        $this->assertSame(0, ExtractRequest::query()->count());
    }

    public function test_source_validation_errors_clear_when_the_corresponding_input_changes(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertHasErrors(['files', 'text'])
            ->set('text', 'Roster text')
            ->assertHasNoErrors('text')
            ->assertHasErrors('files');

        $component
            ->set('text', '')
            ->set('files', [UploadedFile::fake()->create('roster.pdf', 120, 'application/pdf')])
            ->assertHasNoErrors('files');
    }

    public function test_source_type_resolution_rejects_a_validated_upload_with_an_unknown_mime_type(): void
    {
        $file = new class(__FILE__, 'roster.pdf', 'application/pdf', null, true) extends UploadedFile
        {
            public function getMimeType(): ?string
            {
                return null;
            }
        };
        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->instance();
        $method = new ReflectionMethod($component, 'resolveSourceType');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Validated upload has an unsupported MIME type.');

        $method->invoke($component, [$file]);
    }

    public function test_it_parses_pasted_roster_text_without_a_redirect(): void
    {
        $this->mockResolvedSource(null, 'Roster text');
        $this->mockParsedEvents([$this->event('Pasted text duty')]);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('text', 'Roster text')
            ->set('eventTypes', [2 => 'duty', 7 => 'flight'])
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSet('view', 'results')
            ->assertSet('eventTypes', ['duty', 'flight'])
            ->assertSee('Pasted text duty')
            ->assertSee('Download all (.ics)');

        $latest = app(EngineResultCache::class)->latest();
        $this->assertNotNull($latest);
        $this->assertSame(['duty', 'flight'], $latest->filters);
        $this->assertSame(0, ExtractRequest::query()->sole()->uploaded_file_count);
    }

    public function test_eligible_successful_non_empty_extraction_dispatches_the_coffee_modal(): void
    {
        $user = User::factory()->create();
        $this->mockResolvedSource(null, 'Roster text');
        $this->mockParsedEvents([$this->event('Prompting duty')]);
        $this->mock(ShouldPromptForCoffee::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('handle')
                ->once()
                ->withArgs(fn (User $candidate): bool => $candidate->is($user))
                ->andReturnTrue();
        });

        Livewire::actingAs($user)
            ->test(ScheduleExtractor::class)
            ->set('text', 'Roster text')
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertDispatched('open-modal', name: 'buy-me-a-coffee');
    }

    public function test_it_parses_a_pdf_temporary_upload_with_a_local_real_path(): void
    {
        $this->mockResolvedSource('application/pdf', 'PDF extracted text');
        $this->mockParsedEvents([$this->event('PDF duty')]);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [UploadedFile::fake()->create('roster.pdf', 120, 'application/pdf')])
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSet('view', 'results')
            ->assertSet('files', [])
            ->assertSee('PDF duty');

        $this->assertSame(1, ExtractRequest::query()->sole()->uploaded_file_count);
    }

    public function test_it_parses_an_image_temporary_upload(): void
    {
        $this->mockResolvedSource('image/png', 'Image OCR text');
        $this->mockParsedEvents([$this->event('Image duty')]);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [UploadedFile::fake()->image('roster.png', 300, 200)])
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSet('view', 'results')
            ->assertSee('Image duty');

        $this->assertSame(1, ExtractRequest::query()->sole()->uploaded_file_count);
    }

    public function test_it_extracts_the_supplied_deadhead_screenshot_as_a_route_instead_of_a_layover(): void
    {
        $path = storage_path('app/private/schedules/IMG_0532.jpeg');

        if (! is_file($path)) {
            $this->markTestSkipped('The private deadhead screenshot is unavailable.');
        }

        $this->travelTo('2026-11-19 12:00:00');
        $this->mock(AirportLookupClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolveByCodes')->with(['NGO', 'CVG'])->once()->andReturn([
                'NGO' => AirportResolution::missing('NGO'),
                'CVG' => AirportResolution::missing('CVG'),
            ]);
        });
        $file = UploadedFile::fake()->createWithContent('deadhead.jpeg', file_get_contents($path));

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [$file])
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results')
            ->assertDontSee('Layover NGO');

        $parsed = app(EngineResultCache::class)->latest()->parsed;
        $this->assertCount(1, $parsed['calendar_events']);
        $event = $parsed['calendar_events'][0];
        $this->assertSame('duty', $event['type']);
        $this->assertSame('deadhead', $event['metadata']['duty_type']);
        $this->assertSame('NGO', $event['metadata']['origin']);
        $this->assertSame('CVG', $event['metadata']['destination']);
        $this->assertSame('DH', $event['metadata']['position']);
        $this->assertSame('N779CK', $event['metadata']['tail_number']);
        $this->assertSame('2026-11-27T18:45:00+00:00', $event['start']);
        $this->assertSame('2026-11-28T07:15:00+00:00', $event['end']);
        $this->assertArrayNotHasKey('hotel', $event['metadata']);
    }

    public function test_it_merges_deduplicates_and_sorts_multiple_image_results(): void
    {
        $files = [
            UploadedFile::fake()->image('second-page.png', 300, 200),
            UploadedFile::fake()->image('first-page.png', 300, 200),
        ];
        $laterEvent = $this->event('Later duty', '2026-06-14T14:00:00+00:00');
        $earlierEvent = $this->event('Earlier duty', '2026-06-13T14:00:00+00:00');

        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')
                ->twice()
                ->andReturn(
                    $this->resolvedImageSource('Second page OCR'),
                    $this->resolvedImageSource('First page OCR'),
                );
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock) use ($earlierEvent, $laterEvent): void {
            $mock->shouldReceive('parse')
                ->twice()
                ->andReturn(
                    ['trip' => [], 'calendar_events' => [$laterEvent]],
                    ['trip' => [], 'calendar_events' => [$earlierEvent, $laterEvent]],
                );
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results')
            ->assertSeeInOrder(['Earlier duty', 'Later duty']);

        $events = app(EngineResultCache::class)->latest()?->parsed['calendar_events'] ?? [];

        $this->assertCount(2, $events);
        $this->assertSame(['Earlier duty', 'Later duty'], array_map(
            static fn (mixed $event): string => (string) data_get($event, 'title'),
            $events,
        ));
        $this->assertSame(2, ExtractRequest::query()->sole()->uploaded_file_count);
    }

    #[DataProvider('uploadOrders')]
    public function test_it_merges_overlapping_flights_and_preserves_their_source_evidence(bool $reverse): void
    {
        $flight = $this->flightObservation();
        $secondObservation = array_reverse($flight, true);
        $secondObservation['metadata'] = [
            'tail_number' => 'N772CK',
            'destination' => 'HKG',
            'raw_lines' => ['Second screenshot evidence'],
            'origin' => 'ICN',
            'flight_number' => 'CKS 240',
        ];
        $unrelatedFlight = $flight;
        $unrelatedFlight['title'] = 'CKS 241 ICN-HKG';
        $unrelatedFlight['metadata']['flight_number'] = 'CKS 241';
        $otherLeg = $flight;
        $otherLeg['title'] = 'CKS 240 HKG-ANC';
        $otherLeg['start'] = '2026-06-16T07:00:00+00:00';
        $otherLeg['end'] = '2026-06-16T15:00:00+00:00';
        $otherLeg['metadata']['origin'] = 'HKG';
        $otherLeg['metadata']['destination'] = 'ANC';
        $files = $this->mockImageResults([
            'first.png' => ['trip' => ['trip_number' => '13131'], 'calendar_events' => [$flight, $unrelatedFlight]],
            'second.png' => ['trip' => ['trip_number' => '13131', 'annotations' => ['Second page note']], 'calendar_events' => [$secondObservation, $otherLeg]],
        ], $reverse);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results')
            ->assertDontSee('Conflicting UTC times or route');

        $parsed = app(EngineResultCache::class)->latest()->parsed;
        $this->assertCount(3, $parsed['calendar_events']);
        $merged = $parsed['calendar_events'][0];
        $this->assertSame('CKS 240 ICN-HKG', $merged['title']);
        $this->assertSame('N772CK', $merged['metadata']['tail_number']);
        $this->assertSame(['First screenshot evidence', 'Second screenshot evidence'], $merged['metadata']['raw_lines']);
        $this->assertCount(2, $merged['metadata']['source_observations']);
        $this->assertSame(['Second page note'], $parsed['trip']['annotations']);
        $this->assertSame([], $parsed['merge_conflicts']);
        $this->assertCount(2, $parsed['sources']);
        $this->assertEqualsCanonicalizing(['first.png', 'second.png'], array_column($parsed['sources'], 'filename'));
    }

    #[DataProvider('uploadOrders')]
    public function test_it_keeps_conflicting_flight_observations_and_warns_the_user(bool $reverse): void
    {
        $first = $this->flightObservation();
        $second = $first;
        $second['end'] = '2026-06-16T04:45:00+00:00';
        $second['metadata']['destination'] = 'ANC';
        $second['title'] = 'CKS 240 ICN-ANC <script>alert("source")</script>';
        $files = $this->mockImageResults([
            'first.png' => ['trip' => ['trip_number' => '13131'], 'calendar_events' => [$first]],
            'second.png' => ['trip' => ['trip_number' => '14141'], 'calendar_events' => [$second]],
        ], $reverse);

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results')
            ->assertSee('Conflicting UTC times or route')
            ->assertSee('Both versions are kept')
            ->assertSee('Source schedules contain conflicting summary information')
            ->assertSee('CKS 240 ICN-ANC <script>alert("source")</script>')
            ->assertDontSeeHtml('<script>alert("source")</script>');

        $parsed = app(EngineResultCache::class)->latest()->parsed;
        $this->assertCount(2, $parsed['calendar_events']);
        $this->assertNull($parsed['trip']['trip_number']);
        $this->assertCount(2, $parsed['merge_conflicts']);
        $this->assertEqualsCanonicalizing(['HKG', 'ANC'], array_column(array_column($parsed['calendar_events'], 'metadata'), 'destination'));
        $this->assertEqualsCanonicalizing(['2026-06-16T03:45:00+00:00', '2026-06-16T04:45:00+00:00'], array_column($parsed['calendar_events'], 'end'));

        $component->refresh()->assertSee('Conflicting UTC times or route');
    }

    /** @return array<string, array{bool}> */
    public static function uploadOrders(): array
    {
        return ['original order' => [false], 'reversed order' => [true]];
    }

    /** @return array<string, mixed> */
    private function flightObservation(): array
    {
        return [
            'title' => 'CKS 240 ICN-HKG',
            'type' => 'flight',
            'start' => '2026-06-15T23:45:00+00:00',
            'end' => '2026-06-16T03:45:00+00:00',
            'timezone' => 'UTC',
            'metadata' => [
                'flight_number' => 'CKS 240',
                'origin' => 'ICN',
                'destination' => 'HKG',
                'raw_lines' => ['First screenshot evidence'],
            ],
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $results
     * @return list<UploadedFile>
     */
    private function mockImageResults(array $results, bool $reverse): array
    {
        $this->mock(AirportLookupClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolveByCodes')
                ->andReturnUsing(static fn (array $codes): array => array_combine(
                    $codes,
                    array_map(AirportResolution::missing(...), $codes),
                ));
        });
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock) use ($results): void {
            $mock->shouldReceive('resolve')->times(count($results))
                ->andReturnUsing(fn (UploadedFile $file): array => $this->resolvedImageSource($file->getClientOriginalName()));
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock) use ($results): void {
            $mock->shouldReceive('parse')->times(count($results))
                ->andReturnUsing(fn (string $text): array => $results[$text]);
        });
        $names = array_keys($reverse ? array_reverse($results, true) : $results);

        return array_map(static fn (string $name): UploadedFile => UploadedFile::fake()->image($name, 300, 200), $names);
    }

    public function test_it_shows_successful_results_and_a_modal_for_images_that_failed_extraction(): void
    {
        config()->set('mail.admin_address', 'bugs@example.test');
        Exceptions::fake();

        $privatePath = '/srv/private/rosters/source.png';
        $documentFragment = 'Private crew roster fragment';
        $retryMessage = 'The uploaded schedule could not be processed. Try uploading it again or paste the schedule text.';
        $noTextMessage = 'OCR did not find any text in that image. Try a clearer screenshot or paste the text manually.';

        $files = [
            UploadedFile::fake()->image('parse-failure.png', 300, 200),
            UploadedFile::fake()->image('successful-page.png', 300, 200),
            UploadedFile::fake()->image('ocr-failure.png', 300, 200),
            UploadedFile::fake()->image('empty-image.png', 300, 200),
        ];

        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock) use ($privatePath, $noTextMessage): void {
            $mock->shouldReceive('resolve')
                ->times(4)
                ->andReturnUsing(function (UploadedFile $file, ?string $text) use ($privatePath, $noTextMessage): array {
                    $this->assertNull($text);

                    return match ($file->getClientOriginalName()) {
                        'parse-failure.png' => $this->resolvedImageSource('Invalid parser text'),
                        'successful-page.png' => $this->resolvedImageSource('Successful OCR text'),
                        'ocr-failure.png' => throw new RuntimeException($privatePath),
                        'empty-image.png' => throw ExtractSourceResolutionException::forFile($noTextMessage),
                        default => throw new LogicException('Unexpected schedule fixture.'),
                    };
                });
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock) use ($documentFragment): void {
            $mock->shouldReceive('parse')
                ->twice()
                ->andReturnUsing(fn (string $text, ?string $documentType): array => match ($text) {
                    'Invalid parser text' => throw new RuntimeException($documentFragment),
                    'Successful OCR text' => [
                        'trip' => [],
                        'calendar_events' => [$this->event('Recovered duty')],
                    ],
                    default => throw new LogicException('Unexpected schedule text.'),
                });
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results')
            ->assertSnapshotSetStrict('failedFiles', [
                ['filename' => 'parse-failure.png', 'error' => $retryMessage],
                ['filename' => 'ocr-failure.png', 'error' => $retryMessage],
                ['filename' => 'empty-image.png', 'error' => $noTextMessage],
            ])
            ->assertSee('Recovered duty')
            ->assertSee('Some files could not be extracted')
            ->assertSee('parse-failure.png')
            ->assertSee('ocr-failure.png')
            ->assertSee('empty-image.png')
            ->assertSee($retryMessage)
            ->assertSee($noTextMessage)
            ->assertDontSee([$privatePath, $documentFragment])
            ->assertSeeHtml('mailto:bugs@example.test?subject=Upload%20bug%20report')
            ->assertSee('View extracted results')
            ->assertDispatched('open-modal', name: 'schedule-extraction-errors')
            ->assertNotDispatched('open-modal', name: 'buy-me-a-coffee');

        $events = app(EngineResultCache::class)->latest()?->parsed['calendar_events'] ?? [];

        $this->assertCount(1, $events);
        $this->assertSame('Recovered duty', data_get($events, '0.title'));
        $sources = app(EngineResultCache::class)->latest()->parsed['sources'];
        $this->assertSame('successful-page.png', $sources[0]['filename']);
        $this->assertSame(2, $sources[0]['position']);
        $request = ExtractRequest::query()->sole();
        $this->assertSame(4, $request->uploaded_file_count);
        $this->assertSame('partial_success', $request->status);
        $this->assertSame(3, $request->failed_file_count);
        $this->assertSame(1, $request->detected_event_count);
        $this->assertNull($request->error_code);
        $this->assertStringNotContainsString($documentFragment, $request->toJson());
        $this->assertStringNotContainsString('parse-failure.png', $request->toJson());
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === $documentFragment);
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === $privatePath);
        Exceptions::assertReportedCount(2);
    }

    public function test_it_lists_an_image_with_no_events_as_failed_when_another_image_succeeds(): void
    {
        $files = [
            UploadedFile::fake()->image('invalid-image.jpeg', 300, 200),
            UploadedFile::fake()->image('valid-image.jpeg', 300, 200),
        ];

        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')
                ->twice()
                ->andReturn(
                    $this->resolvedImageSource('Unreadable schedule OCR'),
                    $this->resolvedImageSource('Valid schedule OCR'),
                );
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock): void {
            $mock->shouldReceive('parse')
                ->twice()
                ->andReturn(
                    ['trip' => [], 'calendar_events' => []],
                    ['trip' => [], 'calendar_events' => [$this->event('Valid recovered duty')]],
                );
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results')
            ->assertSet('failedFiles', [[
                'filename' => 'invalid-image.jpeg',
                'error' => 'No calendar events were found in this image.',
            ]])
            ->assertSee('Valid recovered duty')
            ->assertSee('invalid-image.jpeg')
            ->assertSee('No calendar events were found in this image.')
            ->assertDispatched('open-modal', name: 'schedule-extraction-errors');

        $request = ExtractRequest::query()->sole();
        $this->assertSame(2, $request->uploaded_file_count);
        $this->assertSame(1, $request->failed_file_count);
        $this->assertSame('partial_success', $request->status);
    }

    public function test_multiple_images_stay_on_upload_when_every_image_fails_extraction(): void
    {
        $files = [
            UploadedFile::fake()->image('ocr-failure.png', 300, 200),
            UploadedFile::fake()->image('parse-failure.png', 300, 200),
        ];

        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')
                ->twice()
                ->andReturnUsing(fn (UploadedFile $file): array => match ($file->getClientOriginalName()) {
                    'ocr-failure.png' => throw new RuntimeException('OCR could not read this image.'),
                    'parse-failure.png' => $this->resolvedImageSource('Invalid parser text'),
                    default => throw new LogicException('Unexpected schedule fixture.'),
                });
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock): void {
            $mock->shouldReceive('parse')
                ->once()
                ->andThrow(new RuntimeException('The schedule format was not recognized.'));
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertSet('view', 'upload')
            ->assertSet('failedFiles', [])
            ->assertHasErrors(['files'])
            ->assertSee('The uploaded schedule could not be processed. Try uploading it again or paste the schedule text.')
            ->assertDontSee(['OCR could not read this image.', 'The schedule format was not recognized.'])
            ->assertNotDispatched('open-modal', name: 'schedule-extraction-errors');

        $this->assertNull(app(EngineResultCache::class)->latest());
        $request = ExtractRequest::query()->sole();
        $this->assertSame(2, $request->uploaded_file_count);
        $this->assertSame('failed', $request->status);
        $this->assertSame(2, $request->failed_file_count);
        $this->assertSame(0, $request->detected_event_count);
    }

    public function test_multiple_images_without_any_events_are_recorded_as_failed(): void
    {
        $files = [
            UploadedFile::fake()->image('ocr-failure.png'),
            UploadedFile::fake()->image('no-events.png'),
        ];

        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->once()->andThrow(new RuntimeException('OCR failed'));
            $mock->shouldReceive('resolve')->once()->andReturn($this->resolvedImageSource('Schedule text without events'));
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock): void {
            $mock->shouldReceive('parse')->once()->andReturn(['trip' => [], 'calendar_events' => []]);
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertSet('view', 'upload')
            ->assertHasErrors(['files'])
            ->assertNotDispatched('open-modal', name: 'schedule-extraction-errors');

        $this->assertNull(app(EngineResultCache::class)->latest());
        $request = ExtractRequest::query()->sole();
        $this->assertSame('failed', $request->status);
        $this->assertSame(2, $request->failed_file_count);
        $this->assertSame(0, $request->detected_event_count);
    }

    public function test_source_resolution_failure_stays_on_upload_and_preserves_the_previous_result(): void
    {
        $previous = $this->cacheResult('01JPREVIOUSPARSEKEY1234', 'Previous duty');

        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')
                ->once()
                ->andThrow(new RuntimeException('Parser unavailable'));
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractAnotherRoster')
            ->set('text', 'Roster text')
            ->call('extractRoster')
            ->assertSet('view', 'upload')
            ->assertSet('parseKey', $previous->parseKey)
            ->assertHasErrors(['files'])
            ->assertSee('The pasted schedule could not be read. Try pasting it again or upload the schedule.')
            ->assertDontSee('Parser unavailable');

        $latest = app(EngineResultCache::class)->latest();
        $this->assertNotNull($latest);
        $this->assertSame($previous->parseKey, $latest->parseKey);
    }

    public function test_source_resolution_errors_support_multiple_messages_and_livewire_field_names(): void
    {
        $this->mock(JcaScheduleProcessor::class, function (MockInterface $mock): void {
            $mock->shouldReceive('extractRoster')
                ->once()
                ->andThrow(new ExtractSourceResolutionException('Source resolution failed.', [
                    'file' => [
                        'The PDF could not be read.',
                        'The PDF appears damaged.',
                    ],
                    'event_types.0' => ['The selected event type is unavailable.'],
                ]));
        });

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('text', 'Roster text')
            ->call('extractRoster')
            ->assertSet('view', 'upload')
            ->assertHasErrors(['files', 'eventTypes.0'])
            ->assertSee('The selected event type is unavailable.');

        $this->assertSame([
            'The PDF could not be read.',
            'The PDF appears damaged.',
        ], $component->instance()->getErrorBag()->get('files'));
    }

    public function test_extract_another_roster_resets_form_state_without_clearing_cache_or_filters(): void
    {
        $previous = $this->cacheResult('01JPREVIOUSPARSEKEY1234', 'Previous duty', ['flight']);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertHasErrors(['files', 'text'])
            ->set('text', 'Temporary text')
            ->call('extractAnotherRoster')
            ->assertSet('view', 'upload')
            ->assertSet('files', [])
            ->assertSet('text', '')
            ->assertSet('eventTypes', ['flight'])
            ->assertSet('parseKey', $previous->parseKey)
            ->assertHasNoErrors();

        $latest = app(EngineResultCache::class)->latest();
        $this->assertNotNull($latest);
        $this->assertSame($previous->parseKey, $latest->parseKey);
    }

    public function test_zero_event_parse_stays_on_upload_without_replacing_the_previous_latest_result(): void
    {
        $previous = $this->cacheResult('01JPREVIOUSPARSEKEY1234', 'Previous duty');
        $this->mockResolvedSource(null, 'Roster text');
        $this->mockParsedEvents([]);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractAnotherRoster')
            ->set('text', 'Roster text')
            ->call('extractRoster')
            ->assertSet('view', 'upload')
            ->assertSet('parseKey', $previous->parseKey)
            ->assertHasErrors(['files'])
            ->assertSee('No calendar events were found in that schedule.')
            ->assertDontSee('Extracted Schedule')
            ->assertNotDispatched('open-modal');

        $latest = app(EngineResultCache::class)->latest();
        $this->assertNotNull($latest);
        $this->assertSame($previous->parseKey, $latest->parseKey);
    }

    public function test_first_zero_event_parse_does_not_become_the_latest_result(): void
    {
        $this->mockResolvedSource(null, 'Roster text');
        $this->mockParsedEvents([]);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('text', 'Roster text')
            ->call('extractRoster')
            ->assertSet('view', 'upload')
            ->assertSet('parseKey', null)
            ->assertHasErrors(['files'])
            ->assertSee('No calendar events were found in that schedule.');

        $this->assertNull(app(EngineResultCache::class)->latest());
    }

    public function test_component_actions_enforce_authentication_verification_feature_and_gate_access(): void
    {
        Livewire::test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertUnauthorized();

        Livewire::actingAs(User::factory()->unverified()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertForbidden();

        Config::set('features.schedule_extractor.enabled', false);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertForbidden();

        Config::set('features.schedule_extractor', ['for_all_users' => true]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertForbidden();

        Config::set('features.schedule_extractor.enabled', true);
        Config::set('features.schedule_extractor.for_all_users', false);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->call('extractRoster')
            ->assertForbidden();

        $this->assertSame(0, ExtractRequest::query()->count());
    }

    public function test_five_duplicate_images_count_as_five_files_and_new_submissions_create_new_requests(): void
    {
        $user = User::factory()->create();
        $image = UploadedFile::fake()->image('roster.png', 300, 200);
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('resolve')
                ->times(5)
                ->andReturnUsing(function () use ($user): array {
                    $request = ExtractRequest::query()->sole();
                    $this->assertSame(5, $request->uploaded_file_count);
                    $this->assertSame($user->getKey(), $request->user_id);

                    return $this->resolvedImageSource('Duplicate roster OCR');
                });
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock): void {
            $mock->shouldReceive('parse')
                ->times(5)
                ->andReturn(['trip' => [], 'calendar_events' => [$this->event('Duplicate duty')]]);
        });

        $component = Livewire::actingAs($user)
            ->test(ScheduleExtractor::class)
            ->set('files', array_fill(0, 5, $image))
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results');

        $this->assertCount(1, app(EngineResultCache::class)->latest()->parsed['calendar_events']);
        $request = ExtractRequest::query()->sole();
        $this->assertSame(5, $request->uploaded_file_count);

        $component->refresh()->assertSee('Duplicate duty');
        $this->get(route('parse.index'))->assertOk();
        $this->get(route('parse.export'))->assertOk();
        $this->assertSame(5, ExtractRequest::query()->sole()->uploaded_file_count);

        $this->mockResolvedSource('image/png', 'Second submission OCR');
        $this->mockParsedEvents([$this->event('Another duty')]);

        $component->call('extractAnotherRoster')
            ->set('files', [UploadedFile::fake()->image('new-roster.png', 300, 200)])
            ->call('extractRoster')
            ->assertHasNoErrors();

        $this->assertSame([5, 1], ExtractRequest::query()->orderBy('id')->pluck('uploaded_file_count')->all());
        $this->assertSame(5, $request->refresh()->uploaded_file_count);
    }

    public function test_an_uploaded_file_with_no_events_still_records_its_count(): void
    {
        $this->mockResolvedSource('image/png', 'Empty schedule OCR');
        $this->mockParsedEvents([]);

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [UploadedFile::fake()->image('empty.png', 300, 200)])
            ->call('extractRoster')
            ->assertHasErrors(['files'])
            ->assertSet('view', 'upload');

        $this->assertSame(1, ExtractRequest::query()->sole()->uploaded_file_count);
    }

    public function test_submissions_exceeding_the_upload_limit_do_not_create_a_request(): void
    {
        $files = array_map(
            static fn (int $number): UploadedFile => UploadedFile::fake()->image("roster-{$number}.png", 300, 200),
            range(1, 6),
        );

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', $files)
            ->call('extractRoster')
            ->assertHasErrors(['files' => 'max']);

        $this->assertSame(0, ExtractRequest::query()->count());
    }

    public function test_configured_image_limit_updates_upload_help_and_validation_error(): void
    {
        config()->set('schedule.max_screenshot_uploads', 2);

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->assertSee('Select up to 2 images, or one PDF. Click to browse your files.');

        $component
            ->set('files', [UploadedFile::fake()->image('first.png', 300, 200)])
            ->assertSee('Up to 2 images, or one PDF');

        $images = array_map(
            static fn (int $number): UploadedFile => UploadedFile::fake()->image("roster-{$number}.png", 300, 200),
            range(1, 3),
        );

        $component
            ->set('files', $images)
            ->call('extractRoster')
            ->assertHasErrors(['files' => 'max'])
            ->assertSee('You may upload up to 2 images.');

        $this->assertSame(0, ExtractRequest::query()->count());
    }

    public function test_configured_image_limit_allows_that_number_of_images(): void
    {
        config()->set('schedule.max_screenshot_uploads', 2);

        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')
                ->twice()
                ->andReturn($this->resolvedImageSource('Configured limit OCR'));
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock): void {
            $mock->shouldReceive('parse')
                ->twice()
                ->andReturn(['trip' => [], 'calendar_events' => [$this->event('Configured limit duty')]]);
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [
                UploadedFile::fake()->image('first.png', 300, 200),
                UploadedFile::fake()->image('second.png', 300, 200),
            ])
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSet('view', 'results');

        $this->assertSame(2, ExtractRequest::query()->sole()->uploaded_file_count);
    }

    public function test_schedule_checks_ignore_the_event_filter_and_survive_a_reload(): void
    {
        $user = User::factory()->create();
        $findings = [];

        foreach ([[], ['flight']] as $eventTypes) {
            $this->mockResolvedSource(null, 'Roster text');
            $this->mockParsedEvents($this->reserveBeforeFlight());

            $component = Livewire::actingAs($user)
                ->test(ScheduleExtractor::class)
                ->call('extractAnotherRoster')
                ->set('text', 'Roster text')
                ->set('eventTypes', $eventTypes)
                ->call('extractRoster')
                ->assertHasNoErrors()
                ->assertSee('Rest after reserve warning')
                ->assertSee('5 h');

            $findings[] = app(EngineResultCache::class)->latest()?->meta['validity']['findings'];
        }

        $component->assertSee('1 event behind these findings is hidden by your event filter.')->assertSee('(not in the list below)');
        $this->assertNotEmpty($findings[0]);
        $this->assertSame($findings[0], $findings[1]);

        Livewire::actingAs($user)
            ->test(ScheduleExtractor::class)
            ->assertSee('Rest after reserve warning')
            ->assertSee('1 event behind these findings is hidden by your event filter.');

        $this->assertSame(['CKS 240 ICN-HKG'], array_column(app(EngineResultCache::class)->latest()?->parsed['calendar_events'] ?? [], 'title'));
    }

    public function test_the_same_schedule_in_two_images_reports_each_finding_once(): void
    {
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->twice()->andReturn($this->resolvedImageSource('First page OCR'), $this->resolvedImageSource('Second page OCR'));
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock): void {
            $mock->shouldReceive('parse')->twice()->andReturn(['trip' => [], 'calendar_events' => $this->reserveBeforeFlight()]);
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('files', [UploadedFile::fake()->image('first.png', 300, 200), UploadedFile::fake()->image('second.png', 300, 200)])
            ->call('extractRoster')
            ->assertHasNoErrors();

        $rules = array_column(app(EngineResultCache::class)->latest()?->meta['validity']['findings'] ?? [], 'rule');

        $this->assertSame(['reserve_rest'], $rules);
    }

    public function test_calendar_downloads_do_not_contain_schedule_checks(): void
    {
        $this->mockResolvedSource(null, 'Roster text');
        $this->mockParsedEvents($this->reserveBeforeFlight());

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('text', 'Roster text')
            ->call('extractRoster')
            ->assertSee('Rest after reserve warning');

        $calendar = $this->get(route('parse.export', ['parse_key' => $component->get('parseKey')]))->assertOk()->getContent();

        $this->assertIsString($calendar);
        $this->assertStringContainsString('BEGIN:VEVENT', $calendar);
        $this->assertDoesNotMatchRegularExpression('/warning|caution|shortfall|report.?utc|release.?utc/i', $calendar);
    }

    public function test_a_failed_schedule_check_does_not_block_the_extraction(): void
    {
        Exceptions::fake();
        $this->mockResolvedSource(null, 'Roster text');
        $this->mockParsedEvents($this->reserveBeforeFlight());
        $this->mock(ScheduleValidityEvaluator::class, function (MockInterface $mock): void {
            $mock->shouldReceive('evaluate')->once()->andThrow(new RuntimeException('Check failed'));
        });

        Livewire::actingAs(User::factory()->create())
            ->test(ScheduleExtractor::class)
            ->set('text', 'Roster text')
            ->call('extractRoster')
            ->assertSet('view', 'results')
            ->assertSee('Download all (.ics)')
            ->assertSee('Duty and rest were not checked for this result.')
            ->assertDontSee('No conflicts found');

        Exceptions::assertReported(RuntimeException::class);
    }

    private function mockResolvedSource(?string $mime, string $rawText): void
    {
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock) use ($mime, $rawText): void {
            $mock->shouldReceive('resolve')
                ->once()
                ->withArgs(function (?UploadedFile $file, ?string $text) use ($mime): bool {
                    if ($mime === null) {
                        return $file === null && $text === 'Roster text';
                    }

                    return $file instanceof TemporaryUploadedFile
                        && $file->getMimeType() === $mime
                        && is_file($file->getRealPath())
                        && $text === null;
                })
                ->andReturn([
                    'source' => $mime === null ? 'text' : ($mime === 'application/pdf' ? 'pdf' : 'image'),
                    'document_type' => null,
                    'file' => null,
                    'mime' => $mime,
                    'raw_text' => $rawText,
                    'meta' => null,
                ]);
        });
    }

    /** @param list<array<string, mixed>> $events */
    private function mockParsedEvents(array $events): void
    {
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock) use ($events): void {
            $mock->shouldReceive('parse')
                ->once()
                ->andReturn([
                    'trip' => ['trip_number' => '13131'],
                    'calendar_events' => $events,
                ]);
        });
    }

    /** @return array<string, mixed> */
    private function event(string $title, string $start = '2026-06-13T14:00:00+00:00'): array
    {
        return [
            'title' => $title,
            'type' => 'duty',
            'start' => $start,
            'end' => '2026-06-13T16:00:00+00:00',
            'metadata' => [],
        ];
    }

    /** @return list<array<string, mixed>> R2 reserve released five hours before the next report */
    private function reserveBeforeFlight(): array
    {
        return [
            [
                'title' => 'R2 ICN',
                'type' => 'duty',
                'start' => '2026-06-13T00:00:00+00:00',
                'end' => '2026-06-13T10:00:00+00:00',
                'metadata' => ['activity_code' => 'R2', 'station' => 'ICN', 'duty_type' => 'reserve_r2'],
            ],
            [
                'title' => 'CKS 240 ICN-HKG',
                'type' => 'flight',
                'start' => '2026-06-13T17:00:00+00:00',
                'end' => '2026-06-13T21:00:00+00:00',
                'metadata' => [
                    'flight_number' => 'CKS 240',
                    'origin' => 'ICN',
                    'destination' => 'HKG',
                    'report_utc' => '2026-06-13T15:00:00+00:00',
                    'release_utc' => '2026-06-13T21:30:00+00:00',
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function resolvedImageSource(string $rawText): array
    {
        return [
            'source' => 'image',
            'document_type' => null,
            'file' => null,
            'mime' => 'image/png',
            'raw_text' => $rawText,
            'meta' => null,
        ];
    }

    /** @param list<string> $filters */
    private function cacheResult(string $parseKey, string $title, array $filters = []): ExtractedResultData
    {
        $result = ExtractedResultData::fromArray([
            'type' => 'roster',
            'source' => 'text',
            'parse_key' => $parseKey,
            'filters' => $filters,
            'parsed' => [
                'trip' => [],
                'calendar_events' => [[
                    ...$this->event($title),
                    'download_id' => '01JTESTEVENTKEYABC123',
                ]],
            ],
        ]);

        app(EngineResultCache::class)->put($result);

        return $result;
    }
}
