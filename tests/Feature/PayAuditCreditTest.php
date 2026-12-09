<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordDeadheadCarrier;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Actions\PayAudit\SavePayAuditRun;
use App\Enums\FlightParticipation;
use App\Enums\LogbookEntryKind;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\LogbookEntry;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayRuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PayAuditCreditTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-07'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_flight_credit_is_actual_block_on_the_departure_utc_day_and_reg_is_composed_from_its_children_once(): void
    {
        $user = User::factory()->create();
        $this->logged($user, '2026-11-02 23:00:00', '2026-11-03 01:10:00', $this->leg($user, '2026-11-02 23:00:00', '2026-11-03 01:00:00'));

        $report = $this->build($user);
        $day = fn (string $date): array => collect($report['table']['days'])->firstWhere('date', $date);

        $this->assertSame(['known', 7800], [$day('2026-11-02')['cells']['BLKCR']['state'], $day('2026-11-02')['cells']['BLKCR']['value']]);
        $this->assertStringContainsString('Scheduled Duty Free Day Off', (string) $day('2026-11-02')['cells']['BLKCR']['condition']);
        $this->assertSame(['known', 7800], [$day('2026-11-02')['cells']['REG']['state'], $day('2026-11-02')['cells']['REG']['value']]);
        $this->assertSame('unknown', $day('2026-11-03')['cells']['BLKCR']['state']);
        $this->assertSame([7800, 7800], [$report['table']['totals']['BLKCR']['known_subtotal'], $report['table']['totals']['REG']['known_subtotal']]);
        $this->assertSame([[PayRuleCatalog::FLIGHT, 'BLKCR', '2026-11-02', '1', 7800]], array_map(fn (array $component): array => [$component['rule_id'], $component['code'], $component['date'], $component['weight'], $component['credit']], $report['components']));
        $this->assertSame([PayRuleCatalog::FLIGHT, PayRuleCatalog::AIR_DEADHEAD, PayRuleCatalog::RESERVE, PayRuleCatalog::MBPG, PayRuleCatalog::MONTHLY_PAY, PayRuleCatalog::LINE_GUARANTEE, PayRuleCatalog::ONE_IN_SEVEN, PayRuleCatalog::OPEN_TIME_SDFDO, PayRuleCatalog::NONFLIGHT_SDFDO, PayRuleCatalog::VACATION, PayRuleCatalog::SICK, PayRuleCatalog::TRAINING, PayRuleCatalog::CBT], array_column(array_filter($report['rules']['rules'], fn (array $rule): bool => $rule['enabled']), 'id'));

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)->set('showDetails', true)
            ->assertSeeText('§5.E · printed p. 26 / PDF p. 38')
            ->assertSeeText('Credit: K4 255: actual block 2:10 × 1 (§5.E).');
    }

    public function test_a_passenger_carrier_deadhead_earns_half_its_scheduled_block_once_the_pilot_confirms_the_carrier(): void
    {
        $user = User::factory()->create();
        $leg = $this->leg($user, '2026-11-02 10:00:00', '2026-11-02 14:05:00', ['participation' => FlightParticipation::Deadhead, 'flight_designator' => 'CX 84']);

        $this->assertSame(['needs_evidence', null, 1], $this->cell($this->build($user), '2026-11-02', 'DHD'));

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->assertSeeText('Confirm whether deadhead CX 84 ANC–YHM was on a passenger or a non-passenger carrier.')
            ->call('startDeadheadReview', $leg->public_id)
            ->set('reviewValue', 'passenger')
            ->set('reviewSource', 'Airline ticket')
            ->set('reviewReason', 'Booked by crew travel')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSeeText('DHD 2:02:30');

        $report = $this->build($user);
        $this->assertSame(['known', 7350, 0], $this->cell($report, '2026-11-02', 'DHD'));
        $this->assertSame(['known', 7350, 0], $this->cell($report, '2026-11-02', 'REG'));
        $this->assertSame(['scheduled_block', 14700, '1/2'], array_values(array_intersect_key($report['components'][0], array_flip(['basis', 'basis_seconds', 'weight']))));

        $leg->update(['scheduled_arrival_at' => '2026-11-02 14:35:00', 'revision' => 2]);

        $this->assertSame(['needs_evidence', null, 1], $this->cell($this->build($user), '2026-11-02', 'DHD'));
    }

    public function test_a_non_passenger_carrier_deadhead_uses_half_its_actual_block_exactly_and_waits_for_out_and_in(): void
    {
        $user = User::factory()->create();
        $legged = $this->leg($user, '2026-11-03 10:00:00', '2026-11-03 13:00:00', ['participation' => FlightParticipation::Deadhead]);
        $this->logged($user, '2026-11-03 10:00:00', '2026-11-03 13:00:01', $legged, LogbookEntryKind::Positioning);
        $unlogged = $this->leg($user, '2026-11-04 10:00:00', '2026-11-04 13:00:00', ['participation' => FlightParticipation::Deadhead]);

        foreach ([$legged, $unlogged] as $leg) {
            app(RecordDeadheadCarrier::class)->handle($user, $leg->public_id, ['value' => 'non_passenger', 'source' => 'Company ACMI schedule', 'reason' => 'Rode the jump seat'], null);
        }

        $report = $this->build($user);

        $this->assertSame(['known', '10801/2', 0], $this->cell($report, '2026-11-03', 'DHD'));
        $this->assertSame('10801/2', $report['table']['totals']['DHD']['known_subtotal']);
        $this->assertSame(['needs_evidence', null, 1], $this->cell($report, '2026-11-04', 'DHD'));
        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)->assertSeeText('DHD 1:30:01');
    }

    public function test_a_carrier_confirmation_is_limited_to_the_pilots_own_current_deadhead_legs_and_rejects_a_stale_form(): void
    {
        $user = User::factory()->create();
        $deadhead = $this->leg($user, '2026-11-02 10:00:00', '2026-11-02 12:00:00', ['participation' => FlightParticipation::Deadhead]);
        $operating = $this->leg($user, '2026-11-03 10:00:00', '2026-11-03 12:00:00');
        $othersLeg = $this->leg(User::factory()->create(), '2026-11-02 10:00:00', '2026-11-02 12:00:00', ['participation' => FlightParticipation::Deadhead]);
        $input = ['value' => 'passenger', 'source' => 'Ticket', 'reason' => 'Crew travel'];

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)->call('startDeadheadReview', $othersLeg->public_id)->assertNotFound();
        $this->assertThrows(fn () => app(RecordDeadheadCarrier::class)->handle($user, $othersLeg->public_id, $input, null), NotFoundHttpException::class);
        $this->assertThrows(fn () => app(RecordDeadheadCarrier::class)->handle($user, $operating->public_id, $input, null), ValidationException::class, 'Only a deadhead leg');
        $this->assertThrows(fn () => app(RecordDeadheadCarrier::class)->handle($user, $deadhead->public_id, [...$input, 'value' => 'charter'], null), ValidationException::class);

        $form = Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)->call('startDeadheadReview', $deadhead->public_id);
        app(RecordDeadheadCarrier::class)->handle($user, $deadhead->public_id, $input, null);
        $form->set('reviewValue', 'non_passenger')->set('reviewSource', 'Ticket')->set('reviewReason', 'Other tab')->call('submitReview')->assertHasErrors('review');

        $this->assertSame(['passenger'], $user->payAuditInputs()->active()->pluck('value')->all());
    }

    public function test_reserve_days_and_ground_transfers_stay_incomplete_instead_of_counting_as_zero(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-11-04')->create();
        $this->logged($user, '2026-11-04 08:00:00', '2026-11-04 09:00:00', $this->leg($user, '2026-11-04 08:00:00', '2026-11-04 09:00:00'));
        $this->leg($user, '2026-11-05 08:00:00', '2026-11-05 10:00:00', ['participation' => FlightParticipation::GroundTransfer]);

        $report = $this->build($user);

        $this->assertSame(['known', 3600, 0], $this->cell($report, '2026-11-04', 'BLKCR'));
        $this->assertSame(['needs_evidence', null, 1], $this->cell($report, '2026-11-04', 'RSRV'));
        $this->assertSame(['needs_evidence', null, 1, 3600], [...$this->cell($report, '2026-11-04', 'REG'), collect($report['table']['days'])->firstWhere('date', '2026-11-04')['cells']['REG']['known_subtotal']]);
        $this->assertSame(['unsupported', null, 1], $this->cell($report, '2026-11-05', 'DHD'));
        $this->assertSame(['needs_evidence', null, 3600], [$report['table']['totals']['REG']['state'], $report['table']['totals']['REG']['value'], $report['table']['totals']['REG']['known_subtotal']]);
        $this->assertStringContainsString('1 input missing; 1 item not calculated yet', (string) $report['table']['totals']['REG']['reason']);
    }

    public function test_a_saved_run_keeps_its_credits_and_names_a_later_carrier_confirmation_and_rule_change(): void
    {
        $user = User::factory()->create();
        $leg = $this->leg($user, '2026-11-02 10:00:00', '2026-11-02 12:00:00', ['participation' => FlightParticipation::Deadhead]);
        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(['mode' => 'payroll_month', 'month' => '2026-11']));

        app(RecordDeadheadCarrier::class)->handle($user, $leg->public_id, ['value' => 'passenger', 'source' => 'Ticket', 'reason' => 'Crew travel'], null);

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertViewHas('changes', ['Your audit confirmations changed.'])
            ->assertViewHas('report', fn ($report): bool => $report->table->days[1]['cells']['DHD']['state'] === 'needs_evidence');

        $run->forceFill(['payload' => [...$run->payload, 'credit_version' => 'credits-0']])->save();

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertViewHas('changes', ['Your audit confirmations changed.', 'The pay rules changed since this audit was saved ('.PayRuleCatalog::VERSION.').']);
    }

    /**
     * @return array<string, mixed>
     */
    private function build(User $user): array
    {
        return app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle(self::WEEK));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: string, 1: int|string|null, 2: int}
     */
    private function cell(array $report, string $date, string $code): array
    {
        $cell = collect($report['table']['days'])->firstWhere('date', $date)['cells'][$code];

        return [$cell['state'], $cell['value'], $cell['missing']];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function leg(User $user, string $departure, string $arrival, array $attributes = []): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->for($user)->create([
            'service_date' => substr($departure, 0, 10),
            'scheduled_departure_at' => $departure,
            'scheduled_arrival_at' => $arrival,
            ...$attributes,
        ]);
    }

    private function logged(User $user, string $out, string $in, ?PilotFlightLeg $leg = null, LogbookEntryKind $kind = LogbookEntryKind::Flight): LogbookEntry
    {
        return LogbookEntry::factory()->for($user)->confirmed([
            'kind' => $kind,
            'out_at' => $out,
            'in_at' => $in,
            'total_seconds' => null,
        ])->create(['flight_date' => substr($out, 0, 10), 'kind' => $kind, 'pilot_flight_leg_id' => $leg?->id]);
    }
}
