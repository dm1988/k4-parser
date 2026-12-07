<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Enums\FlightParticipation;
use App\Enums\PayAuditInputType;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\LogbookEntry;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayRuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditDayOffDutyTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-07'];

    private const MONTH = ['mode' => 'payroll_month', 'month' => '2026-11'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_non_flight_duty_on_a_day_off_pays_the_greater_of_four_pch_or_the_reported_hours_and_standby_alone_pays_four(): void
    {
        $user = User::factory()->create();

        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $date) {
            $this->state($user, $date, PayAuditInputType::DayStatus, 'day_off');
        }

        $this->state($user, '2026-11-06', PayAuditInputType::TrainingStatus, 'training');
        $this->duty($user, '2026-11-06', '2026-11-06T08:00', '2026-11-06T14:00');
        $this->state($user, '2026-11-02', PayAuditInputType::ReserveStatus, 'r1');
        $this->state($user, '2026-11-03', PayAuditInputType::ReserveStatus, 'r3');
        $this->state($user, '2026-11-03', PayAuditInputType::DayOffDuty, 'not_reported');
        $this->leg($user, '2026-11-04', ['participation' => FlightParticipation::Deadhead]);
        $this->duty($user, '2026-11-04', '2026-11-04T20:00', '2026-11-05T03:30');
        $this->duty($user, '2026-11-05', '2026-11-05T09:00', '2026-11-05T11:00');

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->set('dayDate', '2026-11-02')
            ->call('startDayReview', 'day_off_duty')
            ->set('reviewValue', 'reported')
            ->set('reviewStartsAt', '2026-11-02T06:00')
            ->set('reviewEndsAt', '2026-11-02T18:30')
            ->set('reviewSource', 'Crew scheduling message')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->call('startDayReview', 'day_off_duty', '2026-11-02')
            ->assertSet('reviewValue', 'reported')
            ->assertSet('reviewSource', 'Crew scheduling message')
            ->assertSet('reviewStartsAt', '2026-11-02T06:00')
            ->assertSet('reviewEndsAt', '2026-11-02T18:30')
            ->assertSeeText('Duty on a day off · reported 06:00Z, released 18:30Z');

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-02', 'OTRSRV'), 0, 2));
        $this->assertStringContainsString('The 8:30 of reported Duty above it is not credited', (string) $this->cell($report, '2026-11-02', 'OTRSRV')[2]);
        $this->assertStringContainsString('§25.A', (string) $this->cell($report, '2026-11-02', 'OTRSRV')[2]);
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-02', 'RSRV'));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-02', 'DOFF'), 0, 2));
        $this->assertSame(['known', 14400, null], $this->cell($report, '2026-11-03', 'OTRSRV'));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-04', 'DHD'));
        $this->assertSame(['known', 27000], array_slice($this->cell($report, '2026-11-04', 'OTDUTY'), 0, 2));
        $this->assertStringContainsString('runs past 0000Z', (string) $this->cell($report, '2026-11-04', 'OTDUTY')[2]);
        $this->assertStringContainsString('Assumes each deadhead', (string) $this->cell($report, '2026-11-04', 'OTDUTY')[2]);
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-05', 'OTDUTY'), 0, 2));
        $this->assertStringContainsString('company assignment other than flying', (string) $this->cell($report, '2026-11-05', 'OTDUTY')[2]);
        $this->assertSame(['known', 21600], array_slice($this->cell($report, '2026-11-06', 'OTDUTY'), 0, 2));
        $this->assertStringContainsString('Reads §5.N.5', (string) $this->cell($report, '2026-11-06', 'OTDUTY')[2]);
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-06', 'TRNG'));

        $duty = collect($report['components'])->where('rule_id', PayRuleCatalog::NONFLIGHT_SDFDO)->whereIn('code', ['OTRSRV', 'OTDUTY']);
        $this->assertSame([false], $duty->pluck('toward_guarantee')->unique()->values()->all());

        $month = $this->build($user, self::MONTH)['bid_months'][0]['items'];
        $this->assertSame(14400 + 14400 + 27000 + 14400 + 21600, $month['TLDOFF']['known_subtotal']);
        $this->assertSame(0, $month['CRTMBG']['known_subtotal']);
    }

    public function test_day_off_duty_that_conflicts_or_combines_with_an_uninterpreted_rule_is_not_credited(): void
    {
        $user = User::factory()->create();

        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05'] as $date) {
            $this->state($user, $date, PayAuditInputType::DayStatus, 'day_off');
        }

        $this->duty($user, '2026-11-01', '2026-11-01T08:00', '2026-11-01T12:00');
        $this->duty($user, '2026-11-02', '2026-11-02T20:00', '2026-11-03T04:00');
        $this->duty($user, '2026-11-03', '2026-11-03T02:00', '2026-11-03T10:00');
        $this->leg($user, '2026-11-04', ['participation' => FlightParticipation::Deadhead]);
        $this->state($user, '2026-11-04', PayAuditInputType::DayOffDuty, 'not_reported');
        $this->state($user, '2026-11-05', PayAuditInputType::ReserveStatus, 'r2');
        $this->flown($user, '2026-11-05');
        $this->state($user, '2026-11-06', PayAuditInputType::DayStatus, 'day_off');
        $this->state($user, '2026-11-06', PayAuditInputType::ReserveStatus, 'r4');
        $this->state($user, '2026-11-07', PayAuditInputType::DayStatus, 'day_off');
        $this->state($user, '2026-11-07', PayAuditInputType::TrainingStatus, 'training');
        $this->state($user, '2026-11-07', PayAuditInputType::DayOffDuty, 'not_reported');

        $report = $this->build($user, self::WEEK);

        $this->assertSame('needs_evidence', $this->cell($report, '2026-11-01', 'OTDUTY')[0]);
        $this->assertStringContainsString('not whether this Day was a Scheduled Duty Free Day Off', $this->reason($report, '2026-11-01', 'OTDUTY'));
        $this->assertSame('needs_evidence', $this->cell($report, '2026-11-02', 'OTDUTY')[0]);
        $this->assertStringContainsString('overlaps', $this->reason($report, '2026-11-03', 'OTDUTY'));
        $this->assertStringContainsString('did not report for Duty', $this->reason($report, '2026-11-04', 'OTDUTY'));
        $this->assertSame('unsupported', $this->cell($report, '2026-11-05', 'OTRSRV')[0]);
        $this->assertStringContainsString('also has flying', $this->reason($report, '2026-11-05', 'OTRSRV'));
        $this->assertSame('unsupported', $this->cell($report, '2026-11-06', 'OTRSRV')[0]);
        $this->assertStringContainsString('§25.D.6', $this->reason($report, '2026-11-06', 'OTRSRV'));
        $this->assertStringContainsString('did not report for Duty on this day off, but it has Training', $this->reason($report, '2026-11-07', 'OTDUTY'));
    }

    public function test_a_duty_statement_needs_a_report_and_release_on_its_day_and_rejects_a_stale_form(): void
    {
        $user = User::factory()->create();
        $record = app(RecordPayAuditDay::class);
        $input = ['value' => 'reported', 'source' => 'Crew scheduling message', 'reason' => 'Called out', 'starts_at' => '2026-11-02T06:00', 'ends_at' => '2026-11-02T14:00'];

        $this->assertValidationError(fn () => $record->handle($user, '2026-11-02', PayAuditInputType::DayOffDuty, [...$input, 'starts_at' => ''], null), 'starts_at');
        $this->assertValidationError(fn () => $record->handle($user, '2026-11-02', PayAuditInputType::DayOffDuty, [...$input, 'ends_at' => '2026-11-02T05:00'], null), 'ends_at');
        $this->assertValidationError(fn () => $record->handle($user, '2026-11-02', PayAuditInputType::DayOffDuty, [...$input, 'starts_at' => '2026-11-03T01:00', 'ends_at' => '2026-11-03T05:00'], null), 'starts_at');
        $this->assertValidationError(fn () => $record->handle($user, '2026-11-02', PayAuditInputType::DayOffDuty, [...$input, 'ends_at' => '2026-11-04T07:00'], null), 'ends_at');
        $this->assertValidationError(fn () => $record->handle($user, '2026-12-04', PayAuditInputType::DayOffDuty, [...$input, 'starts_at' => '2026-12-04T10:00', 'ends_at' => '2026-12-04T13:00'], null), 'ends_at');

        $notReported = $record->handle($user, '2026-11-03', PayAuditInputType::DayOffDuty, [...$input, 'value' => 'not_reported'], null);
        $this->assertSame([null, null], [$notReported->duty_started_at, $notReported->duty_ended_at]);

        $reported = $record->handle($user, '2026-11-02', PayAuditInputType::DayOffDuty, $input, null);
        $this->assertSame(['2026-11-02T06:00:00Z', '2026-11-02T14:00:00Z'], [$reported->duty_started_at?->toIso8601ZuluString(), $reported->duty_ended_at?->toIso8601ZuluString()]);

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::DayOffDuty, $input, null);
            $this->fail('Expected the stale form to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(['This Day\'s day-off duty statement changed in another tab. Reload to see it.'], $exception->errors()['review']);
        }

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->call('startDayReview', 'day_off_duty', '2026-11-04')
            ->set('reviewValue', 'reported')
            ->set('reviewSource', 'Crew scheduling message')
            ->set('reviewReason', 'Called out')
            ->call('submitReview')
            ->assertHasErrors(['reviewStartsAt', 'reviewEndsAt']);
    }

    /**
     * @param  array<string, string>  $input
     * @return array<string, mixed>
     */
    private function build(User $user, array $input): array
    {
        return app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle($input));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: string, 1: int|string|null, 2: ?string}
     */
    private function cell(array $report, string $date, string $code): array
    {
        $cell = collect($report['table']['days'])->firstWhere('date', $date)['cells'][$code];

        return [$cell['state'], $cell['value'], $cell['condition'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function reason(array $report, string $date, string $code): string
    {
        return (string) collect($report['table']['days'])->firstWhere('date', $date)['cells'][$code]['reason'];
    }

    private function state(User $user, string $date, PayAuditInputType $type, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, $type, ['value' => $value, 'source' => 'Scheduling Portal', 'reason' => 'Recorded for the audit'], RecordPayAuditDay::activeId($user, $date, $type));
    }

    private function duty(User $user, string $date, string $startsAt, string $endsAt): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, PayAuditInputType::DayOffDuty, ['value' => 'reported', 'source' => 'Crew scheduling message', 'reason' => 'Recorded for the audit', 'starts_at' => $startsAt, 'ends_at' => $endsAt], RecordPayAuditDay::activeId($user, $date, PayAuditInputType::DayOffDuty));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function leg(User $user, string $date, array $attributes = []): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->for($user)->create([
            'service_date' => $date,
            'scheduled_departure_at' => $date.' 21:00:00',
            'scheduled_arrival_at' => $date.' 23:00:00',
            ...$attributes,
        ]);
    }

    private function flown(User $user, string $date): LogbookEntry
    {
        $leg = $this->leg($user, $date);

        return LogbookEntry::factory()->for($user)->confirmed([
            'out_at' => $leg->scheduled_departure_at,
            'in_at' => $leg->scheduled_arrival_at,
            'total_seconds' => null,
        ])->create(['flight_date' => $date, 'pilot_flight_leg_id' => $leg->id]);
    }

    private function assertValidationError(callable $action, string $key): void
    {
        try {
            $action();
            $this->fail('Expected a validation error on '.$key.'.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($key, $exception->errors());
        }
    }
}
