<?php

namespace App\Services\PayAudit;

use App\Enums\PayAuditInputType;
use App\Enums\PayAuditSelectionMode;
use App\Enums\ScheduleActivityKind;
use App\Models\CompensationPeriodRevision;
use App\Models\LogbookEntryRevision;
use App\Models\PayAuditInput;
use App\Models\PayCalendarDocument;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\CrewBids\CrewPayPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds the pay audit payload for one selection. The payload contains no generation time, so the
 * same owner, selection, source revisions, assertions and versions always give the same payload
 * and fingerprint. Flight and air-deadhead credits come from enabled, sourced rules; every other
 * pay category is listed as not calculated rather than shown as zero.
 *
 * @phpstan-import-type Activity from ConfirmedFlightAdapter
 * @phpstan-import-type ScheduledLeg from ScheduleEvidenceAdapter
 * @phpstan-import-type Table from PayAuditTableBuilder
 * @phpstan-import-type Total from PayAuditTableBuilder
 * @phpstan-import-type Component from PayCreditBuilder
 * @phpstan-import-type Rule from PayRuleCatalog
 * @phpstan-import-type BidMonth from PayGuaranteeBuilder
 * @phpstan-import-type ReserveActivity from ScheduleEvidenceAdapter
 *
 * @phpstan-type Records array{revisions: Collection<int, LogbookEntryRevision>, legs: Collection<int, PilotFlightLeg>, reserve: Collection<int, ScheduleActivity>}
 * @phpstan-type Evidence array{activities: list<Activity>, scheduled: list<ScheduledLeg>, reserve: list<ReserveActivity>, components: list<Component>}
 * @phpstan-type Input array{id: int, type: string, value: string, entry_id: ?int, revision_id: ?int, leg_id: ?int, leg_revision: ?int, date?: ?string, duty_started_at?: ?string, duty_ended_at?: ?string, source: string, reason: string}
 * @phpstan-type OfficialPeriod array{revision_id: int, period_id: int, label: string, revision: int, starts_on: string, ends_on: string, date_basis: string, coverage: 'full'|'partial'}
 * @phpstan-type Coverage array{key: string, label: string, state: string, note: string}
 * @phpstan-type Report array{
 *     schema_version: int,
 *     adapter_version: string,
 *     schedule_adapter_version: string,
 *     table_version: string,
 *     credit_version: string,
 *     guarantee_version: string,
 *     rules: array{version: string, source: array{agreement: string, file: string, sha256: string, effective: string}, rules: list<Rule>},
 *     context: string,
 *     profile: array{position: ?string, fleet: ?array{code: string, name: string}},
 *     selection: array{mode: string, label: ?string, starts_on: string, ends_on: string, cutoff: string, partial: bool},
 *     official_periods: list<OfficialPeriod>,
 *     calendar_documents: list<array{id: int, year: int, original_name: string, sha256: string, published_at: string}>,
 *     activities: list<Activity>,
 *     scheduled: list<ScheduledLeg>,
 *     components: list<Component>,
 *     bid_months: list<BidMonth>,
 *     table: Table,
 *     inputs: list<Input>,
 *     summary: array{completed_block_seconds: int, by_period: array<string, int>, counts: array<string, int>},
 *     coverage: list<Coverage>,
 *     dependencies: array{profile: array{position: ?string, fleet: ?array{code: string, name: string}}, revisions: array<int, int>, legs: array<int, int>, reserve: array<int, int>, awards: array<string, array{state: string, report: ?int, line: ?string}>, period_revisions: list<int>, documents: list<int>, inputs: list<int>}
 * }
 */
class PayAuditReportBuilder
{
    public const SCHEMA_VERSION = 3;

    /** First-release pay categories this version does not calculate yet. */
    private const NOT_CALCULATED = [
        'surface_deadhead' => 'Deadhead by surface',
        'protections' => 'Hostile area, late travel home, transition and carry protections',
        'per_diem' => 'Per diem',
        'banks' => 'Banks',
        'gross' => 'Gross pay',
    ];

    public function __construct(
        private ConfirmedFlightAdapter $adapter,
        private ScheduleEvidenceAdapter $schedule,
        private PayAuditTableBuilder $table,
        private PayPeriodCatalog $catalog,
        private PayCreditBuilder $credits,
        private PayGuaranteeBuilder $guarantees,
        private PayAwardEvidence $awards,
    ) {}

