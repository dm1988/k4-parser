<?php

namespace App\Services\PayAudit;

use App\Enums\PayAuditInputType;
use App\Models\PayAuditInput;
use App\Services\CrewBids\CrewPayPeriod;
use Brick\Math\BigRational;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds the audit's credit components: one per source fact and enabled rule, each with its rule,
 * Day, basis, weight, exact credit and the evidence behind it. The daily table projects these into
 * its leaf columns and composes parents from them, so a credit is never counted twice. A component
 * whose facts are missing carries no credit and says what is missing.
 *
 * `weight` turns the basis into credit hours. `pay_weight` is the multiple of the hourly rate the
 * credit is paid at, and `toward_guarantee` says whether it counts in the Monthly Pay comparison
 * (§5.D.1) or is paid in addition to it (§5.D.2), so money is never added twice.
 *
 * @phpstan-import-type Activity from ConfirmedFlightAdapter
 * @phpstan-import-type ScheduledLeg from ScheduleEvidenceAdapter
 * @phpstan-import-type Seconds from ExactSeconds
 *
 * @phpstan-type Component array{
 *     key: string,
 *     detail_key: string,
 *     label: string,
 *     leg_public_id: ?string,
 *     rule_id: string,
 *     code: 'BLKCR'|'DHD'|'RSRV'|'OTBLK'|'OTRSRV'|'OTDUTY'|'1N7'|'VAC'|'TRNG'|'CBT',
 *     date: string,
 *     state: 'known'|'needs_evidence'|'unsupported',
 *     basis: ?string,
 *     basis_seconds: ?int,
 *     weight: non-empty-string,
 *     credit: Seconds|null,
 *     pay_weight: non-empty-string,
 *     toward_guarantee: bool,
 *     condition: ?string,
 *     entry_id: ?int,
 *     revision_id: ?int,
 *     leg_id: ?int,
 *     leg_revision: ?int,
 *     input_id: ?int,
 *     explanation: string
 * }
 */
class PayCreditBuilder
{
    public const VERSION = 'credits-8+'.PayRuleCatalog::VERSION;

    public const DAY_OFF_CONDITION = 'Assumes this was not a Scheduled Duty Free Day Off; day-off flying is paid under §5.L.1 instead.';

    /** §5.D.6: four PCH for each company-assigned one-in-seven beyond three unpaid in a Bid Month. */
    private const ONE_IN_SEVEN_SECONDS = 4 * 3600;

    private const UNPAID_ONE_IN_SEVENS = 3;

    /** §5.G: the daily minimum for a Day of performed R-1, R-2 or R-3. */
    private const RESERVE_MINIMUM_SECONDS = 4 * 3600;

    /** The reserve types a pilot can state, as §25 names them. */
    public const RESERVE_TYPES = ['r1' => 'R-1 (Standby)', 'r2' => 'R-2 (Short Call Reserve)', 'r3' => 'R-3 (Long Call Reserve)', 'r4' => 'R-4 (Long Call Reserve, Residence)'];

    /** The reserve types §5.G credits; R-4 earns no reserve pay credit (§25.D.6). */
    public const CREDITED_RESERVE = ['r1', 'r2', 'r3'];

    /** §5.I, §8.B and §8.L.3: four PCH for each Day of vacation or Personal Day. */
    private const VACATION_SECONDS = 4 * 3600;

    /** §5.N.2: four PCH for each Day in Training, when fewer than 16 Days are scheduled in the Bid Month. */
    private const TRAINING_SECONDS = 4 * 3600;

    /** §5.N.3: at this many Days of Training in a Bid Month, Monthly Guarantee replaces the daily credit. */
    private const TRAINING_MONTH_DAYS = 16;

    /** §5.N.4: credit for completing all CQ CBT examinations, and for a tested special or FAA-required CBT course. */
    private const CBT_SECONDS = ['cq_complete' => 4 * 3600, 'special_test' => 3600];

    /** §5.L.2: the least that non-flight Duty on a Scheduled Duty Free Day Off pays. */
    private const DAY_OFF_DUTY_MINIMUM_SECONDS = 4 * 3600;

    /** What each vacation statement is called. */
    public const VACATION_TYPES = ['vacation' => 'Vacation', 'personal_day' => 'Personal Day'];

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @param  Collection<int, PayAuditInput>  $inputs  The pilot's active assertions for the context.
     * @param  list<string>  $plannedReserveDates  The Days with reserve in the pilot's saved schedule.
     * @return list<Component>
     */
    public function components(array $activities, array $scheduled, Collection $inputs, PayAuditSelection $selection, array $plannedReserveDates = []): array
    {
        $carriers = $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::DeadheadCarrier && $input->pilot_flight_leg_id !== null)
            ->keyBy('pilot_flight_leg_id');
        $days = self::dayStatuses($inputs);
        $components = [];
        $offDayDeadheads = [];

        foreach ($activities as $activity) {
            if ($activity['scope'] !== 'in_range' || ! $activity['completed'] || in_array($activity['inclusion'], ['excluded'], true)) {
                continue;
            }

            $isDeadheadLeg = $activity['leg_id'] !== null && $activity['participation'] === 'deadhead';
            $day = $days->get($activity['departure_date']);

            if ($isDeadheadLeg && in_array($activity['kind'], ['flight', 'positioning'], true)) {
                $deadhead = $this->deadhead(
                    'entry-'.$activity['entry_public_id'],
                    $activity['departure_date'],
                    (int) $activity['leg_id'],
                    (int) $activity['leg_revision'],
                    (string) $activity['leg_public_id'],
                    trim(($activity['designator'] ?? 'Deadhead').' '.($activity['route'] ?? '')),
                    $activity['scheduled_seconds'],
                    $activity['block_state'] === 'known' ? $activity['block_seconds'] : null,
                    $carriers->get((int) $activity['leg_id']),
                    $activity['entry_id'],
                    $activity['revision_id'],
                );

                if ($day?->value === 'day_off') {
                    $offDayDeadheads[$activity['departure_date']][] = $deadhead;
                    $components[] = $this->paidAsDayOffDuty($deadhead, $day);
                } else {
                    $components[] = $deadhead;
                }
            } elseif ($activity['kind'] === 'flight') {
                $components[] = $this->flight($activity, $day);
            }
        }

