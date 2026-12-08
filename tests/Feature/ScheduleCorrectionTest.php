<?php

namespace Tests\Feature;

use App\DTOs\ScheduleObservationData;
use App\Enums\ScheduleCorrectionAction;
use App\Enums\ScheduleDisposition;
use App\Livewire\PilotSchedule;
use App\Livewire\ScheduleImportReview;
use App\Models\LogbookEntry;
use App\Models\PayAuditInput;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleCorrection;
use App\Models\ScheduleObservation;
use App\Models\User;
use App\Services\Clients\AirportLookupClient;
use App\Services\Infrastructure\EngineResultCache;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

class ScheduleCorrectionTest extends TestCase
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

    public function test_a_correction_keeps_the_imported_observation_and_shows_both_values(): void
    {
        $user = User::factory()->create();
        $this->importRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00')]);
        $leg = $user->pilotFlightLegs()->sole();

        $this->schedule($user)
            ->call('edit', 'leg:'.$leg->public_id)
            ->assertSet('correction.scheduled_departure_at', '2026-12-03T15:00')
            ->set('correction.scheduled_departure_at', '2026-12-03T16:10')
            ->set('correction.tail_number', 'n773-ck')
            ->set('correctionReason', 'Crew scheduling moved the departure')
            ->call('saveCorrection')
            ->assertHasNoErrors()
            ->assertSet('editing', null)
            ->assertSee('Departure corrected · imported Dec 3 15:00Z')
            ->assertSee('Tail corrected · imported not recorded')
            ->assertSee('You corrected Departure Dec 3 15:00Z → Dec 3 16:10Z; Tail not recorded → N773CK')
            ->assertSee('Crew scheduling moved the departure');

        $leg->refresh();
        $this->assertSame('2026-12-03 16:10', $leg->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertSame('N773CK', $leg->tail_number);
        $this->assertSame(320, $leg->block_minutes);
        $this->assertSame(2, $leg->revision);
        $this->assertSame(['scheduled_departure_at' => '2026-12-03T15:00Z', 'tail_number' => null], $leg->corrected_fields);
        $imported = ScheduleObservationData::fromArray($leg->baselineObservation->occurrence_key, $leg->baselineObservation->payload);
        $this->assertSame('2026-12-03 15:00', $imported->startsAt?->format('Y-m-d H:i'));
        $this->assertNull($imported->tailNumber);
        $this->assertSame(ScheduleCorrectionAction::Corrected, ScheduleCorrection::query()->sole()->action);
    }

    public function test_setting_a_field_back_to_its_imported_value_withdraws_that_correction(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();

        $this->schedule($user)->call('edit', 'leg:'.$leg->public_id)
            ->set('correction.destination', 'yyz')->call('saveCorrection')->assertHasNoErrors();
        $this->assertSame(['destination' => 'YHM'], $leg->fresh()->corrected_fields);

        $this->schedule($user)->call('edit', 'leg:'.$leg->public_id)
            ->set('correction.destination', 'YHM')->call('saveCorrection')->assertHasNoErrors()
            ->assertDontSee('corrected · imported');

        $this->assertNull($leg->fresh()->corrected_fields);
        $this->assertSame(2, ScheduleCorrection::query()->count());
    }

    public function test_an_unchanged_form_saves_nothing(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();

        $this->schedule($user)->call('edit', 'leg:'.$leg->public_id)->call('saveCorrection')
            ->assertHasNoErrors()->assertSee('Nothing changed.');

        $this->assertSame(1, $leg->fresh()->revision);
        $this->assertSame(0, ScheduleCorrection::query()->count());
    }

    public function test_invalid_flight_corrections_are_rejected_with_their_messages(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();

        $this->schedule($user)->call('edit', 'leg:'.$leg->public_id)
            ->set('correction.flight_designator', 'not a flight')
            ->set('correction.origin', 'A1')
            ->set('correction.scheduled_arrival_at', '2026-12-03T14:00')
            ->set('correction.tail_number', '!')
            ->call('saveCorrection')
            ->assertHasErrors(['correction.flight_designator', 'correction.origin', 'correction.scheduled_arrival_at', 'correction.tail_number'])
            ->assertSee('Enter a flight such as K4 255 or CKS 101.')
            ->assertSee('Enter a registration such as N773CK.');

        $this->assertSame(1, $leg->fresh()->revision);
    }

    public function test_an_all_day_activity_corrects_its_date_and_station(): void
    {
        $user = User::factory()->create();
        $reserve = ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-05')->create();

        $this->schedule($user)->call('edit', 'activity:'.$reserve->public_id)
            ->assertSet('correction', ['service_date' => '2026-12-05', 'station' => 'ANC'])
            ->set('correction.service_date', '2026-12-06')
            ->set('correction.station', 'cvg')
            ->call('saveCorrection')->assertHasNoErrors()
            ->assertSee('Date corrected · imported Dec 5');

        $reserve->refresh();
        $this->assertSame('2026-12-06', $reserve->service_date->toDateString());
        $this->assertSame('CVG', $reserve->station);
        $this->assertNull($reserve->starts_at);
    }

    public function test_a_correction_from_a_stale_form_is_rejected(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();
        $form = $this->schedule($user)->call('edit', 'leg:'.$leg->public_id)->set('correction.tail_number', 'N773CK');

        $leg->update(['scheduled_departure_at' => '2026-12-03 15:30:00', 'revision' => 2]);
        $form->call('saveCorrection')->assertHasErrors('correction')->assertSee('This assignment changed after you opened it.');

        $this->assertNull($leg->fresh()->tail_number);
    }

    public function test_removal_keeps_the_logbook_entry_and_audit_evidence_and_restore_returns_the_prior_status(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->proposed()->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed()->create(['pilot_flight_leg_id' => $leg->id]);
        $input = PayAuditInput::factory()->for($user)->create(['pilot_flight_leg_id' => $leg->id, 'pilot_flight_leg_revision' => 1]);

        $this->schedule($user)
            ->call('remove', 'leg:'.$leg->public_id, 1)
            ->assertHasNoErrors()
            ->assertSee('Removed by you · Confirmed entry')
            ->assertSee('View logbook entry')
            ->assertDontSee('Log flight');

        $this->assertSame(ScheduleDisposition::Removed, $leg->fresh()->disposition);
        $this->assertTrue($entry->fresh()->leg->is($leg));
        $this->assertModelExists($input);
        $this->assertSame(0, $user->pilotFlightLegs()->active()->count());
        $ics = str_replace("\r\n ", '', $this->actingAs($user)->get(route('schedule.calendar'))->getContent());
        $this->assertStringContainsString('UID:'.$leg->calendar_uid.'@crew-compass', $ics);
        $this->assertStringContainsString('STATUS:CANCELLED', $ics);

        $this->schedule($user)->call('restore', 'leg:'.$leg->public_id, 2)->assertHasNoErrors();

        $this->assertSame(ScheduleDisposition::Proposed, $leg->fresh()->disposition);
        $this->assertSame(
            [ScheduleCorrectionAction::Restored, ScheduleCorrectionAction::Removed],
            $leg->corrections()->pluck('action')->all(),
        );
    }

    public function test_a_later_roster_does_not_reinstate_duplicate_or_cancel_a_removed_assignment(): void
    {
        $user = User::factory()->create();
        $this->importRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00')]);
        $removed = $user->pilotFlightLegs()->sole();
        $omitted = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '900', 'flight_designator' => 'K4 900', 'scheduled_departure_at' => '2026-12-03 18:00:00']);
        $omitted->update(['disposition' => ScheduleDisposition::Removed]);
        $this->schedule($user)->call('remove', 'leg:'.$removed->public_id, 1)->assertHasNoErrors();

        $this->importRoster($user, [
            $this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00', 'N773CK'),
            $this->flightEvent('K4 256', 'YHM', 'ANC', '2026-12-04T15:00:00+00:00', '2026-12-04T21:30:00+00:00'),
        ], complete: true, expect: fn (Testable $review) => $review
            ->assertSee('You removed this assignment from your schedule. Apply this item only to restore it.')
            ->assertDontSee('Not in this source'));

        $this->assertSame(ScheduleDisposition::Removed, $removed->fresh()->disposition);
        $this->assertNull($removed->fresh()->tail_number);
        $this->assertSame(ScheduleDisposition::Removed, $omitted->fresh()->disposition);
        $this->assertSame(1, $user->pilotFlightLegs()->where('flight_number', '255')->count());
        $pending = ScheduleObservation::query()->pendingReview()->sole();

        $this->schedule($user)->call('resolve', $pending->id, 'leg:'.$removed->public_id)->assertHasNoErrors();

        $removed->refresh();
        $this->assertSame(ScheduleDisposition::Scheduled, $removed->disposition);
        $this->assertSame('N773CK', $removed->tail_number);
        $this->assertSame(['disposition' => ['from' => 'removed', 'to' => 'scheduled']], $removed->corrections()->first()->changes);
    }

    public function test_a_later_roster_that_disagrees_with_a_correction_waits_for_review_until_the_pilot_applies_it(): void
    {
        $user = User::factory()->create();
        $this->importRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00')]);
        $leg = $user->pilotFlightLegs()->sole();
        $this->schedule($user)->call('edit', 'leg:'.$leg->public_id)
            ->set('correction.scheduled_departure_at', '2026-12-03T16:00')->call('saveCorrection')->assertHasNoErrors();

        $this->importRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00', 'N773CK')],
            expect: fn (Testable $review) => $review
                ->assertSee('Differs from your correction: Departure Dec 3 16:00Z (yours) vs Dec 3 15:00Z (this import).')
                ->assertSee('corrected by you'));

        $this->assertSame('2026-12-03 16:00', $leg->fresh()->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertNull($leg->fresh()->tail_number);

        $this->importRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T17:00:00+00:00', '2026-12-03T23:30:00+00:00')],
            decisions: [$this->legKey('2026-12-03T17:00:00+00:00') => 'leg:'.$leg->public_id]);

        $leg->refresh();
        $this->assertSame('2026-12-03 17:00', $leg->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertNull($leg->corrected_fields);
        $accepted = $leg->corrections()->first();
        $this->assertSame(ScheduleCorrectionAction::ImportAccepted, $accepted->action);
        $this->assertSame(['scheduled_departure_at' => ['from' => '2026-12-03T16:00Z', 'to' => '2026-12-03T17:00Z']], $accepted->changes);
        $this->assertNotNull($accepted->schedule_import_id);
    }

    public function test_a_later_roster_that_confirms_a_correction_applies_and_settles_it(): void
    {
        $user = User::factory()->create();
        $this->importRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T15:00:00+00:00', '2026-12-03T21:30:00+00:00')]);
        $leg = $user->pilotFlightLegs()->sole();
        $this->schedule($user)->call('edit', 'leg:'.$leg->public_id)
            ->set('correction.scheduled_departure_at', '2026-12-03T16:00')->call('saveCorrection')->assertHasNoErrors();

        $this->importRoster($user, [$this->flightEvent('K4 255', 'ANC', 'YHM', '2026-12-03T16:00:00+00:00', '2026-12-03T21:30:00+00:00', 'N773CK')]);

        $leg->refresh();
        $this->assertSame('N773CK', $leg->tail_number);
        $this->assertNull($leg->corrected_fields);
        $this->assertSame(0, ScheduleObservation::query()->pendingReview()->count());
    }

    public function test_another_pilots_assignment_cannot_be_corrected_removed_or_restored(): void
    {
        $leg = PilotFlightLeg::factory()->create();
        $removed = PilotFlightLeg::factory()->create(['disposition' => ScheduleDisposition::Removed]);
        $intruder = User::factory()->create();

        $this->schedule($intruder)->call('edit', 'leg:'.$leg->public_id)->assertNotFound();
        $this->schedule($intruder)->call('remove', 'leg:'.$leg->public_id, 1)->assertNotFound();
        $this->schedule($intruder)->call('restore', 'leg:'.$removed->public_id, 1)->assertNotFound();

        $this->assertSame(ScheduleDisposition::Scheduled, $leg->fresh()->disposition);
        $this->assertSame(ScheduleDisposition::Removed, $removed->fresh()->disposition);
        $this->assertSame(0, ScheduleCorrection::query()->count());
    }

    public function test_pilots_outside_the_schedule_cohort_cannot_remove_their_assignments(): void
    {
        $leg = PilotFlightLeg::factory()->create();
        $pilot = User::query()->findOrFail($leg->user_id);
        $schedule = $this->schedule($pilot);
        config(['features.pilot_schedule.for_all_users' => false]);

        $schedule->call('remove', 'leg:'.$leg->public_id, 1)->assertForbidden();

        $this->assertSame(ScheduleDisposition::Scheduled, $leg->fresh()->disposition);
    }

    private function schedule(User $user): Testable
    {
        return Livewire::actingAs($user)->test(PilotSchedule::class)->set('month', '2026-12');
    }

    /**
     * Saves roster events through the import review as the pilot would.
     *
     * @param  list<array<string, mixed>>  $events
     * @param  array<string, string>  $decisions
     * @param  (callable(Testable): mixed)|null  $expect
     */
    private function importRoster(User $user, array $events, bool $complete = false, array $decisions = [], ?callable $expect = null): void
    {
        $this->actingAs($user);
        $parseKey = (string) Str::ulid();
        app(EngineResultCache::class)->putEvidence($parseKey, ['events' => $events, 'failed_file_count' => 0, 'source' => 'pdf']);
        $review = Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $parseKey])
            ->set('complete', $complete)->set('decisions', $decisions);

        if ($expect !== null) {
            $expect($review);
        }

        $review->call('apply')->assertHasNoErrors();
    }

    private function legKey(string $start): string
    {
        $startsAt = CarbonImmutable::parse($start)->utc();

        return 'leg:'.$startsAt->format('Ymd\THi').':'.substr(hash('sha256', implode('|', ['K4 255', 'ANC', 'YHM'])), 0, 12);
    }

    /**
     * @return array<string, mixed>
     */
    private function flightEvent(string $flight, string $origin, string $destination, string $start, string $end, ?string $tail = null): array
    {
        return [
            'type' => 'flight',
            'title' => $flight.' '.$origin.'-'.$destination,
            'start' => $start,
            'end' => $end,
            'metadata' => array_filter(['flight_number' => $flight, 'origin' => $origin, 'destination' => $destination, 'tail_number' => $tail]),
        ];
    }
}