    /**
     * @return Report
     */
    public function build(User $user, PayAuditSelection $selection): array
    {
        $from = $selection->startsOn;
        $to = $selection->endsOn;
        $official = $this->catalog->overlapping($selection->context, $from, $to);
        $nearby = $this->catalog->overlapping($selection->context, $from->subDays(62), $to->addDays(62));
        $documents = $this->catalog->documents($selection->context, $from, $to);
        $inputs = $user->payAuditInputs()->active()->where('context', $selection->context)->orderBy('id')->get();
        $dayStatuses = PayCreditBuilder::dayStatuses($inputs)->map(fn (PayAuditInput $input): string => $input->value)->all();
        $reserveStatuses = PayCreditBuilder::reserveStatuses($inputs)->map(fn (PayAuditInput $input): string => $input->value)->all();
        $otherStatements = [
            ...PayCreditBuilder::vacationStatuses($inputs)->map(fn (PayAuditInput $input): string => $input->value)->all(),
            ...PayCreditBuilder::trainingStatuses($inputs)->map(fn (PayAuditInput $input): string => $input->value)->all(),
            ...PayCreditBuilder::sickStatuses($inputs)->map(fn (PayAuditInput $input): string => $input->value)->all(),
            ...PayCreditBuilder::cbtStatuses($inputs)->map(fn (PayAuditInput $input): string => $input->value)->all(),
            ...PayCreditBuilder::dutyStatements($inputs)->map(fn (PayAuditInput $input): string => $input->value)->all(),
        ];
        $periods = $this->contractMonths($from, $to);
        $windowStart = $from->min($periods[0]->start);
        $windowEnd = $to->max(end($periods)->end);
        $records = [
            'revisions' => $this->adapter->revisions($user, $windowStart, $windowEnd),
            'legs' => $this->schedule->legModels($user, $windowStart, $windowEnd),
            'reserve' => $this->schedule->activityModels($user, $windowStart, $windowEnd, ScheduleActivityKind::Reserve),
        ];
        ['activities' => $activities, 'scheduled' => $scheduled, 'reserve' => $reserve, 'components' => $components] = $evidence = $this->evidence($user, $selection, $nearby, $inputs, $records);
        $sources = [$evidence];
        $bidMonths = [];

        foreach ($periods as $period) {
            $monthSelection = new PayAuditSelection($selection->context, PayAuditSelectionMode::ExactDates, $period->start, $period->end, $selection->cutoff);
            $sources[] = $month = $this->evidence($user, $monthSelection, $nearby, $inputs, $records);
            $totals = $this->table->build($monthSelection, $month['activities'], $month['scheduled'], $month['components'], $month['reserve'], [], $dayStatuses, $reserveStatuses, $otherStatements)['totals'];
            $bidMonths[] = $this->guarantees->month($period, $this->awards->forMonth($user, $period->label), ['REG' => $totals['REG'], '1N7' => $totals['1N7'], 'TRNG' => $totals['TRNG'], 'VAC' => $totals['VAC'], 'CBT' => $this->towardGuarantee($totals['CBT'], $month['components'])], $totals['DOFF'], PayCreditBuilder::sickDays($inputs, $period->start->toDateString(), $period->end->toDateString()));
        }

        $rangeStart = $windowStart->toDateString();
        $rangeEnd = $windowEnd->toDateString();
        $dayInputIds = $inputs->filter(fn (PayAuditInput $input): bool => in_array($input->type, [PayAuditInputType::DayStatus, PayAuditInputType::OneInSeven, PayAuditInputType::ReserveStatus, PayAuditInputType::VacationStatus, PayAuditInputType::TrainingStatus, PayAuditInputType::SickStatus, PayAuditInputType::CbtStatus, PayAuditInputType::DayOffDuty], true)
            && $input->subject_date !== null && $input->subject_date->toDateString() >= $rangeStart && $input->subject_date->toDateString() <= $rangeEnd)
            ->pluck('id')->all();

        $fleet = $user->fleet;
        $profile = [
            'position' => in_array($user->crew_bid_seat_preference, ['FO', 'CA'], true) ? $user->crew_bid_seat_preference : null,
            'fleet' => $fleet === null ? null : ['code' => $fleet->code, 'name' => $fleet->name],
        ];
        $usedInputIds = collect($sources)
            ->flatMap(fn (array $source): array => collect($source['activities'])->flatMap(fn (array $activity): array => $activity['input_ids'])
                ->merge(array_column($source['components'], 'input_id'))->filter()->all())
            ->merge($dayInputIds)
            ->unique()->sort()->values()->all();
        $allActivities = collect($sources)->flatMap(fn (array $source): array => $source['activities']);
        $officialPeriods = $official->map(fn (CompensationPeriodRevision $revision): array => [
            'revision_id' => $revision->id,
            'period_id' => $revision->compensation_period_id,
            'label' => $revision->label,
            'revision' => $revision->revision,
            'starts_on' => $revision->starts_on->toDateString(),
            'ends_on' => $revision->ends_on->toDateString(),
            'date_basis' => $revision->date_basis,
            'coverage' => $revision->starts_on->greaterThanOrEqualTo($from) && $revision->ends_on->lessThanOrEqualTo($to) ? 'full' : 'partial',
        ])->values()->all();

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'adapter_version' => ConfirmedFlightAdapter::VERSION,
            'schedule_adapter_version' => ScheduleEvidenceAdapter::VERSION,
            'table_version' => PayAuditTableBuilder::VERSION,
            'credit_version' => PayCreditBuilder::VERSION,
            'guarantee_version' => PayGuaranteeBuilder::VERSION,
            'rules' => ['version' => PayRuleCatalog::VERSION, 'source' => PayRuleCatalog::SOURCE, 'rules' => PayRuleCatalog::rules()],
            'context' => $selection->context->value,
            'profile' => $profile,
            'selection' => [
                'mode' => $selection->mode->value,
                'label' => $selection->month?->label,
                'starts_on' => $from->toDateString(),
                'ends_on' => $to->toDateString(),
                'cutoff' => $selection->cutoff->toDateString(),
                'partial' => $selection->mode === PayAuditSelectionMode::ExactDates
                    && collect($officialPeriods)->contains(fn (array $period): bool => $period['coverage'] === 'partial'),
            ],
            'official_periods' => $officialPeriods,
            'calendar_documents' => $documents->map(fn (PayCalendarDocument $document): array => [
                'id' => $document->id,
                'year' => $document->calendar->year,
                'original_name' => $document->original_name,
                'sha256' => $document->sha256,
                'published_at' => (string) $document->published_at?->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'activities' => $activities,
            'scheduled' => $scheduled,
            'components' => $components,
            'bid_months' => $bidMonths,
            'table' => $this->table->build($selection, $activities, $scheduled, $components, $reserve, $bidMonths, $dayStatuses, $reserveStatuses, $otherStatements),
            'inputs' => $inputs->whereIn('id', $usedInputIds)->map(fn (PayAuditInput $input): array => [
                'id' => $input->id,
                'type' => $input->type->value,
                'value' => $input->value,
                'entry_id' => $input->logbook_entry_id,
                'revision_id' => $input->logbook_entry_revision_id,
                'leg_id' => $input->pilot_flight_leg_id,
                'leg_revision' => $input->pilot_flight_leg_revision,
                'date' => $input->subject_date?->toDateString(),
                'duty_started_at' => $input->duty_started_at?->utc()->toIso8601ZuluString(),
                'duty_ended_at' => $input->duty_ended_at?->utc()->toIso8601ZuluString(),
                'source' => (string) $input->source,
                'reason' => (string) $input->reason,
            ])->values()->all(),
            'summary' => $this->summary($activities),
            'coverage' => $this->coverage($officialPeriods, $selection),
            'dependencies' => [
                'profile' => $profile,
                'revisions' => $allActivities->mapWithKeys(fn (array $activity): array => [$activity['entry_id'] => $activity['revision_id']])->sortKeys()->all(),
                'legs' => $allActivities->whereNotNull('leg_id')->mapWithKeys(fn (array $activity): array => [(int) $activity['leg_id'] => (int) $activity['leg_revision']])
                    ->union(collect($sources)->flatMap(fn (array $source): array => $source['scheduled'])->mapWithKeys(fn (array $leg): array => [$leg['leg_id'] => $leg['leg_revision']]))
                    ->sortKeys()->all(),
                'reserve' => collect($sources)->flatMap(fn (array $source): array => $source['reserve'])->mapWithKeys(fn (array $activity): array => [$activity['activity_id'] => $activity['activity_revision']])->sortKeys()->all(),
                'awards' => collect($bidMonths)->mapWithKeys(fn (array $month): array => [$month['label'] => ['state' => $month['award']['state'], 'report' => $month['award']['report_id'], 'line' => $month['award']['line_id']]])->all(),
                'period_revisions' => $nearby->pluck('id')->sort()->values()->all(),
                'documents' => $documents->pluck('id')->sort()->values()->all(),
                'inputs' => $usedInputIds,
            ],
        ];
    }

    /**
     * A stable digest of everything the payload was derived from, scoped to the owner.
     *
     * @param  Report  $report
     */
    public static function fingerprint(User $user, array $report): string
    {
        return hash('sha256', json_encode([
            'user' => $user->id,
            'schema' => $report['schema_version'],
            'adapter' => $report['adapter_version'],
            'schedule_adapter' => $report['schedule_adapter_version'],
            'table' => $report['table_version'],
            'credits' => $report['credit_version'],
            'guarantees' => $report['guarantee_version'],
            'context' => $report['context'],
            'selection' => $report['selection'],
            'dependencies' => $report['dependencies'],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * The confirmed flights, schedule legs, reserve days and credit components for one range,
     * taken from records already read for every range the audit covers.
     *
     * @param  Collection<int, CompensationPeriodRevision>  $nearby
     * @param  Collection<int, PayAuditInput>  $inputs
     * @param  Records  $records
     * @return Evidence
     */
    private function evidence(User $user, PayAuditSelection $selection, Collection $nearby, Collection $inputs, array $records): array
    {
        $activities = $this->adapter->activities($user, $selection, $nearby, $inputs, $records['revisions']);
        $scheduled = $this->schedule->legs($user, $selection, array_values(array_filter(array_column($activities, 'leg_id'))), $records['legs']);

        $reserve = $this->schedule->reserveActivities($user, $selection, $records['reserve']);

        return [
            'activities' => $activities,
            'scheduled' => $scheduled,
            'reserve' => $reserve,
            'components' => $this->credits->components($activities, $scheduled, $inputs, $selection, array_values(array_unique(array_merge(...array_column($reserve, 'dates'))))),
        ];
    }

    /**
     * Every contract Month (§2 "Month", the §17.B Bid Period) that the dates touch.
     *
     * @return list<CrewPayPeriod>
     */
    private function contractMonths(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $labels = [];

        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            $labels[CrewPayPeriod::labelForDate($date->toDateString())] = true;
        }

        return array_map(fn (string $label): CrewPayPeriod => new CrewPayPeriod($label), array_keys($labels));
    }

    /**
     * @param  list<Activity>  $activities
     * @return array{completed_block_seconds: int, by_period: array<string, int>, counts: array<string, int>}
     */
    private function summary(array $activities): array
    {
        $counts = ['included' => 0, 'needs_review' => 0, 'excluded' => 0, 'separate_rule' => 0, 'needs_block' => 0, 'prospective' => 0, 'context' => 0];
        $byPeriod = [];
        $total = 0;

        foreach ($activities as $activity) {
            if ($activity['scope'] === 'context') {
                $counts['context']++;

                continue;
            }

            $counts[$activity['inclusion']]++;

            if (! $activity['completed']) {
                $counts['prospective']++;

                continue;
            }

            if (in_array($activity['inclusion'], ['included', 'needs_review'], true) && $activity['block_state'] === 'needs_evidence') {
                $counts['needs_block']++;
            }

            if ($activity['inclusion'] === 'included' && $activity['block_state'] === 'known') {
                $seconds = (int) $activity['block_seconds'];
                $total += $seconds;
                $key = $activity['attributed_period'] ?? 'unassigned';
                $byPeriod[$key] = ($byPeriod[$key] ?? 0) + $seconds;
            }
        }

        ksort($byPeriod);

        return ['completed_block_seconds' => $total, 'by_period' => $byPeriod, 'counts' => $counts];
    }

    /**
     * The part of a column's Month total that counts toward the guarantee: the column's known
     * components marked toward_guarantee. The total's state and missing inputs are kept, so an
     * incomplete Month stays incomplete.
     *
     * @param  Total  $total
     * @param  list<Component>  $components  The Month's credit components.
     * @return Total
     */
    private function towardGuarantee(array $total, array $components): array
    {
        $toward = ExactSeconds::sum(collect($components)
            ->filter(fn (array $component): bool => $component['code'] === $total['code'] && $component['toward_guarantee'] && $component['state'] === 'known')
            ->map(fn (array $component): int|string => $component['credit'] ?? 0)
            ->all());

        return [...$total, 'value' => $total['state'] === 'known' ? $toward : null, 'known_subtotal' => $toward];
    }

    /**
     * @param  list<OfficialPeriod>  $officialPeriods
     * @return list<Coverage>
     */
    private function coverage(array $officialPeriods, PayAuditSelection $selection): array
    {
        $coverage = [];

        if ($officialPeriods === []) {
            $coverage[] = ['key' => 'official_period', 'label' => 'Official payroll month', 'state' => 'needs_evidence', 'note' => 'No published payroll month covers these dates, so payroll-month attribution cannot be applied. Credits and contract-Month guarantees are still shown.'];
        } elseif ($selection->mode === PayAuditSelectionMode::ExactDates && collect($officialPeriods)->contains(fn (array $period): bool => $period['coverage'] === 'partial')) {
            $coverage[] = ['key' => 'official_period', 'label' => 'Official payroll month', 'state' => 'conditional', 'note' => 'These dates cover only part of a payroll month. This is a partial view. Guarantees are still compared over each whole contract Month; DYMBG shows only these dates\' share.'];
        }

        $coverage[] = ['key' => 'credits', 'label' => 'Flight and air deadhead credit', 'state' => 'conditional', 'note' => 'Calculated under §5.E and §5.H.1 in the BLKCR, DHD and REG columns. Flight credit is conditional on the day not being a Scheduled Duty Free Day Off until you state which it was.'];

        $coverage[] = ['key' => 'reserve', 'label' => 'Reserve credit', 'state' => 'conditional', 'note' => 'Each Day you stated you performed R-1, R-2 or R-3 is credited the greater of 4 PCH or that Day\'s flight and deadhead credit (§5.G); RSRV shows the top-up. R-4 earns no reserve credit (§25.D.6). Reserve in your saved schedule counts only once you state what you performed.'];

        $coverage[] = ['key' => 'training', 'label' => 'Training', 'state' => 'conditional', 'note' => 'Each Day you stated you were in Training is TRNG, 4 PCH counted toward Monthly Pay, when fewer than 16 Days of Training are scheduled in the contract Month (§5.N.2). Training on a stated day off is paid once as Duty on a day off (OTDUTY). A Month with 16 or more (§5.N.3) and a Training Day that also has flying, reserve or vacation are not credited.'];

        $coverage[] = ['key' => 'sick', 'label' => 'Sick leave', 'state' => 'conditional', 'note' => 'Sick leave earns no daily credit. In a contract Month with sick Days you recorded, MBPG assumes your sick leave bank covered the Days needed (§7.C.3), and a Hard or Composite Line\'s guarantee is left open because sick leave on the line\'s first Duty Day removes it. The bank is not tracked.'];

        $coverage[] = ['key' => 'cbt', 'label' => 'Computer Based Training', 'state' => 'conditional', 'note' => 'Completing all CQ CBT examinations you recorded is 4 PCH paid in addition to Monthly Pay (§5.N.4.a); a tested special or FAA-required course is 1 PCH counted toward it (§5.N.4.b). One completion per Day.'];

        $coverage[] = ['key' => 'vacation', 'label' => 'Vacation and Personal Days', 'state' => 'conditional', 'note' => 'Each Day you stated was vacation (§5.I, §8.B) or a Personal Day (§8.L.3) is VAC, 4 PCH counted toward Monthly Pay. A vacation Day that also has duty, or falls on a stated day off (§8.C.2), is not credited. The vacation bank is not tracked.'];

        $coverage[] = ['key' => 'guarantees', 'label' => 'Guarantees', 'state' => 'conditional', 'note' => 'Compared per whole contract Month (§5.D.1, §17.B), from MBPG and your bid award\'s line value. Proration for unavailability and Composite and CQ Training Lines are not included.'];

        $coverage[] = ['key' => 'premiums', 'label' => 'Day-off premiums and one-in-seven', 'state' => 'conditional', 'note' => 'Open Time flown on a day you stated was a Scheduled Duty Free Day Off is OTBLK, paid × 1.5 in addition to Monthly Pay (§5.L.1.b). Reserve, deadhead, Training or other non-flight Duty on a stated day off is OTRSRV or OTDUTY: the greatest of 4 PCH, the assignment\'s PCH or the hours from the report and release you recorded, in addition to Monthly Guarantee (§5.L.2). Reserve with no further assignment is 4 PCH. Flying on the same day off, and R-4, are not calculated. Each company-assigned one-in-seven you recorded beyond three in a contract Month is 4 PCH (§5.D.6).'];

        foreach (self::NOT_CALCULATED as $key => $label) {
            $coverage[] = ['key' => $key, 'label' => $label, 'state' => 'unsupported', 'note' => 'Not calculated yet. Compare this part with Rainmaker yourself.'];
        }

        return $coverage;
    }
}