        foreach ($scheduled as $leg) {
            if (! $leg['completed']) {
                continue;
            }

            $day = $days->get($leg['departure_date']);
            $offDay = $day?->value === 'day_off';
            $legEvidence = ['leg_id' => $leg['leg_id'], 'leg_revision' => $leg['leg_revision'], 'leg_public_id' => $leg['leg_public_id']];

            if ($offDay && $leg['participation'] !== 'operating') {
                $assignment = $leg['participation'] === 'deadhead'
                    ? $this->deadhead('leg-'.$leg['leg_public_id'], $leg['departure_date'], $leg['leg_id'], $leg['leg_revision'], $leg['leg_public_id'], trim($leg['designator'].' '.$leg['route']), $leg['scheduled_seconds'], null, $carriers->get($leg['leg_id']))
                    : $this->component('leg-'.$leg['leg_public_id'], PayRuleCatalog::SURFACE_DEADHEAD, 'DHD', $leg['departure_date'], 'unsupported', trim($leg['designator'].' '.$leg['route']), explanation: 'Deadhead by surface (§5.H.2) is not calculated yet.', evidence: $legEvidence);
                $offDayDeadheads[$leg['departure_date']][] = $assignment;
                $components[] = $this->paidAsDayOffDuty($assignment, $day);

                continue;
            }

            $components[] = match (true) {
                $offDay => $this->component('leg-'.$leg['leg_public_id'], PayRuleCatalog::OPEN_TIME_SDFDO, 'OTBLK', $leg['departure_date'], 'needs_evidence', trim($leg['designator'].' '.$leg['route']), explanation: $leg['designator'].' is scheduled on your Scheduled Duty Free Day Off but has no confirmed logbook entry.', payWeight: '3/2', towardGuarantee: false, evidence: [...$legEvidence, 'input_id' => $day->id]),
                $leg['participation'] === 'deadhead' => $this->deadhead('leg-'.$leg['leg_public_id'], $leg['departure_date'], $leg['leg_id'], $leg['leg_revision'], $leg['leg_public_id'], trim($leg['designator'].' '.$leg['route']), $leg['scheduled_seconds'], null, $carriers->get($leg['leg_id'])),
                $leg['participation'] === 'ground_transfer' => $this->component('leg-'.$leg['leg_public_id'], PayRuleCatalog::SURFACE_DEADHEAD, 'DHD', $leg['departure_date'], 'unsupported', trim($leg['designator'].' '.$leg['route']), explanation: $leg['designator'].' is a ground transfer. Deadhead by surface (§5.H.2) is not calculated yet.', evidence: ['leg_id' => $leg['leg_id'], 'leg_revision' => $leg['leg_revision'], 'leg_public_id' => $leg['leg_public_id']]),
                default => $this->component('leg-'.$leg['leg_public_id'], PayRuleCatalog::FLIGHT, 'BLKCR', $leg['departure_date'], 'needs_evidence', trim($leg['designator'].' '.$leg['route']), explanation: $leg['designator'].' is scheduled but has no confirmed logbook entry.', evidence: ['leg_id' => $leg['leg_id'], 'leg_revision' => $leg['leg_revision'], 'leg_public_id' => $leg['leg_public_id']]),
            };
        }

        $from = $selection->startsOn->toDateString();
        $to = $selection->endsOn->toDateString();
        $components = [...$components, ...$this->reserve($inputs, $days, $components, $from, $to)];
        $components = [...$components, ...$this->training($inputs, $days, $components, $from, $to)];
        $components = [...$components, ...$this->dayOffDuty($inputs, $days, $offDayDeadheads, $components, $plannedReserveDates, $from, $to)];
        $components = [
            ...$components,
            ...$this->vacation($inputs, $days, $components, $from, $to),
            ...$this->computerBasedTraining($inputs, $days, $from, $to),
            ...array_values(array_filter($this->oneInSevens($inputs), fn (array $component): bool => $component['date'] >= $from && $component['date'] <= $to)),
        ];

        usort($components, fn (array $a, array $b): int => [$a['date'], $a['code'], $a['key']] <=> [$b['date'], $b['code'], $b['key']]);

