<?php

namespace Tests\Feature;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Enums\LogbookDuplicateDecision;
use App\Enums\LogbookEntrySource;
use App\Enums\LogbookImportOutcome;
use App\Livewire\Logbook;
use App\Livewire\LogbookEntryEditor;
use App\Livewire\LogbookImportReview;
use App\Livewire\LogbookImportUpload;
use App\Livewire\PayAudit;
use App\Models\LogbookDuplicateReview;
use App\Models\LogbookEntry;
use App\Models\LogbookEntryRevision;
use App\Models\LogbookImport;
use App\Models\LogbookSourceRecord;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Infrastructure\AirportCodeCache;
use App\Services\Logbook\LogbookTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LogbookReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['flight_key', 'flight_flightDate', 'flight_flightNumber', 'flight_from', 'flight_to', 'aircraft_aircraftID', 'flight_actualDepartureTime', 'flight_actualArrivalTime', 'flight_totalTime', 'flight_legCount'];

    /** The Dec 3 flight as logged from the schedule: IATA codes and the K4 designator. */
    private const SCHEDULED_ENTRY = [
        'flight_date' => '2026-12-03', 'carrier' => 'K4', 'flight_number' => '241', 'flight_suffix' => null, 'flight_designator' => 'K4 241',
        'origin' => 'HKG', 'destination' => 'ANC', 'tail_number' => 'N773CK',
        'out_at' => '2026-12-03 06:00:00', 'in_at' => '2026-12-03 15:54:00', 'total_seconds' => 35640,
    ];

    /** The same flight as LogTen Pro recorded it: ICAO codes, CKS designator, and two minutes' different actuals. */
    private const LOGTEN_ENTRY = [
        'flight_date' => '2026-12-03', 'carrier' => 'CKS', 'flight_number' => '241', 'flight_suffix' => null, 'flight_designator' => 'CKS241',
        'origin' => 'VHHH', 'destination' => 'PANC', 'tail_number' => 'N773CK',
        'out_at' => '2026-12-03 06:02:00', 'in_at' => '2026-12-03 15:54:00', 'total_seconds' => 35520, 'source' => LogbookEntrySource::LogTenImport,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
    }

    public function test_the_same_flight_in_iata_and_icao_codes_under_both_airline_codes_is_flagged_with_its_differences(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $this->entry($user, self::SCHEDULED_ENTRY);
        $this->entry($user, self::LOGTEN_ENTRY);

        Livewire::actingAs($user)->test(Logbook::class)
            ->assertSeeHtml('data-logbook-duplicates="1"')
            ->assertSee('Same UTC date, same flight under the other airline code, same route in IATA and ICAO codes, same aircraft, actual times overlap.')
            ->assertSeeHtml('data-match-field="route" data-match-state="equivalent"')
            ->assertSeeHtml('data-match-field="times" data-match-state="differs"')
            ->assertSeeHtml('data-match-field="total" data-match-state="differs"')
            ->assertSee('Imported from LogTen Pro · revision 1');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function separateFlights(): array
    {
        $untimed = ['out_at' => null, 'in_at' => null];

        return [
            'a different route the same day' => [[...self::SCHEDULED_ENTRY, ...$untimed, 'origin' => 'ANC', 'destination' => 'ORD']],
            'actual times that do not overlap' => [[...self::SCHEDULED_ENTRY, 'out_at' => '2026-12-03 17:00:00', 'in_at' => '2026-12-03 23:00:00']],
            'a different flight suffix' => [[...self::SCHEDULED_ENTRY, ...$untimed, 'flight_suffix' => '2', 'flight_designator' => 'K4 241-2']],
            'only the flight number in common' => [[...self::SCHEDULED_ENTRY, ...$untimed, 'origin' => null, 'destination' => null, 'tail_number' => null]],
            'the same flight the next day' => [[...self::SCHEDULED_ENTRY, ...$untimed, 'flight_date' => '2026-12-04']],
            'unresolved airport codes without actual times' => [[...self::LOGTEN_ENTRY, ...$untimed]],
        ];
    }

    /**
     * @param  array<string, mixed>  $other
     */
    #[DataProvider('separateFlights')]
    public function test_separate_flights_are_not_flagged(array $other): void
    {
        $user = User::factory()->create();
        $this->entry($user, self::SCHEDULED_ENTRY);
        $this->entry($user, $other);

        Livewire::actingAs($user)->test(Logbook::class)
            ->assertDontSeeHtml('data-logbook-duplicates');
    }

    public function test_unresolved_airport_codes_are_flagged_as_not_verified_when_actual_times_overlap(): void
    {
        $user = User::factory()->create();
        $this->entry($user, self::SCHEDULED_ENTRY);
        $this->entry($user, self::LOGTEN_ENTRY);

        Livewire::actingAs($user)->test(Logbook::class)
            ->assertSeeHtml('data-logbook-duplicates="1"')
            ->assertSeeHtml('data-match-field="route" data-match-state="unverified"');
    }

    public function test_keeping_one_entry_leaves_the_duplicate_and_its_history_uncounted_until_it_is_restored(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $leg = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '241', 'flight_designator' => 'K4 241', 'origin' => 'HKG', 'destination' => 'ANC']);
        $kept = $this->entry($user, self::LOGTEN_ENTRY);
        $duplicate = $this->entry($user, self::SCHEDULED_ENTRY, $leg);

        Livewire::actingAs($user)->test(Logbook::class)
            ->call('markDuplicate', $duplicate->public_id, $kept->public_id, $duplicate->current_revision_id, $kept->current_revision_id)
            ->assertHasNoErrors()
            ->assertDontSeeHtml('data-logbook-duplicates')
            ->assertSee('Duplicate · not counted');

        $this->assertSame($kept->id, $duplicate->fresh()->duplicate_of_entry_id);
        $this->assertSame(1, $duplicate->revisions()->count());
        $this->assertSame($leg->id, $kept->fresh()->pilot_flight_leg_id);
        $this->assertNull($duplicate->fresh()->pilot_flight_leg_id);
        $this->assertSame(1, app(LogbookTotals::class)->forUser($user)['flight']['entries']);
        $this->assertDatabaseHas('logbook_duplicate_reviews', ['logbook_entry_id' => $duplicate->id, 'other_entry_id' => $kept->id, 'decision' => 'duplicate', 'moved_leg_id' => $leg->id]);

        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $duplicate->public_id])
            ->assertSee('Marked as a duplicate · not counted')
            ->call('restoreDuplicate')
            ->assertHasNoErrors();

        $this->assertNull($duplicate->fresh()->duplicate_of_entry_id);
        $this->assertSame($leg->id, $duplicate->fresh()->pilot_flight_leg_id);
        $this->assertNull($kept->fresh()->pilot_flight_leg_id);
        $this->assertSame(2, app(LogbookTotals::class)->forUser($user)['flight']['entries']);
        $this->assertSame([LogbookDuplicateDecision::Duplicate, LogbookDuplicateDecision::Restored], LogbookDuplicateReview::query()->orderBy('id')->pluck('decision')->all());
    }

    public function test_separate_flights_stop_being_flagged_and_both_count(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $first = $this->entry($user, self::SCHEDULED_ENTRY);
        $second = $this->entry($user, self::LOGTEN_ENTRY);

        Livewire::actingAs($user)->test(Logbook::class)
            ->call('markSeparate', $second->public_id, $first->public_id, $second->current_revision_id, $first->current_revision_id)
            ->assertHasNoErrors()
            ->assertDontSeeHtml('data-logbook-duplicates');

        $this->assertDatabaseHas('logbook_duplicate_reviews', ['logbook_entry_id' => $first->id, 'other_entry_id' => $second->id, 'decision' => 'separate']);
        $this->assertSame(2, app(LogbookTotals::class)->forUser($user)['flight']['entries']);
    }

    public function test_a_decision_about_an_entry_amended_since_it_was_shown_is_refused(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $first = $this->entry($user, self::SCHEDULED_ENTRY);
        $second = $this->entry($user, self::LOGTEN_ENTRY);
        $shownRevision = $first->current_revision_id;
        $amended = LogbookEntryRevision::factory()->for($first, 'entry')->create([...self::SCHEDULED_ENTRY, 'number' => 2, 'previous_revision_id' => $shownRevision]);
        $first->forceFill(['current_revision_id' => $amended->id])->save();

        Livewire::actingAs($user)->test(Logbook::class)
            ->call('markDuplicate', $first->public_id, $second->public_id, $shownRevision, $second->current_revision_id)
            ->assertHasErrors(['duplicates' => 'One of these entries changed since you reviewed it. Review the pair again.']);

        $this->assertNull($first->fresh()->duplicate_of_entry_id);
        $this->assertDatabaseCount('logbook_duplicate_reviews', 0);
    }

    public function test_another_pilots_entries_cannot_be_marked(): void
    {
        $owner = User::factory()->create();
        $first = $this->entry($owner, self::SCHEDULED_ENTRY);
        $second = $this->entry($owner, self::LOGTEN_ENTRY);
        $intruder = User::factory()->create();

        Livewire::actingAs($intruder)->test(Logbook::class)
            ->call('markDuplicate', $first->public_id, $second->public_id, $first->current_revision_id, $second->current_revision_id)
            ->assertNotFound();
        Livewire::actingAs($intruder)->test(Logbook::class)
            ->call('markSeparate', $first->public_id, $second->public_id, $first->current_revision_id, $second->current_revision_id)
            ->assertNotFound();

        $this->assertNull($first->fresh()->duplicate_of_entry_id);
        $this->assertDatabaseCount('logbook_duplicate_reviews', 0);
    }

    public function test_the_period_report_and_pay_audit_say_when_their_dates_have_unresolved_duplicates(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        $user = User::factory()->create();
        $this->knownAirports();
        $this->entry($user, self::SCHEDULED_ENTRY);
        $this->entry($user, self::LOGTEN_ENTRY);

        $this->actingAs($user)->get(route('reports.flight-time', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))
            ->assertOk()
            ->assertSee('1 possible duplicate pair in these dates. Until you review it, one flight may be counted twice.');
        $this->get(route('reports.flight-time', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
            ->assertOk()
            ->assertDontSee('possible duplicate pair');
        Livewire::actingAs($user)->withQueryParams(['mode' => 'exact_dates', 'from' => '2026-12-01', 'to' => '2026-12-05', 'cutoff' => '2026-12-04'])->test(PayAudit::class)
            ->assertSeeHtml('data-duplicates-notice="1"');
    }

    public function test_an_imported_possible_duplicate_can_be_matched_to_the_existing_entry_without_changing_it(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $existing = $this->entry($user, self::SCHEDULED_ENTRY);
        $file = $this->export([$this->logTenRecord()]);
        $import = $this->preview($user, $file);
        $row = $import->rows()->sole();

        $this->assertSame(LogbookImportOutcome::PossibleMatch, $row->outcome);
        $this->assertSame([$existing->id], $row->normalized['matches']);

        $this->review($user, $import)
            ->assertSeeHtml('data-import-candidate="'.$existing->public_id.'"')
            ->assertSee('Same UTC date, same flight under the other airline code, same route in IATA and ICAO codes, same aircraft, actual times overlap.')
            ->call('matchToEntry', $row->id, $existing->public_id, $existing->current_revision_id)
            ->assertHasNoErrors();

        $this->assertSame(1, $existing->revisions()->count());
        $this->assertSame(1, $user->logbookEntries()->count());
        $this->assertSame('linked', $row->fresh()->applied_outcome);
        $this->assertSame($existing->id, LogbookSourceRecord::query()->where('external_key', 'K1')->sole()->logbook_entry_id);
        $this->assertSame(LogbookImportOutcome::Changed, $this->preview($user, $this->export([$this->logTenRecord(['flight_totalTime' => '9.90'])]))->rows()->sole()->outcome);
    }

    public function test_matching_an_import_with_its_values_amends_the_entry_and_keeps_the_earlier_revision(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $existing = $this->entry($user, self::SCHEDULED_ENTRY);
        $import = $this->preview($user, $this->export([$this->logTenRecord()]));
        $row = $import->rows()->sole();

        $this->review($user, $import)
            ->call('matchToEntry', $row->id, $existing->public_id, $existing->current_revision_id, true)
            ->assertHasNoErrors();

        $current = $existing->fresh()->currentRevision;
        $this->assertSame(2, $current->number);
        $this->assertSame($existing->current_revision_id, $current->previous_revision_id);
        $this->assertSame('2026-12-03 06:02', $current->out_at->format('Y-m-d H:i'));
        $this->assertSame('VHHH', $current->origin);
        $this->assertSame(LogbookEntrySource::LogTenImport, $current->source);
        $this->assertSame('amended', $row->fresh()->applied_outcome);
    }

    public function test_an_import_match_is_refused_for_another_pilots_entry_or_a_changed_entry(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $existing = $this->entry($user, self::SCHEDULED_ENTRY);
        $theirs = $this->entry(User::factory()->create(), self::SCHEDULED_ENTRY);
        $import = $this->preview($user, $this->export([$this->logTenRecord()]));
        $row = $import->rows()->sole();

        $this->review($user, $import)
            ->call('matchToEntry', $row->id, $theirs->public_id, $theirs->current_revision_id)
            ->assertNotFound();
        $this->review($user, $import)
            ->call('matchToEntry', $row->id, $existing->public_id, $existing->current_revision_id + 100)
            ->assertHasErrors(['apply' => 'That entry changed since this preview. Reload the import and compare again.']);

        $this->assertNull($row->fresh()->applied_at);
        $this->assertDatabaseCount('logbook_source_records', 0);
    }

    public function test_an_import_does_not_update_an_entry_with_an_amendment_in_progress(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $existing = $this->entry($user, self::SCHEDULED_ENTRY);
        $existing->forceFill(['draft' => ['remarks' => 'unsaved amendment']])->save();
        $import = $this->preview($user, $this->export([$this->logTenRecord()]));

        $this->review($user, $import)
            ->call('matchToEntry', $import->rows()->sole()->id, $existing->public_id, $existing->current_revision_id, true)
            ->assertHasErrors(['apply' => 'That entry has an amendment in progress. Finish or discard it before updating the entry from this import.']);

        $this->assertSame(['remarks' => 'unsaved amendment'], $existing->fresh()->draft);
        $this->assertSame(1, $existing->revisions()->count());
    }

    public function test_entries_linked_to_different_scheduled_flights_cannot_be_marked_as_one(): void
    {
        $user = User::factory()->create();
        $first = $this->entry($user, self::SCHEDULED_ENTRY, PilotFlightLeg::factory()->for($user)->create());
        $second = $this->entry($user, self::LOGTEN_ENTRY, PilotFlightLeg::factory()->for($user)->create(['flight_number' => '241']));

        Livewire::actingAs($user)->test(Logbook::class)
            ->call('markDuplicate', $first->public_id, $second->public_id, $first->current_revision_id, $second->current_revision_id)
            ->assertHasErrors(['duplicates' => 'These entries are linked to different flights on your schedule, so they are separate flights. Unlink one first if that link is wrong.']);

        $this->assertNull($first->fresh()->duplicate_of_entry_id);
        $this->assertDatabaseCount('logbook_duplicate_reviews', 0);
    }

    public function test_a_new_import_record_links_to_its_one_scheduled_leg_unless_the_pilot_clears_it(): void
    {
        $user = User::factory()->create();
        $this->knownAirports();
        $outbound = PilotFlightLeg::factory()->for($user)->create();
        $inbound = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '256', 'flight_designator' => 'K4 256', 'origin' => 'YHM', 'destination' => 'ANC', 'service_date' => '2026-12-04', 'scheduled_departure_at' => '2026-12-04 02:00:00', 'scheduled_arrival_at' => '2026-12-04 08:00:00']);
        $import = $this->preview($user, $this->export([
            $this->logTenRecord(['flight_key' => 'OUT', 'flight_flightNumber' => 'CKS255', 'flight_from' => 'PANC', 'flight_to' => 'CYHM', 'flight_actualDepartureTime' => '15:10', 'flight_actualArrivalTime' => '21:40', 'flight_totalTime' => '6.5']),
            $this->logTenRecord(['flight_key' => 'IN', 'flight_flightDate' => '2026-12-04', 'flight_flightNumber' => 'CKS256', 'flight_from' => 'CYHM', 'flight_to' => 'PANC', 'flight_actualDepartureTime' => '02:05', 'flight_actualArrivalTime' => '08:00', 'flight_totalTime' => '5.9']),
        ]));
        $inboundRow = $import->rows()->where('external_key', 'IN')->sole();

        $this->review($user, $import)
            ->assertSee('K4 255 · ANC–YHM · Dec 3, 2026 · Operating')
            ->assertSee('K4 256 · YHM–ANC · Dec 4, 2026 · Operating')
            ->set('linkLegs', array_values(array_diff($import->rows()->pluck('id')->all(), [$inboundRow->id])))
            ->call('apply')
            ->assertHasNoErrors();

        $this->assertSame($outbound->id, LogbookSourceRecord::query()->where('external_key', 'OUT')->sole()->entry->pilot_flight_leg_id);
        $this->assertNull(LogbookSourceRecord::query()->where('external_key', 'IN')->sole()->entry->pilot_flight_leg_id);
        $this->assertNull($inbound->fresh()->logbookEntry);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function entry(User $user, array $facts, ?PilotFlightLeg $leg = null): LogbookEntry
    {
        return LogbookEntry::factory()->for($user)->confirmed($facts)->create(['flight_date' => $facts['flight_date'], 'pilot_flight_leg_id' => $leg?->id])->fresh();
    }

    /**
     * Resolved airports in the cache, so IATA and ICAO codes are known to be equivalent and no
     * lookup leaves the test.
     */
    private function knownAirports(): void
    {
        Http::preventStrayRequests();

        foreach ([['HKG', 'VHHH'], ['ANC', 'PANC'], ['YHM', 'CYHM']] as [$iata, $icao]) {
            $airport = new AirportData(icao: $icao, iata: $iata, name: $iata.' Airport', city: $iata, state: null, country: 'XX');
            app(AirportCodeCache::class)->put(AirportResolution::found($iata, $airport));
            app(AirportCodeCache::class)->put(AirportResolution::found($icao, $airport));
        }
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function logTenRecord(array $values = []): array
    {
        return [
            'flight_key' => 'K1', 'flight_flightDate' => '2026-12-03', 'flight_flightNumber' => 'CKS241', 'flight_from' => 'VHHH', 'flight_to' => 'PANC',
            'aircraft_aircraftID' => 'N773CK', 'flight_actualDepartureTime' => '06:02', 'flight_actualArrivalTime' => '15:54', 'flight_totalTime' => '9.87', 'flight_legCount' => '1',
            ...$values,
        ];
    }

    /**
     * @param  list<array<string, string>>  $records
     */
    private function export(array $records): UploadedFile
    {
        $lines = [implode("\t", self::HEADERS)];

        foreach ($records as $record) {
            $lines[] = implode("\t", array_map(static fn (string $header): string => $record[$header] ?? '', self::HEADERS));
        }

        return UploadedFile::fake()->createWithContent('export.txt', implode("\n", $lines)."\n");
    }

    private function preview(User $user, UploadedFile $file): LogbookImport
    {
        Livewire::actingAs($user)->test(LogbookImportUpload::class)
            ->set('export', $file)
            ->set('timeBasis', 'UTC')
            ->call('preview')
            ->assertHasNoErrors();

        return $user->logbookImports()->latest('id')->firstOrFail();
    }

    private function review(User $user, LogbookImport $import): Testable
    {
        return Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $import->public_id]);
    }
}
