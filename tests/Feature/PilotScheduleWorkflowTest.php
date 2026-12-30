<?php

namespace Tests\Feature;

use App\Actions\PilotSchedule\ApplyScheduleImport;
use App\DTOs\ScheduleObservationData;
use App\Enums\FlightParticipation;
use App\Enums\ObservationDecision;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Exceptions\ExtractSourceResolutionException;
use App\Livewire\PilotSchedule;
use App\Livewire\ScheduleExtractor;
use App\Livewire\ScheduleImportReview;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\ScheduleObservation;
use App\Models\ScheduleTrip;
use App\Models\User;
use App\Services\Clients\AirportLookupClient;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\PilotSchedule\BidScheduleSource;
use App\Services\PilotSchedule\PilotScheduleCalendar;
use App\Services\PilotSchedule\ScheduleReconciler;
use App\Services\Schedule\Extractor\ScheduleFormatParser;
use App\Services\Schedule\ScheduleInputResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

class PilotScheduleWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true, 'features.schedule_extractor.for_all_users' => true]);
        $this->mock(AirportLookupClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('lookupByIataOrFail')->andReturnNull();
            $mock->shouldReceive('lookupByIcaoOrFail')->andReturnNull();
        });
    }

    public function test_pilot_adds_a_bid_line_accepts_a_roster_revision_finds_the_flight_and_downloads_the_original_uid(): void
    {
        $user = $this->pilot();
        $package = $this->packageWithTrip();
        $awardUid = $this->awardUid($package, '700:leg:0');

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['package' => (string) $package->id, 'line' => 'F1'])
            ->assertSee('CKS 101 ANC–LAX')
            ->call('apply')
            ->assertHasNoErrors()
            ->assertRedirect(route('schedule.index', ['month' => '2026-11']));

        $leg = PilotFlightLeg::query()->where('flight_number', '101')->sole();
        $this->assertSame(ScheduleDisposition::Proposed, $leg->disposition);
        $this->assertSame(ScheduleSourceKind::BidLine, $leg->authority);
        $this->assertSame($awardUid, $leg->calendar_uid);
        $this->assertSame(2, $user->pilotFlightLegs()->count());
        $this->assertSame(ScheduleActivityKind::FlightDuty, ScheduleActivity::query()->sole()->kind);

        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('CKS 101', 'ANC', 'LAX', '2026-12-01T00:30:00+00:00', '2026-12-01T03:30:00+00:00', 'N773CK'),
            $this->flightEvent('CKS 102', 'LAX', 'JFK', '2026-12-01T05:00:00+00:00', '2026-12-01T07:00:00+00:00'),
            ['type' => 'duty', 'title' => 'Duty ANC', 'start' => '2026-11-30T23:30:00+00:00', 'end' => '2026-12-01T07:30:00+00:00', 'metadata' => ['station' => 'ANC']],
        ], eventTypes: ['duty']);

        $review = Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey]);
        $review->assertSeeInOrder(['Departure', 'Mon Nov 30, 2026 23:00 UTC', 'Tue Dec 1, 2026 00:30 UTC', 'Moves to the next day']);
        $review->call('apply')->assertHasNoErrors();

        $leg->refresh();
        $this->assertSame(ScheduleDisposition::Scheduled, $leg->disposition);
        $this->assertSame(ScheduleSourceKind::Roster, $leg->authority);
        $this->assertSame('2026-12-01 00:30', $leg->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-01', $leg->service_date->toDateString());
        $this->assertSame('N773CK', $leg->tail_number);
        $this->assertSame($awardUid, $leg->calendar_uid);
        $this->assertSame(2, $user->pilotFlightLegs()->count());
        $baseline = ScheduleObservationData::fromArray($leg->baselineObservation->occurrence_key, $leg->baselineObservation->payload);
        $this->assertSame('2026-11-30 23:00', $baseline->startsAt?->format('Y-m-d H:i'));

        $this->actingAs($user)->get(route('flights.search', ['flight' => 'CKS101', 'from' => 'ANC', 'to' => 'LAX', 'date_from' => '2026-12-01']))
            ->assertOk()->assertSee('data-search-result="'.$leg->public_id.'"', false)->assertSee('Tail');
        $this->get(route('flights.search', ['flight' => 'CKS101', 'date_from' => '2026-11-30']))
            ->assertOk()->assertSee('No saved flights match')->assertDontSee('data-search-result=', false);

        $ics = str_replace("\r\n ", '', $this->get(route('schedule.calendar'))->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent());
        $this->assertStringContainsString('UID:'.$awardUid.'@crew-compass', $ics);
        $this->assertStringContainsString('DTSTART:20261201T003000Z', $ics);
        $this->assertStringContainsString('SEQUENCE:1', $ics);
    }

    public function test_imported_legs_link_to_their_duty_and_the_agenda_links_both_ways(): void
    {
        $user = $this->pilot();
        $package = $this->packageWithTrip();

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['package' => (string) $package->id, 'line' => 'F1'])
            ->call('apply')->assertHasNoErrors();

        $duty = ScheduleActivity::query()->sole();
        [$first, $second] = $user->pilotFlightLegs()->orderBy('scheduled_departure_at')->get()->all();
        $this->assertSame([$duty->id, $duty->id], [$first->schedule_activity_id, $second->schedule_activity_id]);

        Livewire::actingAs($user)->test(PilotSchedule::class)->set('month', '2026-11')
            ->assertSeeHtml('href="'.e($first->scheduleUrl()).'"')
            ->assertSeeHtml('href="'.e($second->scheduleUrl()).'"')
            ->assertSeeHtml('href="'.e($duty->scheduleUrl()).'"')
            ->assertSee('Duty 22:00–Dec 1 07:30Z');
    }

    public function test_resolving_a_pending_flight_links_it_to_the_duty_that_now_contains_it(): void
    {
        $user = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($user)->create(['starts_at' => '2026-12-03 14:30:00', 'ends_at' => '2026-12-03 16:30:00']);
        PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 13:00:00']);
        $later = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 17:00:00']);
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
        ]);
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])->call('apply')->assertHasNoErrors();
        $this->assertSame(ObservationDecision::Pending, ScheduleObservation::query()->sole()->decision);
        $this->assertNull($later->fresh()->schedule_activity_id);

        Livewire::actingAs($user)->test(PilotSchedule::class)
            ->call('resolve', ScheduleObservation::query()->sole()->id, 'leg:'.$later->public_id)
            ->assertHasNoErrors()
            ->set('month', '2026-12')
            ->call('checkSchedule', 'leg:'.$later->public_id)
            ->assertSee('Leg outside reported duty or missing arrival');

        $this->assertSame($duty->id, $later->fresh()->schedule_activity_id);
    }

    public function test_roster_only_pilot_saves_searches_and_downloads_without_bidding(): void
    {
        $user = User::factory()->create();

        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00', 'N 774-CK'),
            $this->flightEvent('K4 256', 'YHM', 'ANC', '2026-12-04T15:00:00+00:00', '2026-12-04T21:30:00+00:00', null, deadhead: true),
        ]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])->call('apply')->assertHasNoErrors();

        $legs = $user->pilotFlightLegs()->orderBy('scheduled_departure_at')->get();
        $this->assertSame([ScheduleDisposition::Scheduled, ScheduleDisposition::Scheduled], $legs->pluck('disposition')->all());
        $this->assertSame(FlightParticipation::Deadhead, $legs[1]->participation);
        $this->actingAs($user)->get(route('flights.search', ['tail' => 'n774ck']))
            ->assertOk()->assertSee('data-search-result="'.$legs[0]->public_id.'"', false);
        $ics = str_replace("\r\n ", '', $this->get(route('schedule.calendar'))->assertOk()->getContent());
        $this->assertStringContainsString('UID:'.$legs[0]->calendar_uid.'@crew-compass', $ics);
        $this->assertStringContainsString('K4 256 YHM–ANC (DH)', $ics);
        $this->get(route('schedule.calendar.event', ['eventId' => $legs[1]->public_id]))->assertOk()->assertSee('K4 256');
    }

    public function test_schedule_opens_a_fresh_upload_even_when_the_extractor_has_cached_results(): void
    {
        $user = User::factory()->create();
        $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
        ]);

        $this->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('Loading import form')
            ->assertSee('Loading company settings')
            ->assertDontSee('id="schedule-import-files"', escape: false)
            ->assertDontSee('No dated company settings')
            ->assertDontSee('Extract another roster');
        Livewire::test(ScheduleExtractor::class, ['reviewSchedule' => true])
            ->assertSeeHtml('id="schedule-import-files"')
            ->assertDontSee('Extract another roster');
        $this->get(route('dashboard'))->assertOk()->assertSee('Review and save to schedule');
    }

    public function test_choosing_a_pdf_on_schedule_opens_review_before_any_assignments_are_saved(): void
    {
        $user = User::factory()->create();
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->once()->andReturn([
                'source' => 'pdf', 'document_type' => 'published_roster', 'file' => null,
                'mime' => 'application/pdf', 'raw_text' => 'Published roster', 'meta' => null,
            ]);
        });
        $this->mockRosterFlight();

        $upload = Livewire::actingAs($user)->test(ScheduleExtractor::class, ['reviewSchedule' => true])
            ->set('files', [UploadedFile::fake()->create('roster.pdf', 100, 'application/pdf')])
            ->assertHasNoErrors();
        $parseKey = $upload->get('parseKey');

        $upload->assertRedirect(route('schedule.imports.roster', ['parseKey' => $parseKey]));
        $this->assertDatabaseCount('schedule_imports', 0);
        $this->assertDatabaseCount('pilot_flight_legs', 0);
        $this->get(route('schedule.imports.roster', ['parseKey' => $parseKey]))
            ->assertOk()->assertSee('Review schedule changes')->assertSee('K4 255');
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])
            ->call('apply')->assertHasNoErrors()
            ->assertRedirect(route('schedule.imports.receipt', ['import' => $user->scheduleImports()->sole()->public_id]));
        $this->assertSame('255', $user->pilotFlightLegs()->sole()->flight_number);
        $this->assertTrue($user->scheduleImports()->sole()->extractRequest->is($user->extractRequests()->sole()));
    }

    public function test_schedule_stages_screenshots_across_picks_and_keeps_file_failures_in_review(): void
    {
        $user = User::factory()->create();
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->once()->ordered()->andReturn([
                'source' => 'image', 'document_type' => null, 'file' => null,
                'mime' => 'image/png', 'raw_text' => 'Roster page one', 'meta' => null,
            ]);
            $mock->shouldReceive('resolve')->once()->ordered()->andThrow(ExtractSourceResolutionException::forFile('This screenshot could not be read.'));
        });
        $this->mockRosterFlight();

        $upload = Livewire::actingAs($user)->test(ScheduleExtractor::class, ['reviewSchedule' => true])
            ->set('files', [UploadedFile::fake()->image('page-one.png')])
            ->assertNoRedirect()
            ->set('files', [UploadedFile::fake()->image('page-two.png')])
            ->assertNoRedirect()
            ->assertSee('page-one.png')
            ->assertSee('page-two.png')
            ->assertSee('Review 2 files')
            ->call('extractRoster')->assertHasNoErrors();
        $parseKey = $upload->get('parseKey');

        $upload->assertRedirect(route('schedule.imports.roster', ['parseKey' => $parseKey]));
        $this->get(route('schedule.imports.roster', ['parseKey' => $parseKey]))
            ->assertOk()
            ->assertSee('page-two.png')
            ->assertSee('This screenshot could not be read.')
            ->assertDontSee('This upload is my complete schedule');
        $this->assertDatabaseCount('schedule_imports', 0);
    }

    public function test_unreadable_schedule_pdf_shows_an_error_without_opening_review(): void
    {
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->once()->andThrow(ExtractSourceResolutionException::forFile('No readable text was found in the PDF.'));
        });

        Livewire::actingAs(User::factory()->create())->test(ScheduleExtractor::class, ['reviewSchedule' => true])
            ->set('files', [UploadedFile::fake()->create('unreadable.pdf', 100, 'application/pdf')])
            ->assertNoRedirect()
            ->assertHasErrors('files')
            ->assertSee('No readable text was found in the PDF.')
            ->assertSee('Choose more files');
    }

    public function test_reimport_and_simultaneous_submission_produce_one_occurrence(): void
    {
        $user = $this->pilot();
        $package = $this->packageWithTrip();
        $source = app(BidScheduleSource::class)->forLine($user, $package, 'F1');
        $fingerprint = app(ScheduleReconciler::class)->plan($user, $source->kind, $source->observations, $source->removalScope)->fingerprint;

        $first = app(ApplyScheduleImport::class)->handle($user, $source, [], [], $fingerprint);
        $retry = app(ApplyScheduleImport::class)->handle($user, $source, [], [], 'stale-fingerprint');

        $this->assertFalse($first->replayed);
        $this->assertTrue($retry->replayed);
        $this->assertTrue($first->import->is($retry->import));
        $this->assertSame(1, ScheduleImport::query()->count());
        $this->assertSame(2, PilotFlightLeg::query()->count());
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['package' => (string) $package->id, 'line' => 'F1'])
            ->assertSee('This source was already saved')->assertDontSee('data-apply-schedule-import', false);

        $this->expectException(UniqueConstraintViolationException::class);
        ScheduleImport::factory()->for($user)->create(['source_kind' => $source->kind, 'source_key' => $source->sourceKey]);
    }

    public function test_incomplete_times_leave_a_partial_import_and_preserve_the_one_in_seven_marker(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $key = (string) Str::ulid();
        app(EngineResultCache::class)->putEvidence($key, [
            'events' => [
                ['type' => '1in7', 'start' => '2026-12-06T09:00:00+09:00', 'end' => '2026-12-07T09:00:00+09:00', 'timezone' => 'Asia/Seoul'],
                ['type' => 'duty', 'start' => '2026-12-08T00:00:00Z', 'end' => ''],
            ],
            'failed_file_count' => 0,
            'source' => 'text',
        ]);

        Livewire::test(ScheduleImportReview::class, ['parseKey' => $key])
            ->assertSee('Some events have incomplete times or routes')
            ->assertDontSee('This upload is my complete schedule')
            ->call('apply')->assertHasNoErrors();

        $activity = $user->scheduleActivities()->sole();
        $this->assertSame(ScheduleActivityKind::OneInSeven, $activity->kind);
        $this->assertSame('Asia/Seoul', $activity->details['timezone']);
        $this->assertSame('2026-12-06 00:00', $activity->starts_at->utc()->format('Y-m-d H:i'));
    }

    public function test_partial_upload_leaves_unrelated_assignments_and_offers_no_removal(): void
    {
        $user = User::factory()->create();
        $unrelated = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '900', 'flight_designator' => 'K4 900', 'origin' => 'ICN', 'destination' => 'HKG', 'scheduled_departure_at' => '2026-12-03 18:00:00']);
        $this->actingAs($user);
        $parseKey = '01JTESTPARTIALUPLOAD000001';
        app(EngineResultCache::class)->putEvidence($parseKey, ['events' => [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
        ], 'failed_file_count' => 1, 'source' => 'image']);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])
            ->assertSee('Some uploaded files could not be read')
            ->assertDontSee('This upload is my complete schedule')
            ->set('complete', true)
            ->assertDontSee('Not in this source')
            ->call('apply')->assertHasNoErrors();

        $this->assertSame(ScheduleDisposition::Scheduled, $unrelated->fresh()->disposition);
        $this->assertSame('partial', ScheduleImport::query()->sole()->completeness->value);
        $this->assertSame(2, $user->pilotFlightLegs()->active()->count());
    }

    public function test_a_partial_roster_files_its_legs_under_the_trip_the_award_already_filed(): void
    {
        $user = $this->pilot();
        $package = $this->packageWithTrip();
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['package' => (string) $package->id, 'line' => 'F1'])
            ->call('apply')->assertHasNoErrors();
        $awardTrip = ScheduleTrip::query()->sole();
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('CKS 101', 'ANC', 'LAX', '2026-11-30T23:00:00+00:00', '2026-12-01T02:00:00+00:00', tripId: '700'),
            $this->flightEvent('CKS 103', 'JFK', 'ANC', '2026-12-01T09:00:00+00:00', '2026-12-01T16:00:00+00:00', tripId: '700'),
        ]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])
            ->call('apply')->assertHasNoErrors();

        $this->assertTrue(ScheduleTrip::query()->sole()->is($awardTrip));
        $this->assertSame(3, $awardTrip->legs()->count());
        $this->assertSame('2026-12-01', $awardTrip->fresh()->ends_on->toDateString());
    }

    public function test_a_roster_that_reschedules_a_leg_on_another_roster_trip_refiles_it(): void
    {
        $user = User::factory()->create();
        $first = $this->extractRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00', tripId: '13131')]);
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $first])->call('apply')->assertHasNoErrors();
        $second = $this->extractRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T16:00:00+00:00', '2026-12-03T22:30:00+00:00', tripId: '13200')]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $second])->call('apply')->assertHasNoErrors();

        $this->assertSame('13200', $user->pilotFlightLegs()->sole()->trip->pairing_code);
    }

    public function test_complete_roster_cancels_only_approved_omissions_and_exports_the_cancellation(): void
    {
        $user = User::factory()->create();
        $omitted = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '900', 'flight_designator' => 'K4 900', 'origin' => 'ICN', 'destination' => 'HKG', 'scheduled_departure_at' => '2026-12-03 18:00:00']);
        $kept = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '901', 'flight_designator' => 'K4 901', 'origin' => 'HKG', 'destination' => 'ICN', 'scheduled_departure_at' => '2026-12-03 19:00:00']);
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
        ]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])
            ->assertDontSee('Not in this source')
            ->set('complete', true)
            ->assertDontSee('Not in this source')
            ->set('coverageFrom', '2026-12-03')
            ->set('coverageUntil', '2026-12-03')
            ->assertSee('Not in this source')
            ->set('removals', ['leg:'.$omitted->public_id])
            ->call('apply')->assertHasNoErrors();

        $this->assertSame(ScheduleDisposition::Cancelled, $omitted->fresh()->disposition);
        $this->assertSame(ScheduleDisposition::Scheduled, $kept->fresh()->disposition);
        $ics = str_replace("\r\n ", '', $this->actingAs($user)->get(route('schedule.calendar'))->getContent());
        $this->assertStringContainsString('UID:'.$omitted->calendar_uid.'@crew-compass', $ics);
        $this->assertStringContainsString('STATUS:CANCELLED', $ics);
    }

    public function test_ambiguous_match_waits_for_review_and_resolves_to_the_chosen_leg(): void
    {
        $user = User::factory()->create();
        $earlier = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 13:00:00']);
        $later = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 17:00:00']);
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
        ]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])
            ->assertSee('Several assignments match this flight.')
            ->call('apply')->assertHasNoErrors();

        $pending = ScheduleObservation::query()->sole();
        $this->assertSame(ObservationDecision::Pending, $pending->decision);
        $this->assertSame(2, $user->pilotFlightLegs()->count());
        $this->assertSame('2026-12-03 17:00', $later->fresh()->scheduled_departure_at->format('Y-m-d H:i'));

        Livewire::actingAs($user)->test(PilotSchedule::class)
            ->assertSee('Needs review · 1')
            ->call('resolve', $pending->id, 'leg:'.$later->public_id)
            ->assertHasNoErrors()
            ->assertDontSee('Needs review');

        $this->assertSame(ObservationDecision::Updated, $pending->fresh()->decision);
        $this->assertSame('2026-12-03 15:00', $later->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-03 13:00', $earlier->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
    }

    public function test_an_ambiguous_item_does_not_make_a_later_item_duplicate_its_saved_leg(): void
    {
        $user = User::factory()->create();
        $earlier = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 10:00:00', 'scheduled_arrival_at' => '2026-12-03 16:30:00']);
        $later = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 18:00:00', 'scheduled_arrival_at' => '2026-12-04 00:30:00']);
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T14:00:00+00:00', '2026-12-03T20:30:00+00:00'),
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T19:00:00+00:00', '2026-12-04T01:30:00+00:00'),
        ]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])->call('apply')->assertHasNoErrors();

        $this->assertSame(2, $user->pilotFlightLegs()->count());
        $this->assertSame('2026-12-03 14:00', $earlier->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-03 19:00', $later->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
    }

    public function test_items_tied_on_the_same_saved_legs_all_wait_for_review_and_cannot_share_one(): void
    {
        $user = User::factory()->create();
        $earlier = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 13:00:00']);
        $later = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 17:00:00']);
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T14:00:00+00:00', '2026-12-03T20:30:00+00:00'),
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T16:00:00+00:00', '2026-12-03T22:30:00+00:00'),
        ]);
        $review = Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])
            ->set('complete', true)
            ->set('coverageFrom', '2026-12-03')
            ->set('coverageUntil', '2026-12-04')
            ->assertDontSee('Not in this source');
        [$first, $second] = array_column($review->viewData('preview')->undecided, 'key');

        $review->set('decisions', [$first => 'leg:'.$earlier->public_id, $second => 'leg:'.$earlier->public_id])
            ->call('apply')
            ->assertHasErrors('preview')
            ->assertSee('Two items cannot update the same assignment');

        $this->assertSame(0, ScheduleImport::query()->count());

        $review->set('decisions', [$first => 'leg:'.$earlier->public_id, $second => 'leg:'.$later->public_id])
            ->call('apply')
            ->assertHasNoErrors();

        $this->assertSame(2, $user->pilotFlightLegs()->count());
        $this->assertSame('2026-12-03 14:00', $earlier->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-03 16:00', $later->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
    }

    public function test_an_ambiguous_layover_does_not_make_a_later_layover_duplicate_its_saved_record(): void
    {
        $user = User::factory()->create();
        $layover = ['kind' => ScheduleActivityKind::Layover, 'station' => 'ANC'];
        ScheduleActivity::factory()->for($user)->create([...$layover, 'starts_at' => '2026-12-03 08:00:00', 'ends_at' => '2026-12-03 12:00:00']);
        ScheduleActivity::factory()->for($user)->create([...$layover, 'starts_at' => '2026-12-03 14:00:00', 'ends_at' => '2026-12-03 20:00:00']);
        $parseKey = $this->extractRoster($user, [
            $this->layoverEvent('2026-12-03T11:00:00+00:00', '2026-12-03T15:00:00+00:00'),
            $this->layoverEvent('2026-12-03T16:00:00+00:00', '2026-12-03T20:00:00+00:00'),
        ]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])->call('apply')->assertHasNoErrors();

        $this->assertSame(['2026-12-03 11:00', '2026-12-03 16:00'], $user->scheduleActivities()->orderBy('starts_at')->get()
            ->map(fn (ScheduleActivity $activity): string => $activity->starts_at->format('Y-m-d H:i'))->all());
    }

    public function test_a_reimport_that_changes_only_the_layover_hotel_updates_the_calendar(): void
    {
        $user = User::factory()->create();
        $times = ['2026-12-03T10:00:00+00:00', '2026-12-04T10:00:00+00:00'];
        $first = $this->extractRoster($user, [$this->layoverEvent(...$times, hotel: 'Old Harbor Inn')]);
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $first])->call('apply')->assertHasNoErrors();
        $second = $this->extractRoster($user, [$this->layoverEvent(...$times, hotel: 'New Summit Hotel')]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $second])
            ->assertSee('Hotel Old Harbor Inn → New Summit Hotel')
            ->call('apply')->assertHasNoErrors();

        $layover = $user->scheduleActivities()->sole();
        $this->assertSame(2, $layover->revision);
        $ics = str_replace("\r\n ", '', $this->actingAs($user)->get(route('schedule.calendar'))->assertOk()->getContent());
        $this->assertStringContainsString('New Summit Hotel', $ics);
        $this->assertStringNotContainsString('Old Harbor Inn', $ics);
        $this->assertStringContainsString('UID:'.$layover->calendar_uid.'@crew-compass', $ics);
        $this->assertStringContainsString('SEQUENCE:1', $ics);
    }

    public function test_a_reimport_without_a_hotel_keeps_the_saved_hotel_and_revision(): void
    {
        $user = User::factory()->create();
        $times = ['2026-12-03T10:00:00+00:00', '2026-12-04T10:00:00+00:00'];
        $first = $this->extractRoster($user, [$this->layoverEvent(...$times, hotel: 'Old Harbor Inn')]);
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $first])->call('apply')->assertHasNoErrors();
        $sparse = $this->layoverEvent(...$times);
        $sparse['metadata']['activity_code'] = 'LAY';
        $second = $this->extractRoster($user, [$sparse]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $second])->call('apply')->assertHasNoErrors();

        $layover = $user->scheduleActivities()->sole();
        $this->assertSame('Old Harbor Inn', $layover->details['hotel']);
        $this->assertSame('LAY', $layover->details['activity_code']);
        $this->assertSame(1, $layover->revision);
    }

    public function test_a_reimport_that_changes_only_the_block_time_updates_the_calendar(): void
    {
        $user = User::factory()->create();
        $flight = $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00');
        foreach (['6:30', '6:10', null] as $blockTime) {
            $flight['metadata']['block_time'] = $blockTime;
            $flight['metadata']['aircraft'] = $blockTime ?? 'B77F';
            $parseKey = $this->extractRoster($user, [$flight]);
            $review = Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey]);
            if ($blockTime === '6:10') {
                $review->assertSee('Block 6:30 → 6:10');
            }
            $review->call('apply')->assertHasNoErrors();
        }

        $leg = $user->pilotFlightLegs()->sole();
        $this->assertSame(370, $leg->block_minutes);
        $this->assertSame(2, $leg->revision);
        $this->assertSame('6:10', app(PilotScheduleCalendar::class)->legEvent($leg)['metadata']['block_time']);
    }

    public function test_apply_from_a_stale_preview_is_rejected_without_saving(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 14:00:00']);
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
        ]);
        $review = Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey]);

        $leg->update(['scheduled_departure_at' => '2026-12-03 14:30:00', 'revision' => 2]);
        $review->call('apply')->assertHasErrors('preview')->assertSee('Your schedule changed after this preview was prepared');

        $this->assertSame(0, ScheduleImport::query()->count());
        $this->assertSame('2026-12-03 14:30', $leg->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
    }

    public function test_repeated_flight_numbers_on_different_days_stay_separate_occurrences(): void
    {
        $user = User::factory()->create();
        $parseKey = $this->extractRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-05T15:00:00+00:00', '2026-12-05T21:30:00+00:00'),
        ]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])->call('apply')->assertHasNoErrors();

        $this->assertSame(['2026-12-03', '2026-12-05'], $user->pilotFlightLegs()->orderBy('service_date')->get()
            ->map(fn (PilotFlightLeg $leg): string => $leg->service_date->toDateString())->all());
        $this->assertSame(2, $user->pilotFlightLegs()->distinct()->count('calendar_uid'));
    }

    public function test_a_changed_bid_line_preselects_the_proposals_it_replaces(): void
    {
        $user = $this->pilot();
        $package = $this->packageWithTrip();
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['package' => (string) $package->id, 'line' => 'F1'])->call('apply');
        $dropped = PilotFlightLeg::query()->where('flight_number', '102')->sole();
        $payload = $package->payload;
        array_pop($payload['trips']['700']['legs']);
        $payload['trips']['700']['duties'][0]['leg_indexes'] = [0];
        $package->update(['payload' => $payload, 'fingerprint' => hash('sha256', 'revision-2')]);

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['package' => (string) $package->id, 'line' => 'F1'])
            ->assertSet('removals', ['leg:'.$dropped->public_id])
            ->call('apply')->assertHasNoErrors();

        $this->assertSame(ScheduleDisposition::Cancelled, $dropped->fresh()->disposition);
    }

    public function test_verified_award_supersedes_the_selected_line_and_keeps_leg_identity(): void
    {
        $user = $this->pilot(verified: true);
        $package = $this->packageWithTrip();
        $report = BidAwardReport::factory()->create(['bid_package_id' => $package->id]);
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['package' => (string) $package->id, 'line' => 'F1'])->call('apply');
        $leg = PilotFlightLeg::query()->where('flight_number', '101')->sole();

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['report' => (string) $report->id])
            ->assertSee('Source Selected bid line → Verified award')
            ->call('apply')->assertHasNoErrors();

        $leg->refresh();
        $this->assertSame(ScheduleSourceKind::VerifiedAward, $leg->authority);
        $this->assertSame(2, PilotFlightLeg::query()->count());
        $this->assertSame(ScheduleSourceKind::VerifiedAward, ScheduleImport::query()->latest('id')->first()->source_kind);
    }

    public function test_reserve_award_keeps_all_day_assignments_in_the_calendar(): void
    {
        $user = $this->pilot(verified: true, employee: '910003');
        $report = BidAwardReport::factory()->create();

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['report' => (string) $report->id])->call('apply')->assertHasNoErrors();

        $reserve = ScheduleActivity::query()->orderBy('service_date')->first();
        $this->assertSame(ScheduleActivityKind::Reserve, $reserve->kind);
        $this->assertTrue($reserve->all_day);
        $this->assertNull($reserve->starts_at);
        $ics = $this->actingAs($user)->get(route('schedule.calendar'))->assertOk()->getContent();
        $this->assertStringContainsString('DTSTART;VALUE=DATE:20261101', $ics);
        $this->assertStringNotContainsString('DTSTART:20261101T000000Z', $ics);
    }

    public function test_all_day_review_items_show_their_date_instead_of_a_time(): void
    {
        $user = $this->pilot();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-05')->create();
        ScheduleObservation::factory()->for(ScheduleImport::factory()->for($user), 'import')->create([
            'occurrence_key' => 'reserve:2026-12-05',
            'subject' => ScheduleObservation::SUBJECT_ACTIVITY,
            'decision' => ObservationDecision::Pending,
            'payload' => ['subject' => 'activity', 'title' => 'Reserve', 'service_date' => '2026-12-05', 'all_day' => true, 'activity_kind' => 'reserve'],
        ]);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertSee('Reserve · Dec 5')
            ->assertDontSee('Reserve · Z');
    }

    public function test_unverified_award_lookup_offers_the_line_as_a_selected_proposal(): void
    {
        $user = $this->pilot();
        $report = BidAwardReport::factory()->create();

        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['report' => (string) $report->id])
            ->assertSee('Verify your employee number in Profile')
            ->assertSee('Add F1 as a selected line')
            ->assertDontSee('data-apply-schedule-import', false);

        $this->assertSame(0, ScheduleImport::query()->count());
    }

    private function pilot(bool $verified = false, string $employee = '910001'): User
    {
        $user = User::factory()->crewBidsAccess()->create();
        $user->forceFill(['crew_bid_employee_number' => $employee, 'crew_bid_employee_verified_at' => $verified ? now() : null])->save();

        return $user;
    }

    private function packageWithTrip(): BidPackage
    {
        $package = BidPackage::factory()->create();
        $payload = $package->payload;
        $payload['lines']['F1']['pairings'] = [['id' => '700']];
        $payload['trips']['700'] = ['start_date' => '2026-11-30', 'end_date' => '2026-12-01', 'legs' => [
            ['date' => '2026-11-30', 'departure' => '23:00', 'arrival' => '02:00', 'origin' => 'ANC', 'destination' => 'LAX', 'flight' => 'CKS 101', 'deadhead' => false, 'block' => '3:00'],
            ['date' => '2026-12-01', 'departure' => '05:00', 'arrival' => '07:00', 'origin' => 'LAX', 'destination' => 'JFK', 'flight' => 'CKS 102', 'deadhead' => false],
        ], 'duties' => [['report_at' => '2026-11-30T22:00:00+00:00', 'release_at' => '2026-12-01T07:30:00+00:00', 'leg_indexes' => [0, 1]]]];
        $package->update(['payload' => $payload]);

        return $package;
    }

    private function awardUid(BidPackage $package, string $identity): string
    {
        return hash('sha256', $package->period.':'.$package->fleet.':F1:'.$identity);
    }

    private function mockRosterFlight(): void
    {
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock): void {
            $mock->shouldReceive('parse')->once()->andReturn(['trip' => [], 'calendar_events' => [
                $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00'),
            ]]);
        });
    }

    /**
     * Runs the real Schedule Extractor with a parsed roster and returns its parse key.
     *
     * @param  list<array<string, mixed>>  $events
     * @param  list<string>  $eventTypes
     */
    private function extractRoster(User $user, array $events, array $eventTypes = []): string
    {
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->once()->andReturn(['source' => 'text', 'document_type' => null, 'file' => null, 'mime' => null, 'raw_text' => 'Roster text', 'meta' => null]);
        });
        $this->mock(ScheduleFormatParser::class, function (MockInterface $mock) use ($events): void {
            $mock->shouldReceive('parse')->once()->andReturn(['trip' => [], 'calendar_events' => $events]);
        });

        $component = Livewire::actingAs($user)->test(ScheduleExtractor::class)
            ->set('text', 'Roster text')
            ->set('eventTypes', $eventTypes)
            ->call('extractRoster')
            ->assertHasNoErrors()
            ->assertSee('Review and save to schedule');

        return (string) $component->get('parseKey');
    }

    /**
     * @return array<string, mixed>
     */
    private function flightEvent(string $flight, string $origin, string $destination, string $start, string $end, ?string $tail = null, bool $deadhead = false, ?string $tripId = null): array
    {
        return [
            'type' => $deadhead ? 'duty' : 'flight',
            'title' => $flight.' '.$origin.'-'.$destination,
            'start' => $start,
            'end' => $end,
            'metadata' => array_filter([
                'flight_number' => $flight,
                'origin' => $origin,
                'destination' => $destination,
                'tail_number' => $tail,
                'duty_type' => $deadhead ? 'deadhead' : null,
                'trip_id' => $tripId,
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function layoverEvent(string $start, string $end, ?string $hotel = null, string $title = 'Layover ANC'): array
    {
        return [
            'type' => 'layover',
            'title' => $title,
            'start' => $start,
            'end' => $end,
            'metadata' => array_filter(['station' => 'ANC', 'hotel' => $hotel]),
        ];
    }
}
