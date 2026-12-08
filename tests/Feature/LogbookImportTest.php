<?php

namespace Tests\Feature;

use App\Enums\LogbookEntryKind;
use App\Enums\LogbookEntrySource;
use App\Enums\LogbookImportOutcome;
use App\Livewire\LogbookImportReview;
use App\Livewire\LogbookImportUpload;
use App\Models\LogbookEntry;
use App\Models\LogbookImport;
use App\Models\LogbookSourceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class LogbookImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = [' flight_key ', 'flight_flightDate', 'flight_flightNumber', 'flight_from', 'flight_to', 'aircraft_aircraftID', 'aircraftType_type', 'aircraftType_selectedCategory', 'flight_type', 'flight_actualDepartureTime', 'flight_takeoffTime', 'flight_landingTime', 'flight_actualArrivalTime', 'flight_totalTime', 'flight_pic', 'flight_night', 'flight_simulator', 'flight_ground', 'flight_dayLandings', 'flight_pilotFlyingCapacity', 'flight_legCount', 'flight_remarks', 'flight_customNote1 '];

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
    }

    public function test_the_preview_accounts_for_every_record_without_shifting_fields(): void
    {
        $user = User::factory()->create();
        LogbookEntry::factory()->for($user)->confirmed(['flight_date' => '2026-11-07', 'flight_number' => '300', 'origin' => 'PANC', 'destination' => 'KORD'])->create(['flight_date' => '2026-11-07']);

        $records = [...$this->records(), $this->record(['flight_key' => 'I', 'flight_flightDate' => '2026-11-07', 'flight_flightNumber' => 'CKS300', 'flight_from' => 'PANC', 'flight_to' => 'KORD', 'flight_totalTime' => '5.0'])];
        $import = $this->preview($user, $this->export($records));

        $this->assertSame(12, $import->record_count);
        $this->assertSame(12, $import->rows()->count());
        $this->assertEquals(['new' => 5, 'duplicate' => 1, 'needs_review' => 4, 'invalid' => 1, 'possible_match' => 1], $import->summary['preview']);

        $first = $import->rows()->where('record_number', 1)->sole();
        $this->assertSame(LogbookImportOutcome::New, $first->outcome);
        $this->assertSame("Line one\n\"Quoted\"\tafter tab", $first->normalized['attributes']['remarks']);
        $this->assertSame(['aircraftType_selectedCategory' => 'Airplane', 'flight_customNote1' => 'kept'], $first->normalized['evidence']);
        $this->assertStringNotContainsString('Quoted', $first->getRawOriginal('normalized'));
        $this->assertSame(LogbookImportOutcome::NeedsReview, $import->rows()->where('record_number', 5)->sole()->outcome);
        $this->assertSame(LogbookImportOutcome::Invalid, $import->rows()->where('record_number', 6)->sole()->outcome);
        $this->assertSame(LogbookImportOutcome::Duplicate, $import->rows()->where('record_number', 9)->sole()->outcome);
        $this->assertSame(LogbookImportOutcome::PossibleMatch, $import->rows()->where('record_number', 12)->sole()->outcome);

        Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $import->public_id])
            ->assertSeeHtml('data-outcome-count="needs_review"')
            ->assertSee('The record covers more than one leg')
            ->assertSee('This record key appears more than once in the file with different values.')
            ->assertSee('The flight date is missing or is not YYYY-MM-DD.')
            ->assertSee('2 other fields kept privately')
            ->assertSee('Selected · 5')
            ->assertSee('Flight 3 · 8:54')
            ->assertSee('Simulator 1 · 4:00');
    }

    public function test_applying_selected_records_creates_confirmed_entries_and_reports_totals(): void
    {
        $user = User::factory()->create();
        $import = $this->preview($user, $this->export($this->records()));

        Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $import->public_id])
            ->call('apply')
            ->assertHasNoErrors()
            ->assertSee('Import applied: 5 added, 0 amended, 0 already imported')
            ->assertSee('Flight 0:00 → 8:54');

        $this->assertSame(5, $user->logbookEntries()->confirmed()->count());
        $flight = LogbookSourceRecord::query()->where('external_key', 'A')->sole()->entry->currentRevision;
        $this->assertSame(LogbookEntrySource::LogTenImport, $flight->source);
        $this->assertSame('2026-11-01 22:40', $flight->out_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-02 05:22', $flight->in_at->format('Y-m-d H:i'));
        $this->assertSame(24120, $flight->total_seconds);
        $this->assertSame(0, $flight->night_seconds);
        $this->assertTrue($flight->pilot_flying);
        $this->assertSame('CKS 255', $flight->flight_designator);
        $this->assertSame(['logten' => ['aircraftType_selectedCategory' => 'Airplane', 'flight_customNote1' => 'kept'], 'import' => $import->public_id, 'record' => 1], $flight->source_evidence);
        $simulator = LogbookSourceRecord::query()->where('external_key', 'B')->sole()->entry->currentRevision;
        $this->assertSame(LogbookEntryKind::Simulator, $simulator->kind);
        $this->assertSame(14400, $simulator->total_seconds);
        $this->assertSame(LogbookEntryKind::Ground, LogbookSourceRecord::query()->where('external_key', 'C')->sole()->entry->kind);
        $this->assertSame(4, LogbookSourceRecord::query()->count());
    }

    public function test_reuploading_reopens_the_import_and_a_changed_export_amends_only_what_the_pilot_selects(): void
    {
        $user = User::factory()->create();
        $original = $this->preview($user, $this->export($this->records()));
        Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $original->public_id])->call('apply');

        $this->assertTrue($this->preview($user, $this->export($this->records()))->is($original));
        Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $original->public_id])
            ->assertSee('Selected · 0')
            ->call('apply')
            ->assertSee('Import applied: 0 added');
        $this->assertSame(5, $user->logbookEntries()->count());

        $records = $this->records();

        foreach ([0, 8] as $index) {
            $records[$index]['flight_totalTime'] = '6.80';
            $records[$index]['flight_remarks'] = '';
        }

        $changed = $this->preview($user, $this->export($records));

        $this->assertFalse($changed->is($original));
        $this->assertSame(LogbookImportOutcome::Changed, $changed->rows()->where('record_number', 1)->sole()->outcome);
        $this->assertSame(LogbookImportOutcome::Duplicate, $changed->rows()->where('record_number', 2)->sole()->outcome);

        $this->assertSame(LogbookImportOutcome::PossibleMatch, $changed->rows()->where('record_number', 8)->sole()->outcome);

        Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $changed->public_id])
            ->assertSee('Selected · 0')
            ->call('selectOutcome', 'changed')
            ->assertSee('Selected · 1')
            ->call('apply')
            ->assertSee('Import applied: 0 added, 1 amended');

        $entry = LogbookSourceRecord::query()->where('external_key', 'A')->sole()->entry;
        $this->assertSame(2, $entry->currentRevision->number);
        $this->assertSame(24480, $entry->currentRevision->total_seconds);
        $this->assertSame("Line one\n\"Quoted\"\tafter tab", $entry->currentRevision->remarks);
        $this->assertStringStartsWith('Updated from LogTen Pro import', $entry->currentRevision->amendment_reason);
        $this->assertSame(24120, $entry->currentRevision->previousRevision->total_seconds);
    }

    public function test_local_clock_times_convert_from_the_chosen_zone_and_only_repeated_times_stay_in_review(): void
    {
        $user = User::factory()->create();
        $import = $this->preview($user, $this->export([
            $this->record(['flight_key' => 'L1', 'flight_flightDate' => '2026-11-01', 'flight_actualDepartureTime' => '10:00', 'flight_actualArrivalTime' => '12:30', 'flight_totalTime' => '2.5']),
            $this->record(['flight_key' => 'L2', 'flight_flightDate' => '2026-11-01', 'flight_actualDepartureTime' => '01:30', 'flight_totalTime' => '1.0']),
            $this->record(['flight_key' => 'L3', 'flight_flightDate' => '2026-03-08', 'flight_actualDepartureTime' => '03:30', 'flight_actualArrivalTime' => '05:00', 'flight_totalTime' => '1.5']),
        ]), 'America/Anchorage');

        $this->assertSame('2026-11-01 19:00:00', $import->rows()->where('record_number', 1)->sole()->normalized['attributes']['out_at']);
        $ambiguous = $import->rows()->where('record_number', 2)->sole();
        $this->assertSame(LogbookImportOutcome::NeedsReview, $ambiguous->outcome);
        $this->assertStringContainsString('occurs twice on 2026-11-01', $ambiguous->reasons[0]);
        $afterSpringForward = $import->rows()->where('record_number', 3)->sole();
        $this->assertSame($import->rows()->where('record_number', 1)->sole()->outcome, $afterSpringForward->outcome);
        $this->assertSame('2026-03-08 11:30:00', $afterSpringForward->normalized['attributes']['out_at']);
    }

    public function test_repeat_imports_start_with_the_last_preview_settings_and_can_change_them(): void
    {
        $user = User::factory()->create();
        LogbookImport::factory()->for($user)->create([
            'source_logbook' => 'Flying log',
            'time_basis' => 'America/Anchorage',
        ]);
        LogbookImport::factory()->create(['source_logbook' => 'Another pilot']);

        Livewire::actingAs($user)->test(LogbookImportUpload::class)
            ->assertSet('sourceLogbook', 'Flying log')
            ->assertSet('timeBasis', 'America/Anchorage')
            ->set('sourceLogbook', 'Training log')
            ->set('timeBasis', 'UTC')
            ->set('export', $this->export([$this->record(['flight_key' => 'T1'])]))
            ->call('preview')
            ->assertHasNoErrors();

        Livewire::actingAs($user)->test(LogbookImportUpload::class)
            ->assertSet('sourceLogbook', 'Training log')
            ->assertSet('timeBasis', 'UTC');
    }

    public function test_a_record_with_the_wrong_field_count_blocks_the_import(): void
    {
        $user = User::factory()->create();
        $content = $this->export([$this->record(['flight_key' => 'W1'])])->getContent()."W2\t2026-11-01\textra\n";
        $import = $this->preview($user, UploadedFile::fake()->createWithContent('export.txt', $content));

        Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $import->public_id])
            ->assertSee('record boundaries are uncertain')
            ->call('apply')
            ->assertHasErrors(['apply']);

        $this->assertSame(0, $user->logbookEntries()->count());
    }

    public function test_unrecognized_files_are_rejected_and_imports_are_private(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(LogbookImportUpload::class)
            ->set('export', UploadedFile::fake()->createWithContent('export.txt', "name\tvalue\nA\tB\n"))
            ->call('preview')
            ->assertHasErrors(['export']);

        Livewire::actingAs($user)->test(LogbookImportUpload::class)
            ->set('export', UploadedFile::fake()->createWithContent('export.txt', "flight_flightDate\tflight_flightDate \n2026-11-01\t2026-11-01\n"))
            ->call('preview')
            ->assertHasErrors(['export']);

        $theirs = LogbookImport::factory()->create();
        $this->actingAs($user)->get(route('logbook.imports.show', $theirs->public_id))->assertNotFound();
        $this->assertDatabaseCount('logbook_imports', 1);
    }

    private function preview(User $user, UploadedFile $file, string $timeBasis = 'UTC'): LogbookImport
    {
        Livewire::actingAs($user)->test(LogbookImportUpload::class)
            ->set('export', $file)
            ->set('timeBasis', $timeBasis)
            ->call('preview')
            ->assertHasNoErrors();

        return $user->logbookImports()->latest('id')->firstOrFail();
    }

    /**
     * @return list<array<string, string>>
     */
    private function records(): array
    {
        return [
            $this->record(['flight_key' => 'A', 'flight_flightDate' => '2026-11-01', 'flight_flightNumber' => 'CKS255', 'flight_from' => 'PANC', 'flight_to' => 'CYHM', 'aircraft_aircraftID' => 'N773CK', 'aircraftType_type' => 'B744', 'aircraftType_selectedCategory' => 'Airplane',
                'flight_actualDepartureTime' => '22:40', 'flight_takeoffTime' => '22:55', 'flight_landingTime' => '05:10', 'flight_actualArrivalTime' => '05:22', 'flight_totalTime' => '6.70', 'flight_pic' => '6.70', 'flight_night' => '0', 'flight_dayLandings' => '1', 'flight_pilotFlyingCapacity' => '1',
                'flight_remarks' => "Line one\n\"Quoted\"\tafter tab", 'flight_customNote1' => 'kept']),
            $this->record(['flight_key' => 'B', 'flight_flightDate' => '2026-11-02', 'aircraftType_type' => 'B744SIM', 'aircraftType_selectedCategory' => 'Simulator', 'flight_type' => '3', 'flight_simulator' => '4.00']),
            $this->record(['flight_key' => 'C', 'flight_flightDate' => '2026-11-03', 'flight_ground' => '1.5']),
            $this->record(['flight_key' => 'D', 'flight_flightDate' => '2026-11-04']),
            $this->record(['flight_key' => 'E', 'flight_flightDate' => '2026-11-04', 'flight_totalTime' => '2.0', 'flight_legCount' => '2']),
            $this->record(['flight_key' => 'F', 'flight_flightDate' => '11/05/2026', 'flight_totalTime' => '1.0']),
            $this->record(['flight_key' => 'G', 'flight_flightDate' => '2026-11-05', 'flight_takeoffTime' => '08:00', 'flight_landingTime' => '09:12', 'flight_totalTime' => '1.2']),
            $this->record(['flight_flightDate' => '2026-11-06', 'flight_totalTime' => '1.0']),
            $this->record(['flight_key' => 'A', 'flight_flightDate' => '2026-11-01', 'flight_flightNumber' => 'CKS255', 'flight_from' => 'PANC', 'flight_to' => 'CYHM', 'aircraft_aircraftID' => 'N773CK', 'aircraftType_type' => 'B744', 'aircraftType_selectedCategory' => 'Airplane',
                'flight_actualDepartureTime' => '22:40', 'flight_takeoffTime' => '22:55', 'flight_landingTime' => '05:10', 'flight_actualArrivalTime' => '05:22', 'flight_totalTime' => '6.70', 'flight_pic' => '6.70', 'flight_night' => '0', 'flight_dayLandings' => '1', 'flight_pilotFlyingCapacity' => '1',
                'flight_remarks' => "Line one\n\"Quoted\"\tafter tab", 'flight_customNote1' => 'kept']),
            $this->record(['flight_key' => 'H', 'flight_flightDate' => '2026-11-06', 'flight_totalTime' => '1.0']),
            $this->record(['flight_key' => 'H', 'flight_flightDate' => '2026-11-06', 'flight_totalTime' => '1.5']),
        ];
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function record(array $values): array
    {
        return [...array_fill_keys(array_map('trim', self::HEADERS), ''), 'flight_legCount' => '1', ...$values];
    }

    /**
     * Builds a UTF-8 export with a byte-order mark, CRLF line endings, and quoted fields.
     *
     * @param  list<array<string, string>>  $records
     */
    private function export(array $records): UploadedFile
    {
        $line = static fn (array $fields): string => implode("\t", array_map(
            static fn (string $field): string => preg_match('/[\t"\r\n]/', $field) === 1 ? '"'.str_replace('"', '""', $field).'"' : $field,
            $fields,
        ))."\r\n";
        $content = "\xEF\xBB\xBF".$line(self::HEADERS);

        foreach ($records as $record) {
            $content .= $line(array_map(static fn (string $header): string => $record[trim($header)], self::HEADERS));
        }

        return UploadedFile::fake()->createWithContent('export.txt', $content);
    }
}
