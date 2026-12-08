<?php

namespace Tests\Feature;

use App\Enums\LogbookEntryKind;
use App\Enums\LogbookEntrySource;
use App\Livewire\Logbook;
use App\Livewire\LogbookEntryEditor;
use App\Livewire\PilotSchedule;
use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntry;
use App\Models\LogbookImport;
use App\Models\LogbookImportRow;
use App\Models\LogbookSourceRecord;
use App\Models\PilotFlightLeg;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LogbookEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
    }

    public function test_a_manual_entry_is_drafted_then_confirmed_with_times_rolled_past_midnight(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(LogbookEntryEditor::class)
            ->set('form.flight_date', '2026-12-03')
            ->set('form.flight', 'k4 255')
            ->set('form.origin', 'anc')
            ->set('form.destination', 'yhm')
            ->set('form.out', '22:40')
            ->set('form.off', '2255')
            ->set('form.on', '05:10')
            ->set('form.in', '05:22')
            ->set('form.total', '6.7')
            ->set('form.pic', '6:42')
            ->set('form.day_landings', '0')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $entry = $user->logbookEntries()->sole();
        $this->assertFalse($entry->isConfirmed());
        $this->assertSame('22:40', $entry->draft['out']);
        $component->assertRedirect(route('logbook.entries.show', $entry->public_id));

        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $entry->public_id])
            ->assertSee('Draft')
            ->assertDontSee('differs from')
            ->call('confirm')
            ->assertHasNoErrors();

        $revision = $entry->fresh()->currentRevision;
        $this->assertSame(1, $revision->number);
        $this->assertSame(LogbookEntrySource::Manual, $revision->source);
        $this->assertSame('K4 255', $revision->flight_designator);
        $this->assertSame('ANC', $revision->origin);
        $this->assertSame('2026-12-03 22:40', $revision->out_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-04 05:10', $revision->on_at->format('Y-m-d H:i'));
        $this->assertSame(24120, $revision->total_seconds);
        $this->assertSame(24120, $revision->pic_seconds);
        $this->assertSame(0, $revision->day_landings);
        $this->assertNull($revision->night_landings);
        $this->assertNull($revision->pilot_flying);
        $this->assertNull($entry->fresh()->draft);
    }

    public function test_a_reported_total_that_differs_from_out_to_in_is_shown_and_both_are_kept(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(LogbookEntryEditor::class)
            ->set('form.flight_date', '2026-12-03')
            ->set('form.out', '10:00')
            ->set('form.in', '12:00')
            ->set('form.total', '2.5')
            ->assertSee('Total 2:30 differs from OUT to IN 2:00. Both values are kept.')
            ->call('confirm')
            ->assertHasNoErrors();

        $revision = $user->logbookEntries()->sole()->currentRevision;
        $this->assertSame(9000, $revision->total_seconds);
        $this->assertSame(7200, $revision->blockSeconds());
    }

    public function test_calculated_times_fill_blanks_from_actual_clocks_without_replacing_reported_values(): void
    {
        Livewire::actingAs(User::factory()->create())->test(LogbookEntryEditor::class)
            ->set('form.flight_date', '2026-12-03')
            ->assertDontSee('Use calculated times')
            ->set('form.out', '22:40')
            ->set('form.off', '22:55')
            ->set('form.on', '05:10')
            ->set('form.in', '05:22')
            ->set('form.total', '7:00')
            ->assertSee('Use calculated times')
            ->call('useCalculatedTimes')
            ->assertSet('form.total', '7:00')
            ->assertSet('form.air', '6:15')
            ->set('form.total', '')
            ->call('useCalculatedTimes')
            ->assertSet('form.total', '6:42')
            ->assertDontSee('Use calculated times');
    }

    public function test_invalid_times_and_implausible_spans_are_rejected(): void
    {
        Livewire::actingAs(User::factory()->create())->test(LogbookEntryEditor::class)
            ->set('form.flight_date', '2026-12-03')
            ->set('form.out', '25:00')
            ->set('form.total', 'six')
            ->call('confirm')
            ->assertHasErrors(['form.out' => 'regex', 'form.total' => 'regex'])
            ->set('form.out', '10:00')
            ->set('form.total', '')
            ->set('form.on', '09:00')
            ->set('form.in', '07:00')
            ->call('confirm')
            ->assertHasErrors(['form.in']);

        $this->assertDatabaseCount('logbook_entries', 0);
    }

    public function test_logging_a_scheduled_flight_prefills_labelled_details_and_marks_the_leg_flown(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['tail_number' => 'N700CK']);
        FlightReleaseRevision::factory()->linkedTo($leg)->create(['tail_number' => 'N773CK', 'aircraft_type' => 'B744']);

        $component = Livewire::actingAs($user)->withQueryParams(['leg' => $leg->public_id])->test(LogbookEntryEditor::class)
            ->assertSet('form.flight', 'K4 255')
            ->assertSet('form.origin', 'ANC')
            ->assertSet('form.tail_number', 'N773CK')
            ->assertSet('form.out', '')
            ->assertSee('From release')
            ->assertSee('Planned, not flown')
            ->assertSee('ETD 15:10Z');

        $component->set('form.out', '15:20')->set('form.in', '21:50')->call('confirm')->assertHasNoErrors();

        $entry = $user->logbookEntries()->sole();
        $this->assertTrue($entry->leg->is($leg));
        $this->assertSame(LogbookEntrySource::Schedule, $entry->currentRevision->source);
        $this->assertSame('2026-12-03 15:00:00', $leg->fresh()->scheduled_departure_at->format('Y-m-d H:i:s'));

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertSee('Flown')
            ->assertSee(route('logbook.entries.show', $entry->public_id), false);

        Livewire::actingAs($user)->withQueryParams(['leg' => $leg->public_id])->test(LogbookEntryEditor::class)
            ->assertRedirect(route('logbook.entries.show', $entry->public_id));
    }

    public function test_an_amendment_draft_leaves_totals_and_exports_on_the_confirmed_revision_until_confirmed(): void
    {
        $user = User::factory()->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed(['total_seconds' => 3600, 'tail_number' => 'N773CK'])->create();

        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $entry->public_id])
            ->set('form.total', '2:00')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertRedirect(route('logbook.entries.show', $entry->public_id));

        Livewire::actingAs($user)->test(Logbook::class)->assertSee('1:00')->assertSee('Amendment in progress');
        $this->assertStringContainsString(',1:00,1.00,', $this->actingAs($user)->get(route('logbook.export'))->streamedContent());

        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $entry->public_id])
            ->assertSet('form.total', '2:00')
            ->assertSeeInOrder(['Changes to confirm', 'Total', '1:00', '2:00'])
            ->assertSee('Add a note (optional)')
            ->call('confirm')
            ->assertHasNoErrors();

        $entry->refresh();
        $this->assertSame(2, $entry->currentRevision->number);
        $this->assertSame(7200, $entry->currentRevision->total_seconds);
        $this->assertNull($entry->currentRevision->amendment_reason);
        $this->assertSame(3600, $entry->currentRevision->previousRevision->total_seconds);
        $this->assertSame(2, $entry->revisions()->count());
        $this->assertNull($entry->draft);
        $this->assertStringContainsString(',2:00,2.00,', $this->actingAs($user)->get(route('logbook.export'))->streamedContent());
    }

    public function test_a_private_amendment_note_is_preserved_when_provided(): void
    {
        $user = User::factory()->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed()->create();

        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $entry->public_id])
            ->set('form.total', '2:00')
            ->set('amendmentReason', '  Corrected block from the tech log.  ')
            ->call('confirm')
            ->assertHasNoErrors();

        $this->assertSame('Corrected block from the tech log.', $entry->fresh()->currentRevision->amendment_reason);
    }

    public function test_a_form_from_another_tab_cannot_overwrite_newer_work(): void
    {
        $user = User::factory()->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed()->create();
        $stale = Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $entry->public_id]);

        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $entry->public_id])
            ->set('form.total', '9:00')->call('saveDraft')->assertHasNoErrors();

        $stale->set('form.total', '1:00')->set('amendmentReason', 'Late fix')->call('confirm')
            ->assertHasErrors(['form']);

        $this->assertSame('9:00', $entry->fresh()->draft['total']);
        $this->assertSame(1, $entry->revisions()->count());
    }

    public function test_discarding_a_draft_removes_an_unconfirmed_entry_and_keeps_a_confirmed_one(): void
    {
        $user = User::factory()->create();
        $draft = LogbookEntry::factory()->for($user)->create(['draft' => ['total' => '1:00']]);
        $confirmed = LogbookEntry::factory()->for($user)->confirmed()->create(['draft' => ['total' => '3:00']]);

        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $draft->public_id])->call('discardDraft')->assertRedirect(route('logbook.index'));
        Livewire::actingAs($user)->test(LogbookEntryEditor::class, ['entry' => $confirmed->public_id])->call('discardDraft');

        $this->assertModelMissing($draft);
        $this->assertNull($confirmed->fresh()->draft);
        $this->assertSame(1, $confirmed->revisions()->count());
    }

    public function test_totals_keep_flight_and_simulator_time_separate_and_ignore_drafts(): void
    {
        $user = User::factory()->create();
        $flight = LogbookEntry::factory()->for($user)->confirmed(['total_seconds' => 3600, 'pic_seconds' => 3600])->create();
        LogbookEntry::factory()->for($user)->confirmed(['total_seconds' => 1800])->create();
        $simulator = LogbookEntry::factory()->for($user)->confirmed(['kind' => LogbookEntryKind::Simulator, 'total_seconds' => 14400])->create(['kind' => LogbookEntryKind::Simulator]);
        LogbookEntry::factory()->for($user)->create(['draft' => ['total' => '50:00']]);
        LogbookEntry::factory()->confirmed(['total_seconds' => 99000])->create();

        Livewire::actingAs($user)->test(Logbook::class)
            ->assertSeeHtmlInOrder(['data-logbook-total="flight"', 'Flight · 2 entries', '1:30', 'PIC 1:00', 'data-logbook-total="simulator"', '4:00'])
            ->assertDontSee('27:30')
            ->assertDontSee('50:00')
            ->set('kind', 'simulator')
            ->assertSeeHtml('data-logbook-row="'.$simulator->public_id.'"')
            ->assertDontSeeHtml('data-logbook-row="'.$flight->public_id.'"')
            ->set('kind', '')
            ->set('status', 'draft')
            ->assertDontSeeHtml('data-logbook-row="'.$flight->public_id.'"')
            ->assertSee('Draft');
    }

    public function test_csv_export_escapes_formulas_keeps_blanks_and_includes_remarks_only_when_asked(): void
    {
        $user = User::factory()->create();
        LogbookEntry::factory()->for($user)->confirmed(['remarks' => '=HYPERLINK("x")', 'aircraft_type' => '@B744', 'night_seconds' => null, 'pic_seconds' => 0])->create();

        $plain = $this->actingAs($user)->get(route('logbook.export'));
        $plain->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $plain->streamedContent();

        $this->assertStringContainsString("'@B744", $csv);
        $this->assertStringNotContainsString('HYPERLINK', $csv);
        $this->assertStringContainsString(',0:00,0.00,', $csv);
        $this->assertStringContainsString("'=HYPERLINK(\"\"x\"\")", $this->get(route('logbook.export', ['remarks' => 1]))->streamedContent());
    }

    public function test_the_logbook_download_keeps_its_filters_and_offers_remarks_as_an_option(): void
    {
        $user = User::factory()->create();
        LogbookEntry::factory()->for($user)->confirmed(['tail_number' => 'N744CK'])->create();

        Livewire::actingAs($user)->test(Logbook::class)
            ->set('tail', 'n744ck')
            ->assertSeeHtml('action="'.route('logbook.export').'"')
            ->assertSeeHtml('<input type="hidden" name="tail" value="N744CK">')
            ->assertSeeHtml('<input type="checkbox" name="remarks" value="1"')
            ->assertDontSeeHtml('name="remarks" value="1" checked');
    }

    public function test_pilots_cannot_read_edit_or_export_another_pilots_entries(): void
    {
        $theirs = LogbookEntry::factory()->confirmed(['remarks' => 'private'])->create();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('logbook.entries.show', $theirs->public_id))->assertNotFound();
        $this->get(route('logbook.export', ['entry' => $theirs->public_id]))->assertNotFound();
        Livewire::actingAs($user)->test(Logbook::class)->assertDontSee($theirs->public_id);

        $leg = PilotFlightLeg::factory()->create();
        $this->get(route('logbook.entries.create', ['leg' => $leg->public_id]))->assertNotFound();
    }

    public function test_the_logbook_follows_its_feature_switch_and_the_schedule_cohort(): void
    {
        $user = User::factory()->create();

        config(['features.pilot_logbook.enabled' => false]);
        $this->actingAs($user)->get(route('logbook.index'))->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee(route('logbook.index'), false);

        config(['features.pilot_logbook.enabled' => true, 'features.pilot_schedule.for_all_users' => false]);
        $this->get(route('logbook.index'))->assertForbidden();

        config(['features.pilot_schedule.for_all_users' => true]);
        $this->get(route('logbook.index'))->assertOk();
        $this->get(route('dashboard'))->assertSee('href="'.route('logbook.index').'" data-nav-destination="logbook"', false);
    }

    public function test_deleting_the_account_removes_releases_logbook_entries_and_imports(): void
    {
        $leg = PilotFlightLeg::factory()->create();
        $release = FlightReleaseRevision::factory()->linkedTo($leg)->create();
        $entry = LogbookEntry::factory()->confirmed()->create(['user_id' => $leg->user_id, 'pilot_flight_leg_id' => $leg->id]);
        $revision = $entry->currentRevision()->firstOrFail();
        $import = LogbookImport::factory()->create(['user_id' => $leg->user_id]);
        $row = LogbookImportRow::factory()->create(['logbook_import_id' => $import->id, 'logbook_entry_id' => $entry->id]);
        $sourceRecord = LogbookSourceRecord::factory()->create(['user_id' => $leg->user_id, 'logbook_entry_id' => $entry->id]);
        $otherEntry = LogbookEntry::factory()->confirmed()->create();

        User::query()->findOrFail($leg->user_id)->delete();

        foreach ([$leg, $release, $entry, $revision, $import, $row, $sourceRecord] as $model) {
            $this->assertModelMissing($model);
        }
        $this->assertModelExists($otherEntry);
    }
}