        return $components;
    }

    /**
     * The pilot's active day-off statements, keyed by Day.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Collection<string, PayAuditInput>
     */
    public static function dayStatuses(Collection $inputs): Collection
    {
        return $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::DayStatus && $input->subject_date !== null)
            ->keyBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString());
    }

    /**
     * The pilot's active reserve statements, keyed by Day.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Collection<string, PayAuditInput>
     */
    public static function reserveStatuses(Collection $inputs): Collection
    {
        return $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::ReserveStatus && $input->subject_date !== null)
            ->keyBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString());
    }

    /**
     * §5.N.4.a: four PCH above MBPG after completing all of the Computer Based Training
     * examinations of the Continuing Qualification program. "Above MBPG" is read as paid in addition
     * to Monthly Pay, as for Open Time on a day off (§5.L.1.b), so it never counts toward the
     * guarantee; that reading is a condition. §5.N.4.b: one PCH for a special or FAA-required course
     * assigned as CBT that requires a test, with no "above" wording, so it counts toward Monthly Pay
     * as accrued PCH (§5.D.1.b). Each is credited on the Day the pilot completed it.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @param  Collection<string, PayAuditInput>  $days
     * @return list<Component>
     */
    private function computerBasedTraining(Collection $inputs, Collection $days, string $from, string $to): array
    {
        $cbt = [];

        foreach (self::cbtStatuses($inputs) as $date => $input) {
            if ($date < $from || $date > $to || ! isset(self::CBT_SECONDS[$input->value])) {
                continue;
            }

            $cq = $input->value === 'cq_complete';
            $conditions = array_filter([
                $cq ? '"Above MBPG" (§5.N.4.a) is read as paid in addition to Monthly Pay, as for Open Time on a day off (§5.L.1.b).' : null,
                $days->get($date)?->value === 'day_off' ? 'Whether CBT on a Scheduled Duty Free Day Off is also Training on a day off (§5.N.5) is not settled.' : null,
            ]);

            $cbt[] = $this->component('cbt-'.$date, PayRuleCatalog::CBT, 'CBT', $date, 'known', $cq ? 'CQ Computer Based Training' : 'Tested CBT course',
                basis: 'cbt_completion', basisSeconds: self::CBT_SECONDS[$input->value], weight: '1', credit: self::CBT_SECONDS[$input->value],
                condition: $conditions === [] ? null : implode(' ', $conditions),
                towardGuarantee: ! $cq,
                explanation: ($cq
                    ? 'Completed all CQ Computer Based Training examinations: 4 PCH above MBPG (§5.N.4.a), paid in addition to Monthly Pay.'
                    : 'Completed a special or FAA-required CBT course with a test: 1 PCH (§5.N.4.b), counted toward Monthly Pay.').' From your statement: '.$input->source.'.',
                evidence: ['input_id' => $input->id]);
        }

        return $cbt;
    }

    /**
     * The pilot's active Computer Based Training statements, keyed by Day.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Collection<string, PayAuditInput>
     */
    public static function cbtStatuses(Collection $inputs): Collection
    {
        return $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::CbtStatus && $input->subject_date !== null)
            ->keyBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString());
    }

    /**
     * The pilot's active sick leave statements, keyed by Day.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Collection<string, PayAuditInput>
     */
    public static function sickStatuses(Collection $inputs): Collection
    {
        return $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::SickStatus && $input->subject_date !== null)
            ->keyBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString());
    }

    /**
     * The Days the pilot stated were sick leave that count against the sick leave bank: not a
     * stated Scheduled Duty Free Day Off (§7.C.5) and not a vacation or Personal Day, which takes
     * precedence over sick leave (§7.G). Sick leave earns no daily credit; it protects Monthly Pay
     * up to MBPG (§7.C.3).
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return list<string>
     */
    public static function sickDays(Collection $inputs, string $from, string $to): array
    {
        $days = self::dayStatuses($inputs);
        $vacation = self::vacationStatuses($inputs);

        return self::sickStatuses($inputs)
            ->filter(fn (PayAuditInput $input, string $date): bool => $input->value === 'sick' && $date >= $from && $date <= $to
                && $days->get($date)?->value !== 'day_off' && ! isset(self::VACATION_TYPES[(string) $vacation->get($date)?->value]))
            ->keys()->sort()->values()->all();
    }

    /**
     * The pilot's active training statements, keyed by Day.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Collection<string, PayAuditInput>
     */
    public static function trainingStatuses(Collection $inputs): Collection
    {
        return $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::TrainingStatus && $input->subject_date !== null)
            ->keyBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString());
    }

    /**
     * §5.N.2: four PCH for each Day in Training when fewer than 16 Days of Training are scheduled
     * in the Bid Month, counted toward Monthly Pay as accrued PCH (§5.D.1.b). The Days are counted
     * per contract Month from the pilot's statements, which may be fewer than were scheduled, so
     * the credit is conditional on that. At 16 or more, §5.N.3 gives Monthly Guarantee instead of
     * the daily credit; which guarantee that is has not been settled, so those Days are not
     * calculated. Training on a stated day off is paid once as Duty on a day off (OTDUTY), with
     * §5.N.5's 4 PCH as the assignment's PCH under §5.L.2. A Day that also has flying, deadhead, reserve or
     * vacation waits for the pilot to resolve it instead of paying both.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @param  Collection<string, PayAuditInput>  $days
     * @param  list<Component>  $components  The Day's flight, deadhead and reserve components.
     * @return list<Component>
     */
    private function training(Collection $inputs, Collection $days, array $components, string $from, string $to): array
    {
        $duty = collect($components)->whereIn('code', ['BLKCR', 'DHD', 'RSRV', 'OTBLK'])->groupBy('date');
        $vacation = self::vacationStatuses($inputs)->filter(fn (PayAuditInput $input): bool => isset(self::VACATION_TYPES[$input->value]));
        $byMonth = self::trainingStatuses($inputs)
            ->filter(fn (PayAuditInput $input): bool => $input->value === 'training')
            ->groupBy(fn (PayAuditInput $input): string => CrewPayPeriod::labelForDate((string) $input->subject_date?->toDateString()));
        $training = [];

        foreach ($byMonth as $label => $recorded) {
            $count = $recorded->count();

            foreach ($recorded as $input) {
                $date = (string) $input->subject_date?->toDateString();

                if ($date < $from || $date > $to) {
                    continue;
                }

                $evidence = ['input_id' => $input->id];
                $dayOff = $days->get($date)?->value === 'day_off';
                $conditions = array_filter([
                    'Assumes fewer than 16 Days of Training were scheduled in '.$label.'; you recorded '.$count.'.',
                    $days->has($date) ? null : 'Assumes this was not a Scheduled Duty Free Day Off; training on a day off is paid under §5.N.5 and §5.L.2 instead.',
                ]);

                $training[] = match (true) {
                    $dayOff => $this->component('training-'.$date, PayRuleCatalog::TRAINING, 'TRNG', $date, 'known', 'Training',
                        basis: 'training_day', weight: '1', credit: 0,
                        explanation: 'Training on your stated Scheduled Duty Free Day Off is paid as Duty on a day off (OTDUTY), not as Training credit.',
                        towardGuarantee: false, evidence: $evidence),
                    $count >= self::TRAINING_MONTH_DAYS => $this->component('training-'.$date, PayRuleCatalog::TRAINING, 'TRNG', $date, 'unsupported', 'Training',
                        explanation: 'You recorded '.$count.' Days of Training in '.$label.'. At 16 or more you receive Monthly Guarantee instead of 4 PCH a Day (§5.N.3); which guarantee applies is not settled, so it is not calculated.',
                        evidence: $evidence),
                    $duty->has($date) || $vacation->has($date) => $this->component('training-'.$date, PayRuleCatalog::TRAINING, 'TRNG', $date, 'needs_evidence', 'Training',
                        explanation: 'You stated this Day was Training, and it also has '.($vacation->has($date) ? 'vacation' : 'flying, deadhead or reserve').'. Check which is right before its 4 PCH counts.',
                        evidence: $evidence),
                    default => $this->component('training-'.$date, PayRuleCatalog::TRAINING, 'TRNG', $date, 'known', 'Training',
                        basis: 'training_day', basisSeconds: self::TRAINING_SECONDS, weight: '1', credit: self::TRAINING_SECONDS,
                        condition: implode(' ', $conditions),
                        explanation: 'Training: 4 PCH (§5.N.2), counted toward Monthly Pay. You recorded '.$count.' Days of Training in '.$label.'. From your statement: '.$input->source.'.',
                        evidence: $evidence),
                };
            }
        }

        return $training;
    }

    /**
     * The pilot's active vacation statements, keyed by Day.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Collection<string, PayAuditInput>
     */
    public static function vacationStatuses(Collection $inputs): Collection
    {
        return $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::VacationStatus && $input->subject_date !== null)
            ->keyBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString());
    }

    /**
     * §5.I and §8.B: four PCH, as hours of Flight Pay, for each Day of vacation; §8.L.3: four PCH
     * for each Personal Day. A vacation Day runs 0000Z to 2359Z (§8.M.1) and counts toward Monthly
     * Pay as accrued PCH (§5.D.1.b). No duty is required on vacation (§8.C.1), so a Day that also
     * has duty waits for the pilot to resolve which applies instead of paying both. A vacation Day
     * on a Scheduled Duty Free Day Off is not deducted from the bank (§8.C.2); whether it pays is
     * not settled, so it is not calculated.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @param  Collection<string, PayAuditInput>  $days
     * @param  list<Component>  $components  The Day's flight, deadhead, reserve and training components.
     * @return list<Component>
     */
    private function vacation(Collection $inputs, Collection $days, array $components, string $from, string $to): array
    {
        $duty = collect($components)
            ->filter(fn (array $component): bool => in_array($component['code'], ['BLKCR', 'DHD', 'RSRV', 'OTBLK', 'TRNG'], true))
            ->groupBy('date');
        $vacation = [];

        foreach (self::vacationStatuses($inputs) as $date => $input) {
            if ($date < $from || $date > $to || ! isset(self::VACATION_TYPES[$input->value])) {
                continue;
            }

            $name = self::VACATION_TYPES[$input->value];
            $clause = $input->value === 'vacation' ? '§5.I, §8.B' : '§8.L.3';
            $evidence = ['input_id' => $input->id];

            $vacation[] = match (true) {
                $days->get($date)?->value === 'day_off' => $this->component('vacation-'.$date, PayRuleCatalog::VACATION, 'VAC', $date, 'unsupported', $name,
                    explanation: $name.' on your stated Scheduled Duty Free Day Off is not deducted from your vacation bank (§8.C.2). Whether it is paid 4 PCH is not settled, so it is not calculated.',
                    evidence: $evidence),
                $duty->has($date) => $this->component('vacation-'.$date, PayRuleCatalog::VACATION, 'VAC', $date, 'needs_evidence', $name,
                    explanation: 'You stated this Day was a '.$name.', and it also has duty. No duty is required on vacation (§8.C.1), so check which is right before its 4 PCH counts.',
                    evidence: $evidence),
                default => $this->component('vacation-'.$date, PayRuleCatalog::VACATION, 'VAC', $date, 'known', $name,
                    basis: 'vacation_day', basisSeconds: self::VACATION_SECONDS, weight: '1', credit: self::VACATION_SECONDS,
                    condition: $days->has($date) ? null : 'Assumes this was not a Scheduled Duty Free Day Off, which is not deducted from your vacation bank (§8.C.2).',
                    explanation: $name.': 4 PCH ('.$clause.'), counted toward Monthly Pay. From your statement: '.$input->source.'.',
                    evidence: $evidence),
            };
        }

        return $vacation;
    }

    /**
     * §5.G: a Day of performed R-1, R-2 or R-3, for any length of time, is credited the greater of
     * four PCH or the actual PCH performed that Day. RSRV is the top-up above the Day's flight and
     * deadhead credit, so REG reaches the greater of the two and the minimum is never added on
     * top. R-4 earns no reserve credit (§25.D.6). Reserve on a stated day off is paid under §5.L.2
     * instead, so it has no RSRV component.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @param  Collection<string, PayAuditInput>  $days
     * @param  list<Component>  $components  The Day's flight and deadhead components.
     * @return list<Component>
     */
    private function reserve(Collection $inputs, Collection $days, array $components, string $from, string $to): array
    {
        $byDay = collect($components)->whereIn('code', ['BLKCR', 'DHD'])->groupBy('date');
        $reserve = [];

        foreach (self::reserveStatuses($inputs) as $date => $input) {
            $type = $input->value;

            if ($date < $from || $date > $to || ! isset(self::RESERVE_TYPES[$type]) || $days->get($date)?->value === 'day_off') {
                continue;
            }

            $name = self::RESERVE_TYPES[$type];
            $condition = $days->has($date) ? null : 'Assumes this was not a Scheduled Duty Free Day Off; reserve on a day off is paid under §5.L.2 instead.';
            $evidence = ['input_id' => $input->id];

            if (! in_array($type, self::CREDITED_RESERVE, true)) {
                $reserve[] = $this->component('reserve-'.$date, PayRuleCatalog::RESERVE, 'RSRV', $date, 'known', $name,
                    basis: 'reserve_minimum', weight: '1', credit: 0, condition: $condition,
                    explanation: $name.' performed: R-4 earns no reserve pay credit (§25.D.6). From your statement: '.$input->source.'.',
                    evidence: $evidence);

                continue;
            }

            $other = $byDay->get($date, collect());

            if ($other->contains(fn (array $component): bool => $component['state'] !== 'known')) {
                $reserve[] = $this->component('reserve-'.$date, PayRuleCatalog::RESERVE, 'RSRV', $date, 'needs_evidence', $name,
                    explanation: $name.' performed: the greater of 4 PCH or the Day\'s actual PCH (§5.G). The top-up depends on this Day\'s flight and deadhead credit, which is incomplete.',
                    evidence: $evidence);

                continue;
            }

            $otherSeconds = ExactSeconds::sum($other->map(fn (array $component): int|string => $component['credit'] ?? 0)->all());
            $remaining = BigRational::of(self::RESERVE_MINIMUM_SECONDS)->minus(ExactSeconds::rational($otherSeconds));
            $topUp = $remaining->isPositive() ? ExactSeconds::store($remaining) : 0;

            $reserve[] = $this->component('reserve-'.$date, PayRuleCatalog::RESERVE, 'RSRV', $date, 'known', $name,
                basis: 'reserve_minimum', basisSeconds: self::RESERVE_MINIMUM_SECONDS, weight: '1', credit: $topUp, condition: $condition,
                explanation: $name.' performed: the greater of 4 PCH or the Day\'s actual PCH (§5.G). '.($topUp === 0
                    ? 'The Day\'s flight and deadhead credit, '.$this->clock(ExactSeconds::displaySeconds($otherSeconds)).', is at least 4 PCH, so reserve adds nothing.'
                    : 'The Day\'s flight and deadhead credit is '.$this->clock(ExactSeconds::displaySeconds($otherSeconds)).', so reserve adds '.$this->clock(ExactSeconds::displaySeconds($topUp)).'.').' From your statement: '.$input->source.'.',
                evidence: $evidence);
        }

        return $reserve;
    }

    /**
     * §5.D.6: the pilot's recorded company-assigned one-in-sevens, counted per contract Month in
     * date order. The first three are unpaid; each later one earns four PCH on its Day. A
     * recorded one-in-seven is a known zero until it is the fourth or later.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return list<Component>
     */
    private function oneInSevens(Collection $inputs): array
    {
        $components = [];
        $byMonth = $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::OneInSeven && $input->value === 'assigned' && $input->subject_date !== null)
            ->sortBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString())
            ->groupBy(fn (PayAuditInput $input): string => CrewPayPeriod::labelForDate((string) $input->subject_date?->toDateString()));

        foreach ($byMonth as $label => $recorded) {
            foreach ($recorded->values() as $index => $input) {
                $date = (string) $input->subject_date?->toDateString();
                $ordinal = $index + 1;
                $paid = $ordinal > self::UNPAID_ONE_IN_SEVENS;

                $components[] = $this->component(
                    'one-in-seven-'.$date, PayRuleCatalog::ONE_IN_SEVEN, '1N7', $date, 'known', 'One-in-seven',
                    basis: 'one_in_seven', weight: '1', credit: $paid ? self::ONE_IN_SEVEN_SECONDS : 0,
                    condition: 'Counts only the company-assigned one-in-sevens you recorded for '.$label.'.',
                    explanation: $paid
                        ? 'Company-assigned one-in-seven number '.$ordinal.' in '.$label.': 4 PCH (§5.D.6). From your statement: '.$input->source.'.'
                        : 'Company-assigned one-in-seven number '.$ordinal.' in '.$label.': one of the three unpaid (§5.D.6). From your statement: '.$input->source.'.',
                    evidence: ['input_id' => $input->id],
                );
            }
        }

        return $components;
    }

    /**
     * The pilot's active day-off duty statements, keyed by Day.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Collection<string, PayAuditInput>
     */
    public static function dutyStatements(Collection $inputs): Collection
    {
        return $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::DayOffDuty && $input->subject_date !== null)
            ->keyBy(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString());
    }

    /**
     * §5.L.2: non-flight Duty on a Scheduled Duty Free Day Off (reserve, deadhead, training or another
     * company assignment) is paid the greatest of four PCH, the assignment's PCH or the actual hours of
     * Duty, above Monthly Guarantee, so it never counts toward it. It is one amount for the Day: the
     * alternatives are never added together. Duty runs from report to release (§18.B), from the pilot's
     * statement. Reserve alone is OTRSRV; any other non-flight Duty is OTDUTY.
     *
     * Performed R-1 to R-3 with no further assignment pays its 4 PCH, the supported minimum: the
     * clause does not require pay for every reserve hour, so reported standby above 4 hours is named
     * but not credited. A deadhead or training on the Day is a further assignment, so its Duty hours
     * count. Training on a day off is paid once: §5.N.5's 4 PCH is read as the assignment's PCH in
     * the greater-of, a provisional reading carried as a condition. Flying the same Day is paid under
     * §5.L.1 and R-4 earns no reserve credit (§25.D.6); how each combines with §5.L.2 is not settled,
     * so those Days are not calculated.
     *
     * @param  Collection<int, PayAuditInput>  $inputs
     * @param  Collection<string, PayAuditInput>  $days
     * @param  array<string, list<Component>>  $offDayDeadheads  Each day-off Day's deadhead, credited as if it were not on a day off.
     * @param  list<Component>  $components  The Day's other components.
     * @param  list<string>  $plannedReserveDates
     * @return list<Component>
     */
    private function dayOffDuty(Collection $inputs, Collection $days, array $offDayDeadheads, array $components, array $plannedReserveDates, string $from, string $to): array
    {
        $statements = self::dutyStatements($inputs);
        $reserve = self::reserveStatuses($inputs);
        $training = self::trainingStatuses($inputs)->filter(fn (PayAuditInput $input): bool => $input->value === 'training');
        $flying = collect($components)->where('code', 'OTBLK')->groupBy('date');
        $planned = array_flip($plannedReserveDates);
        $reported = $statements->filter(fn (PayAuditInput $input): bool => $input->value === 'reported' && $input->duty_started_at !== null && $input->duty_ended_at !== null);
        $dates = collect([...array_keys($offDayDeadheads), ...$statements->keys(), ...$reserve->keys(), ...$training->keys(), ...$plannedReserveDates])
            ->unique()->filter(fn (string $date): bool => $date >= $from && $date <= $to)->sort()->values();
        $duty = [];

        foreach ($dates as $date) {
            $day = $days->get($date);
            $statement = $statements->get($date);
            $reserveType = isset(self::RESERVE_TYPES[(string) $reserve->get($date)?->value]) ? (string) $reserve->get($date)?->value : null;
            $plannedOnly = isset($planned[$date]) && ! $reserve->has($date);
            $deadheads = $offDayDeadheads[$date] ?? [];
            $hasTraining = $training->has($date);

            if ($day?->value !== 'day_off') {
                if ($statement?->value === 'reported') {
                    $duty[] = $this->component('day-off-duty-'.$date, PayRuleCatalog::NONFLIGHT_SDFDO, 'OTDUTY', $date, 'needs_evidence', 'Duty on a day off',
                        explanation: $day === null
                            ? 'You recorded Duty on a day off, but not whether this Day was a Scheduled Duty Free Day Off. §5.L.2 applies only then, so state it.'
                            : 'You recorded Duty on a day off, but you stated this Day was not a Scheduled Duty Free Day Off. Check which is right.',
                        towardGuarantee: false, evidence: ['input_id' => $statement->id]);
                }

                continue;
            }

            if ($deadheads === [] && $reserveType === null && ! $plannedOnly && ! $hasTraining && $statement?->value !== 'reported') {
                continue;
            }

            $code = $deadheads === [] && ! $hasTraining && ($reserveType !== null || $plannedOnly) ? 'OTRSRV' : 'OTDUTY';
            $label = implode(' · ', array_filter([
                $reserveType === null ? null : self::RESERVE_TYPES[$reserveType],
                $plannedOnly ? 'Planned reserve' : null,
                $hasTraining ? 'Training' : null,
                ...array_column($deadheads, 'label'),
            ])) ?: 'Duty on a day off';
            $evidence = ['input_id' => $statement->id ?? $reserve->get($date)->id ?? $day->id];
            $source = ' Day off from your statement: '.$day->source.'.';
            $rule = 'Non-flight Duty on your Scheduled Duty Free Day Off is paid the greatest of 4 PCH, the assignment\'s PCH or the actual hours of Duty, in addition to Monthly Guarantee (§5.L.2).';

            $unsupported = match (true) {
                $flying->has($date) => 'This day off also has flying, paid × 1.5 under §5.L.1 (OTBLK). Whether its non-flight Duty is also paid under §5.L.2 is not settled, so it is not calculated.',
                $reserveType === 'r4' => 'R-4 earns no reserve pay credit (§25.D.6). Whether R-4 on a day off is Duty paid under §5.L.2 is not settled, so it is not calculated.',
                default => null,
            };

            if ($unsupported !== null) {
                $duty[] = $this->component('day-off-duty-'.$date, PayRuleCatalog::NONFLIGHT_SDFDO, $code, $date, 'unsupported', $label, explanation: $unsupported, towardGuarantee: false, evidence: $evidence);

                continue;
            }

            $missing = match (true) {
                $plannedOnly => 'Reserve is in your saved schedule for this day off. State whether you performed it and which type: '.$rule,
                $statement === null && $deadheads !== [] => 'Record when you reported and were released for this day off\'s deadhead. '.$rule,
                $statement?->value === 'not_reported' && ($deadheads !== [] || $hasTraining) => 'You stated you did not report for Duty on this day off, but it has '.($hasTraining ? 'Training' : 'deadhead').'. Check which is right.',
                $statement?->value === 'reported' && $reported->contains(fn (PayAuditInput $other): bool => $other->id !== $statement->id && $this->overlaps($statement, $other)) => 'Your Duty on this day off overlaps the Duty you recorded on another Day. Correct one of them so no hour is paid twice.',
                default => null,
            };

            if ($missing !== null) {
                $duty[] = $this->component('day-off-duty-'.$date, PayRuleCatalog::NONFLIGHT_SDFDO, $code, $date, 'needs_evidence', $label, explanation: $missing, towardGuarantee: false, evidence: $evidence);

                continue;
            }

            $trainingReading = $hasTraining ? 'Reads §5.N.5\'s 4 PCH for Training on a day off as the assignment\'s PCH under §5.L.2, so one amount is paid. §5.N.5 says "in addition to MBPG" and §5.D.2 lists accrued PCH and §5.L credit separately, so payroll may apply them differently.' : null;

            if ($statement?->value !== 'reported' || $statement->duty_started_at === null || $statement->duty_ended_at === null) {
                $conditions = array_filter([
                    $statement === null ? ($hasTraining ? 'Assumes your Duty was no longer than 4 hours. Record your report and release if it was.' : 'Assumes you were not called out to another assignment. Record your report and release if you were.') : null,
                    $trainingReading,
                ]);
                $duty[] = $this->component('day-off-duty-'.$date, PayRuleCatalog::NONFLIGHT_SDFDO, $code, $date, 'known', $label,
                    basis: 'day_off_duty_minimum', basisSeconds: self::DAY_OFF_DUTY_MINIMUM_SECONDS, weight: '1', credit: self::DAY_OFF_DUTY_MINIMUM_SECONDS,
                    condition: $conditions === [] ? null : implode(' ', $conditions),
                    explanation: $rule.' '.$label.': 4 PCH.'.$source,
                    towardGuarantee: false, evidence: $evidence);

                continue;
            }

            $startsAt = $statement->duty_started_at->utc();
            $endsAt = $statement->duty_ended_at->utc();
            $dutySeconds = (int) $startsAt->diffInSeconds($endsAt, true);
            $knownDeadheads = array_filter($deadheads, fn (array $component): bool => $component['state'] === 'known');
            $deadheadSeconds = ExactSeconds::sum(array_map(fn (array $component): int|string => $component['credit'] ?? 0, $knownDeadheads));
            $standbyOnly = $deadheads === [] && ! $hasTraining && $reserveType !== null;
            $greatest = collect([self::DAY_OFF_DUTY_MINIMUM_SECONDS, $standbyOnly ? 0 : $dutySeconds, $deadheadSeconds])
                ->reduce(fn (int|string $carry, int|string $seconds): int|string => ExactSeconds::rational($seconds)->isGreaterThan(ExactSeconds::rational($carry)) ? $seconds : $carry, 0);
            $dayStart = CarbonImmutable::parse($date, 'UTC')->startOfDay();
            $conditions = array_filter([
                ! $standbyOnly && ($startsAt->lt($dayStart) || $endsAt->gt($dayStart->addDay())) ? 'Your Duty runs past 0000Z; all of it is counted on '.$date.'. How §5.L.2 treats Duty that spans two Days is not settled.' : null,
                count($knownDeadheads) < count($deadheads) ? 'Assumes each deadhead\'s own credit (§5.H) is no more than your Duty hours.' : null,
                $standbyOnly && $dutySeconds > self::DAY_OFF_DUTY_MINIMUM_SECONDS ? 'Credits the 4 PCH supported for reserve with no further assignment. The '.$this->clock($dutySeconds - self::DAY_OFF_DUTY_MINIMUM_SECONDS).' of reported Duty above it is not credited, because §5.L.2 does not require pay for every hour of a reserve assignment.'
                    .($reserveType === 'r1' ? ' R-1\'s Duty Time begins when you report to the designated location (§25.A), the strongest case for counting all of it.' : '') : null,
                $deadheads === [] && $reserveType === null && ! $hasTraining ? 'Assumes this Duty was a company assignment other than flying, such as a meeting or a check.' : null,
                $trainingReading,
            ]);

            $duty[] = $this->component('day-off-duty-'.$date, PayRuleCatalog::NONFLIGHT_SDFDO, $code, $date, 'known', $label,
                basis: 'day_off_duty', basisSeconds: $dutySeconds, weight: '1', credit: $greatest,
                condition: $conditions === [] ? null : implode(' ', $conditions),
                explanation: $rule.' '.$label.': reported '.$startsAt->format('Y-m-d H:i').'Z, released '.$endsAt->format('Y-m-d H:i').'Z, '.$this->clock($dutySeconds).' of Duty'
                    .($deadheadSeconds === 0 ? '' : '; deadhead credit '.$this->clock(ExactSeconds::displaySeconds($deadheadSeconds)))
                    .'. Credited '.$this->clock(ExactSeconds::displaySeconds($greatest)).'. From your statement: '.$statement->source.'.',
                towardGuarantee: false, evidence: $evidence);
        }

        return $duty;
    }

    /**
     * Whether two reported duty periods share any time.
     */
    private function overlaps(PayAuditInput $duty, PayAuditInput $other): bool
    {
        return $duty->duty_started_at !== null && $duty->duty_ended_at !== null && $other->duty_started_at !== null && $other->duty_ended_at !== null
            && $duty->duty_started_at->lt($other->duty_ended_at) && $other->duty_started_at->lt($duty->duty_ended_at);
    }

    /**
     * A deadhead on a stated day off is paid with the Day's non-flight Duty under §5.L.2, so it adds
     * nothing to regular credit. Its own credit is kept only as the assignment's PCH there.
     *
     * @param  Component  $deadhead
     * @return Component
     */
    private function paidAsDayOffDuty(array $deadhead, PayAuditInput $day): array
    {
        return $this->component($deadhead['detail_key'], PayRuleCatalog::NONFLIGHT_SDFDO, 'DHD', $deadhead['date'], 'known', $deadhead['label'],
            basis: 'day_off_duty', weight: '1', credit: 0,
            explanation: $deadhead['label'].' is on your Scheduled Duty Free Day Off, so it is paid with the Day\'s Duty on a day off (§5.L.2, OTDUTY), not as deadhead credit.',
            towardGuarantee: false,
            evidence: ['entry_id' => $deadhead['entry_id'], 'revision_id' => $deadhead['revision_id'], 'leg_id' => $deadhead['leg_id'], 'leg_revision' => $deadhead['leg_revision'], 'leg_public_id' => $deadhead['leg_public_id'], 'input_id' => $day->id]);
    }

    /**
     * §5.E: one PCH per hour of actual block, on the departure Day. On a Day the pilot stated was a
     * Scheduled Duty Free Day Off the flying can only be an Open Time award (§5.L.1.a), so it is
     * OTBLK instead: the same credit hours, paid at 1.5 times and in addition to Monthly Pay
     * (§5.L.1.b, §5.D.2). Without a statement, the credit is conditional on the Day not being one.
     *
     * @param  Activity  $activity
     * @return Component
     */
    private function flight(array $activity, ?PayAuditInput $day): array
    {
        $key = 'entry-'.$activity['entry_public_id'];
        $name = $activity['designator'] ?? 'Flight';
        $label = trim($name.' '.($activity['route'] ?? ''));
        $offDay = $day?->value === 'day_off';
        [$ruleId, $code, $payWeight] = $offDay ? [PayRuleCatalog::OPEN_TIME_SDFDO, 'OTBLK', '3/2'] : [PayRuleCatalog::FLIGHT, 'BLKCR', '1'];
        $evidence = ['entry_id' => $activity['entry_id'], 'revision_id' => $activity['revision_id'], 'leg_id' => $activity['leg_id'], 'leg_revision' => $activity['leg_revision'], 'leg_public_id' => $activity['leg_public_id'], 'input_id' => $day?->id];

        if ($activity['inclusion'] === 'needs_review') {
            return $this->component($key, $ruleId, $code, $activity['departure_date'], 'needs_evidence', $label, explanation: $name.' needs review before it counts.', payWeight: $payWeight, towardGuarantee: ! $offDay, evidence: $evidence);
        }

        if ($activity['block_state'] !== 'known' || $activity['block_seconds'] === null) {
            return $this->component($key, $ruleId, $code, $activity['departure_date'], 'needs_evidence', $label, explanation: $name.' has no known actual block. '.($activity['block_note'] ?? ''), payWeight: $payWeight, towardGuarantee: ! $offDay, evidence: $evidence);
        }

        return $this->component(
            $key, $ruleId, $code, $activity['departure_date'], 'known', $label,
            basis: 'actual_block', basisSeconds: $activity['block_seconds'], weight: '1', credit: $activity['block_seconds'],
            payWeight: $payWeight, towardGuarantee: ! $offDay,
            condition: $day === null ? self::DAY_OFF_CONDITION : null,
            explanation: $offDay
                ? $name.' on your Scheduled Duty Free Day Off: actual block '.$this->clock($activity['block_seconds']).' paid × 1.5 in addition to Monthly Pay (§5.L.1.b, §5.D.2). Day off from your statement: '.$day->source.'.'
                : $name.': actual block '.$this->clock($activity['block_seconds']).' × 1 (§5.E).',
            evidence: $evidence,
        );
    }

    /**
     * §5.H.1: 50% of scheduled block on a passenger carrier, or 50% of actual block on a
     * non-passenger carrier, for one segment. The carrier category comes only from the pilot's
     * confirmation for the current leg revision.
     *
     * @return Component
     */
    private function deadhead(string $key, string $date, int $legId, int $legRevision, string $legPublicId, string $name, ?int $scheduledSeconds, ?int $actualSeconds, ?PayAuditInput $carrier, ?int $entryId = null, ?int $revisionId = null): array
    {
        $evidence = ['entry_id' => $entryId, 'revision_id' => $revisionId, 'leg_id' => $legId, 'leg_revision' => $legRevision, 'leg_public_id' => $legPublicId];

        if ($carrier === null) {
            return $this->component($key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'needs_evidence', $name, explanation: 'Confirm whether deadhead '.$name.' was on a passenger or a non-passenger carrier.', evidence: $evidence);
        }

        if ($carrier->pilot_flight_leg_revision !== $legRevision) {
            return $this->component($key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'needs_evidence', $name, explanation: 'Deadhead '.$name.' changed after you confirmed its carrier. Confirm it again.', evidence: $evidence);
        }

        $evidence['input_id'] = $carrier->id;
        $passenger = $carrier->value === 'passenger';
        $basisSeconds = $passenger ? $scheduledSeconds : $actualSeconds;

        if ($basisSeconds === null) {
            return $this->component($key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'needs_evidence', $name, explanation: $passenger
                ? 'Deadhead '.$name.' has no scheduled times, which a passenger-carrier deadhead is credited from.'
                : 'Deadhead '.$name.' needs a confirmed logbook entry with OUT and IN, which a non-passenger-carrier deadhead is credited from.', evidence: $evidence);
        }

        return $this->component(
            $key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'known', $name,
            basis: $passenger ? 'scheduled_block' : 'actual_block', basisSeconds: $basisSeconds, weight: '1/2',
            credit: ExactSeconds::weighted($basisSeconds, '1/2'),
            explanation: 'Deadhead '.$name.' on a '.($passenger ? 'passenger' : 'non-passenger').' carrier: '.($passenger ? 'scheduled' : 'actual').' block '.$this->clock($basisSeconds).' × 50% (§5.H.1). Carrier from your confirmation: '.$carrier->source.'.',
            evidence: $evidence,
        );
    }

    /**
     * @param  'BLKCR'|'DHD'|'RSRV'|'OTBLK'|'OTRSRV'|'OTDUTY'|'1N7'|'VAC'|'TRNG'|'CBT'  $code
     * @param  'known'|'needs_evidence'|'unsupported'  $state
     * @param  non-empty-string  $weight
     * @param  Seconds|null  $credit
     * @param  non-empty-string  $payWeight
     * @param  array{entry_id?: ?int, revision_id?: ?int, leg_id?: ?int, leg_revision?: ?int, leg_public_id?: ?string, input_id?: ?int}  $evidence
     * @return Component
     */
    private function component(
        string $key,
        string $ruleId,
        string $code,
        string $date,
        string $state,
        string $label,
        string $explanation,
        ?string $basis = null,
        ?int $basisSeconds = null,
        string $weight = '1',
        int|string|null $credit = null,
        ?string $condition = null,
        string $payWeight = '1',
        bool $towardGuarantee = true,
        array $evidence = [],
    ): array {
        return [
            'key' => $code.':'.$key,
            'detail_key' => $key,
            'label' => $label,
            'leg_public_id' => $evidence['leg_public_id'] ?? null,
            'rule_id' => $ruleId,
            'code' => $code,
            'date' => $date,
            'state' => $state,
            'basis' => $basis,
            'basis_seconds' => $basisSeconds,
            'weight' => $weight,
            'credit' => $credit,
            'pay_weight' => $payWeight,
            'toward_guarantee' => $towardGuarantee,
            'condition' => $condition,
            'entry_id' => $evidence['entry_id'] ?? null,
            'revision_id' => $evidence['revision_id'] ?? null,
            'leg_id' => $evidence['leg_id'] ?? null,
            'leg_revision' => $evidence['leg_revision'] ?? null,
            'input_id' => $evidence['input_id'] ?? null,
            'explanation' => trim($explanation),
        ];
    }

    private function clock(int $seconds): string
    {
        return intdiv($seconds, 3600).':'.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).($seconds % 60 === 0 ? '' : ':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT));
    }
}
