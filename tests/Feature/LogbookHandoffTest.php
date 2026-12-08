<?php

namespace Tests\Feature;

use App\Livewire\LogbookEntryEditor;
use App\Livewire\PayAudit;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\View\Models\PayAuditReportViewModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LogbookHandoffTest extends TestCase
{
    use RefreshDatabase;

    private const AUDIT = ['mode' => 'exact_dates', 'from' => '2026-12-01', 'to' => '2026-12-05', 'cutoff' => '2026-12-04'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-10 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
    }

    public function test_a_scheduled_flight_opens_with_blank_actuals_and_explains_what_confirming_and_pay_need(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();

        Livewire::actingAs($user)->withQueryParams(['leg' => $leg->public_id])->test(LogbookEntryEditor::class)
            ->assertSet('form.flight', 'K4 255')
            ->assertSet('form.out', '')
            ->assertSet('form.in', '')
            ->assertSee('Entry type and flight date (UTC).')
            ->assertSee('OUT and IN in UTC. Without them the pay audit cannot use this flight\'s block.')
            ->assertSee('Linked to your schedule, so the pay audit counts it as Kalitta flying.')
            ->assertSee('Everything else is logbook detail')
            ->assertDontSeeHtml('data-actual-times');
    }

    public function test_overnight_actuals_show_their_utc_dates_and_the_calculated_block_and_air_time(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(LogbookEntryEditor::class)
            ->set('form.flight_date', '2026-12-03')
            ->set('form.out', '23:10')
            ->set('form.off', '23:25')
            ->set('form.on', '01:50')
            ->set('form.in', '02:05')
            ->assertSee('OUT Thu Dec 3 23:10Z')
            ->assertSee('ON Fri Dec 4 01:50Z')
            ->assertSee('IN Fri Dec 4 02:05Z')
            ->assertSee('(next day)')
            ->assertSee('Block (OUT to IN) 2:55')
            ->assertSee('Air (OFF to ON) 2:25')
            ->assertSee('Actual block 2:55 from OUT and IN.')
            ->assertSee('Link to your schedule, or confirm it in the pay audit, so it counts as Kalitta flying.');
    }

    public function test_an_entry_opened_from_the_audit_keeps_its_period_and_cutoff_through_saving_and_offers_the_return(): void
    {
        $user = User::factory()->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed(['out_at' => '2026-12-03 10:00:00', 'in_at' => '2026-12-03 13:00:00'])->create(['flight_date' => '2026-12-03']);
        $entryHref = route('logbook.entries.show', ['entry' => $entry->public_id, 'audit' => self::AUDIT]);

        Livewire::actingAs($user)->withQueryParams(self::AUDIT)->test(PayAudit::class)
            ->assertViewHas('report', fn (PayAuditReportViewModel $report): bool => in_array($entryHref, array_column($report->groups['needs_review'], 'entryHref'), true));

        Livewire::actingAs($user)->withQueryParams(['audit' => self::AUDIT])->test(LogbookEntryEditor::class, ['entry' => $entry->public_id])
            ->assertSeeHtml('href="'.e(route('audits.pay', self::AUDIT)).'"')
            ->assertSee('Return to audit preparation')
            ->set('form.remarks', 'Checked against the release')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertRedirect($entryHref);
    }

    public function test_a_malformed_audit_selection_offers_no_return(): void
    {
        $user = User::factory()->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed()->create();

        Livewire::actingAs($user)->withQueryParams(['audit' => ['mode' => 'javascript:alert(1)', 'from' => '2026-12-01']])->test(LogbookEntryEditor::class, ['entry' => $entry->public_id])
            ->assertDontSee('Return to audit preparation');
    }

    public function test_a_repeated_confirmation_from_the_same_page_records_one_entry(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(LogbookEntryEditor::class)
            ->set('form.flight_date', '2026-12-03')
            ->set('form.out', '10:00')
            ->set('form.in', '13:00')
            ->call('confirm')
            ->assertHasNoErrors()
            ->call('confirm')
            ->call('saveDraft');

        $entry = $user->logbookEntries()->sole();
        $this->assertSame(1, $entry->revisions()->count());
        $this->assertNull($entry->draft);
    }
}
