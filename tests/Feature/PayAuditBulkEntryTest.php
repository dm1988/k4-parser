<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditBatch;
use App\Actions\PayAudit\RecordPayAuditDay;
use App\Enums\FlightParticipation;
use App\Enums\PayAuditInputType;
use App\Enums\PayAuditTaskStatus;
use App\Livewire\PayAudit;
use App\Models\LogbookEntry;
use App\Models\PayAuditInput;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PayAuditBulkEntryTest extends TestCase
{
    use RefreshDatabase;

    private const AUDIT = ['mode' => 'exact_dates', 'from' => '2026-12-01', 'to' => '2026-12-10', 'cutoff' => '2026-12-05'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
    }

    public function test_several_reserve_days_are_previewed_before_one_shared_answer_is_saved_for_each(): void
    {
        $user = User::factory()->create();
        $this->plannedReserve($user, '2026-12-03', 'R2');
        $this->plannedReserve($user, '2026-12-04', 'R2');

        $page = $this->audit($user)
            ->call('startBulk', 'reserve_status')
            ->assertSet('bulkSelected', [])
            ->assertSet('bulkValue', '')
            ->assertSee('Planned R2')
            ->set('bulkSelected', ['2026-12-03', '2026-12-04'])
            ->set('bulkValue', 'r2')
            ->set('bulkSource', 'Scheduling Portal')
            ->call('previewBulk')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-pay-audit-bulk-change="new"')
            ->assertSee('Save 2 answers');

        $this->assertSame(0, PayAuditInput::query()->count());

        $page->call('saveBulk')
            ->assertHasNoErrors()
            ->assertSet('bulkStatus', 'Saved 2 answers.')
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'reserve_status')['status'] === PayAuditTaskStatus::Complete);

        $this->assertSame([['2026-12-03', 'r2', 'Scheduling Portal'], ['2026-12-04', 'r2', 'Scheduling Portal']], PayAuditInput::query()->active()->orderBy('subject_date')->get()
            ->map(fn (PayAuditInput $input): array => [$input->subject_date->toDateString(), $input->value, $input->source])->all());
    }

    public function test_the_preview_shows_changed_and_unchanged_days_and_saving_supersedes_only_the_changed_one(): void
    {
        $user = User::factory()->create();
        $this->plannedReserve($user, '2026-12-03', 'R2');
        $this->plannedReserve($user, '2026-12-04', 'R2');
        $this->state($user, '2026-12-03', 'r2');
        $earlier = $this->state($user, '2026-12-04', 'r1');

        $this->audit($user)
            ->call('startBulk', 'reserve_status')
            ->set('bulkSelected', ['2026-12-03', '2026-12-04'])
            ->set('bulkValue', 'r2')
            ->set('bulkSource', 'Crew scheduling message')
            ->call('previewBulk')
            ->assertSeeHtml('data-pay-audit-bulk-change="unchanged"')
            ->assertSeeHtml('data-pay-audit-bulk-change="changed"')
            ->assertSee('Save 1 answer')
            ->call('saveBulk')
            ->assertSet('bulkStatus', 'Saved 1 answer.');

        $this->assertNotNull($earlier->fresh()->superseded_at);
        $this->assertSame(3, PayAuditInput::query()->count());
    }

    public function test_a_day_changed_in_another_tab_after_the_preview_saves_nothing(): void
    {
        $user = User::factory()->create();
        $this->plannedReserve($user, '2026-12-03', 'R2');
        $this->plannedReserve($user, '2026-12-04', 'R2');

        $page = $this->audit($user)
            ->call('startBulk', 'reserve_status')
            ->set('bulkSelected', ['2026-12-03', '2026-12-04'])
            ->set('bulkValue', 'r2')
            ->set('bulkSource', 'Scheduling Portal')
            ->call('previewBulk');
        $this->state($user, '2026-12-04', 'none');

        $page->call('saveBulk')
            ->assertHasErrors(['bulk'])
            ->assertSee('changed in another tab')
            ->assertSet('bulkPreview', []);

        $this->assertSame(['2026-12-04'], PayAuditInput::query()->get()->map(fn (PayAuditInput $input): string => $input->subject_date->toDateString())->all());
    }

    public function test_only_offered_days_can_be_selected_and_a_source_is_required(): void
    {
        $user = User::factory()->create();
        $this->plannedReserve($user, '2026-12-03', 'R2');
        $this->plannedReserve($user, '2026-12-04', 'R2');

        $this->audit($user)
            ->call('startBulk', 'reserve_status')
            ->set('bulkSelected', ['2026-12-09'])
            ->set('bulkValue', 'r2')
            ->call('previewBulk')
            ->assertHasErrors(['bulkSelected', 'bulkSource'])
            ->assertSee('Select at least one Day.')
            ->assertSee('Name the source that covers every selected item.')
            ->assertSet('bulkPreview', []);
    }

    public function test_duty_on_a_day_off_is_never_recorded_in_bulk(): void
    {
        $user = User::factory()->create();

        $this->audit($user)->call('startBulk', 'day_off_duty')->assertNotFound();
    }

    public function test_statements_the_schedule_cannot_show_offer_every_day_up_to_the_cutoff_and_none_selected(): void
    {
        $user = User::factory()->create();

        $this->audit($user)
            ->call('startBulk', 'vacation_status')
            ->assertSet('bulkSelected', [])
            ->assertSet('bulkOptions', fn (array $options): bool => array_column($options, 'subject') === ['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05']);
    }

    public function test_several_deadheads_share_one_confirmed_carrier_category(): void
    {
        $user = User::factory()->create();
        $first = $this->deadhead($user, '2026-12-02');
        $second = $this->deadhead($user, '2026-12-03');

        $this->audit($user)
            ->assertSeeHtml('data-pay-audit-bulk-start="deadhead_carrier"')
            ->call('startBulk', 'deadhead_carrier')
            ->set('bulkSelected', [$first->public_id, $second->public_id])
            ->set('bulkValue', 'passenger')
            ->set('bulkSource', 'Airline ticket')
            ->call('previewBulk')
            ->call('saveBulk')
            ->assertHasNoErrors();

        $this->assertEqualsCanonicalizing([$first->id, $second->id], PayAuditInput::query()->active()->where('type', PayAuditInputType::DeadheadCarrier)->where('value', 'passenger')->pluck('pilot_flight_leg_id')->all());
    }

    public function test_a_batch_refuses_another_pilots_deadhead(): void
    {
        $user = User::factory()->create();
        $foreign = $this->deadhead(User::factory()->create(), '2026-12-02');

        $this->expectException(NotFoundHttpException::class);

        app(RecordPayAuditBatch::class)->preview($user, PayAuditInputType::DeadheadCarrier, [$foreign->public_id], ['value' => 'passenger', 'source' => 'Airline ticket']);
    }

    public function test_a_batch_refuses_a_day_that_has_not_started(): void
    {
        $user = User::factory()->create();

        $this->expectExceptionMessage('Only Days that have started can be recorded.');

        app(RecordPayAuditBatch::class)->preview($user, PayAuditInputType::VacationStatus, ['2026-12-09'], ['value' => 'vacation', 'source' => 'Scheduling Portal']);
    }

    public function test_a_confirmed_flight_matching_an_unlogged_scheduled_leg_is_suggested_for_review_instead_of_a_new_entry(): void
    {
        $user = User::factory()->create();
        PilotFlightLeg::factory()->for($user)->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed()->create();
        $entryHref = route('logbook.entries.show', ['entry' => $entry->public_id, 'audit' => self::AUDIT]);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'unplaced')['items'][0]['action']['href'] === $entryHref
                && $this->task($preparation, 'unlogged')['items'][0]['action'] === ['label' => 'Review suggested entry', 'href' => $entryHref])
            ->assertSee('Likely K4 255 ANC–YHM on 2026-12-03 in your schedule');

        $this->assertNull($entry->fresh()->pilot_flight_leg_id);
    }

    public function test_a_confirmed_flight_on_another_route_is_not_suggested(): void
    {
        $user = User::factory()->create();
        PilotFlightLeg::factory()->for($user)->create();
        LogbookEntry::factory()->for($user)->confirmed(['origin' => 'HKG', 'destination' => 'ANC'])->create();

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'unplaced')['items'] === []
                && $this->task($preparation, 'unlogged')['items'][0]['action']['label'] === 'Log flight');
    }

    private function audit(User $user): Testable
    {
        return Livewire::actingAs($user)->withQueryParams(self::AUDIT)->test(PayAudit::class);
    }

    private function plannedReserve(User $user, string $date, string $title): ScheduleActivity
    {
        return ScheduleActivity::factory()->for($user)->allDayReserve($date)->create(['details' => ['title' => $title]]);
    }

    private function deadhead(User $user, string $date): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->for($user)->deadhead()->create([
            'flight_designator' => 'CX 84',
            'service_date' => $date,
            'scheduled_departure_at' => $date.' 10:00:00',
            'scheduled_arrival_at' => $date.' 14:00:00',
            'participation' => FlightParticipation::Deadhead,
        ]);
    }

    private function state(User $user, string $date, string $value): PayAuditInput
    {
        return app(RecordPayAuditDay::class)->handle($user, $date, PayAuditInputType::ReserveStatus, ['value' => $value, 'source' => 'Scheduling Portal'], RecordPayAuditDay::activeId($user, $date, PayAuditInputType::ReserveStatus));
    }

    /**
     * @param  array<string, mixed>  $preparation
     * @return array<string, mixed>
     */
    private function task(array $preparation, string $key): array
    {
        return collect($preparation['steps'])->flatMap(fn (array $step): array => $step['tasks'])->firstWhere('key', $key);
    }
}
