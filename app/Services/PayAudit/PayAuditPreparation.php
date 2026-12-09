<?php

namespace App\Services\PayAudit;

use App\Enums\FlightParticipation;
use App\Enums\PayAuditInputType;
use App\Enums\PayAuditSelectionMode;
use App\Enums\PayAuditTaskStatus;
use App\Enums\ScheduleActivityKind;
use App\Models\LogbookEntry;
use App\Models\PayAuditInput;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleImport;
use App\Models\User;
use App\Services\Logbook\LogbookDuplicateFinder;
use App\Services\PilotSchedule\FlightsNeedingLogbookEntries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The checklist a pilot works through before reading a pay audit: profile and bid context,
 * schedule coverage, flight actuals and non-flight facts, then what the results can and cannot
 * show. Every status is recomputed from saved records on each visit, so leaving the page, finishing
 * a task elsewhere and coming back picks up where the pilot was. Nothing here is inferred: a planned
 * reserve or training day, a blank day, or a scheduled time only marks where a fact is needed.
 *
 * @phpstan-import-type Report from PayAuditReportBuilder
 *
 * @phpstan-type Action array{label: string, href?: string, day?: array{type: string, date: string}}
 * @phpstan-type Item array{key: string, label: string, detail: ?string, action: ?Action}
 * @phpstan-type Task array{key: string, title: string, status: PayAuditTaskStatus, summary: string, why: string, items: list<Item>, inline: ?string, action: ?Action}
 * @phpstan-type Step array{key: string, letter: string, title: string, status: PayAuditTaskStatus, note: ?string, tasks: list<Task>}
 * @phpstan-type Results array{calculated: list<string>, zero: list<string>, conditional: array<string, list<string>>, waiting: list<string>, unsupported: list<string>, guarantees: list<string>, notCalculated: list<string>}
 * @phpstan-type Preparation array{steps: list<Step>, open: int, complete: int, counted: int, unsupported: int, duplicates: int, results: Results}
 */
class PayAuditPreparation
{
    /** Credit columns whose value depends on whether the Day was a Scheduled Duty Free Day Off, in either reading. */
    private const DAY_OFF_SENSITIVE = ['BLKCR', 'DHD', 'RSRV', 'TRNG', 'VAC', 'OTBLK', 'OTRSRV', 'OTDUTY'];

    /** Day statements the schedule cannot show, recorded only when they happened. */
    private const IF_APPLICABLE = [PayAuditInputType::VacationStatus, PayAuditInputType::SickStatus, PayAuditInputType::CbtStatus, PayAuditInputType::OneInSeven, PayAuditInputType::DayOffDuty];

    /** How many affected dates or records one task lists before summarising the rest. */
    private const ITEM_LIMIT = 12;

    public function __construct(
        private ScheduleEvidenceAdapter $schedule,
        private FlightsNeedingLogbookEntries $needingEntries,
        private LogbookDuplicateFinder $duplicates,
    ) {}

    /**
     * @param  Report  $report  The audit built for the same owner and selection.
     * @return Preparation
     */
    public function build(User $user, PayAuditSelection $selection, array $report): array
    {
        $audit = $selection->query();
        $lastActual = $selection->endsOn->min($selection->cutoff);
        $inputs = $user->payAuditInputs()->active()->where('context', $selection->context)
            ->whereNotNull('subject_date')
            ->whereBetween('subject_date', [$selection->startsOn->toDateString(), $selection->endsOn->toDateString()])
            ->get();
        $pairs = $this->duplicates->pairs($user, $selection->startsOn, $selection->endsOn);

        $steps = [
            $this->step('profile', 'A', 'Profile and bid context', null, $this->profileTasks($user, $report)),
            $this->step('coverage', 'B', 'Schedule coverage', $this->periodNote($report), [$this->coverageTask($user, $selection), $this->periodTask($report, $selection)]),
            $this->step('actuals', 'C', 'Flight actuals', $this->prospectiveNote($report), $this->actualTasks($user, $selection, $report, $audit, $lastActual, $pairs)),
            $this->step('days', 'D', 'Non-flight facts', null, $this->dayTasks($user, $selection, $report, $inputs, $lastActual)),
        ];
        $tasks = collect($steps)->flatMap(fn (array $step): array => $step['tasks']);
        $counted = $tasks->filter(fn (array $task): bool => $task['status']->isCounted());

        return [
            'steps' => $steps,
            'open' => $counted->filter(fn (array $task): bool => $task['status']->isOpen())->count(),
            'complete' => $counted->where('status', PayAuditTaskStatus::Complete)->count(),
            'counted' => $counted->count(),
            'unsupported' => $counted->where('status', PayAuditTaskStatus::Unsupported)->count(),
            'duplicates' => count($pairs),
            'results' => $this->results($report),
        ];
    }

    /**
     * @param  list<Task>  $tasks
     * @return Step
     */
    private function step(string $key, string $letter, string $title, ?string $note, array $tasks): array
    {
        return ['key' => $key, 'letter' => $letter, 'title' => $title, 'status' => PayAuditTaskStatus::worst(array_column($tasks, 'status')), 'note' => $note, 'tasks' => $tasks];
    }

    /**
     * @param  list<Item>  $items
     * @param  ?Action  $action
     * @return Task
     */
    private function task(string $key, string $title, PayAuditTaskStatus $status, string $summary, string $why, array $items = [], ?array $action = null, ?string $inline = null): array
    {
        return ['key' => $key, 'title' => $title, 'status' => $status, 'summary' => $summary, 'why' => $why, 'items' => $items, 'inline' => $inline, 'action' => $action];
    }

    /**
     * @param  ?Action  $action
     * @return Item
     */
    private function item(string $key, string $label, ?string $detail = null, ?array $action = null): array
    {
        return ['key' => $key, 'label' => $label, 'detail' => $detail, 'action' => $action];
    }

    /**
     * A. Fleet and the bid award of each contract Month the dates touch (§5.F, §17.E).
     *
     * @param  Report  $report
     * @return list<Task>
     */
    private function profileTasks(User $user, array $report): array
    {
        $profile = ['label' => 'Open profile', 'href' => route('profile.edit').'#k4-bids-preferences'];
        $fleet = $report['profile']['fleet'];
        $position = $report['profile']['position'];
        $positionWhy = 'Saved with each audit so you can compare it with Rainmaker. Pay rates are not calculated, so position does not change any value here.';
        $tasks = [
            $fleet === null
                ? $this->task('fleet', 'Fleet', PayAuditTaskStatus::NeedsInput, 'Your profile has no fleet.', 'Your bid award, and the line value it guarantees, are found by fleet (§5.F, §17.E).', action: $profile)
                : $this->task('fleet', 'Fleet', PayAuditTaskStatus::Complete, $fleet['code'].' · '.$fleet['name'].', from your profile.', 'Your bid award, and the line value it guarantees, are found by fleet (§5.F, §17.E).', action: [...$profile, 'label' => 'Change in profile']),
            $position === null
                ? $this->task('position', 'Position', PayAuditTaskStatus::NeedsInput, 'Your profile has no bid seat.', $positionWhy, action: $profile)
                : $this->task('position', 'Position', PayAuditTaskStatus::Complete, ($position === 'CA' ? 'Captain' : 'First Officer').', from your profile.', $positionWhy, action: [...$profile, 'label' => 'Change in profile']),
        ];

        foreach ($report['bid_months'] as $month) {
            $award = $month['award'];
            $range = $month['starts_on'].' to '.$month['ends_on'];
            $why = 'The '.$month['label'].' guarantee compares your credit with MBPG and your awarded line\'s value over the whole contract Month (§5.D.1, §5.F).';
            $bids = ['label' => 'Open K4 Bids', 'href' => route('crew-bids.index')];
            [$status, $summary, $action] = match (true) {
                $award['state'] === 'known' => [PayAuditTaskStatus::Complete, 'Line '.$award['line_id'].' · '.($award['line_type'] === 'reserve' ? 'reserve line' : 'hard line').'.', null],
                $award['state'] === 'unsupported' => [PayAuditTaskStatus::Unsupported, (string) $award['reason'], null],
                $fleet === null => [PayAuditTaskStatus::NeedsInput, (string) $award['reason'], $profile],
                $award['line_id'] !== null => [PayAuditTaskStatus::Unsupported, (string) $award['reason'], $bids],
                default => [PayAuditTaskStatus::NeedsInput, (string) $award['reason'], $bids],
            };
            $tasks[] = $this->task('award-'.$month['label'], 'Bid award · '.$month['label'], $status, $summary, $why, [$this->item('month-'.$month['label'], 'Contract Month '.$month['label'], $range)], $action);
        }

        return $tasks;
    }

    /**
     * B. Which selected dates an imported schedule covers. An uncovered day is a gap in the
     * evidence, never a day off.
     *
     * @return Task
     */
    private function coverageTask(User $user, PayAuditSelection $selection): array
    {
        $from = $selection->startsOn->toDateString();
        $to = $selection->endsOn->toDateString();
        $imports = $user->scheduleImports()
            ->whereNotNull('coverage_starts_on')->whereNotNull('coverage_ends_on')
            ->where('coverage_starts_on', '<=', $to)->where('coverage_ends_on', '>=', $from)
            ->orderBy('coverage_starts_on')->orderBy('id')->get();
        $covered = [];

        foreach ($imports as $import) {
            for ($date = $import->coverage_starts_on->max($selection->startsOn); $date->lessThanOrEqualTo($import->coverage_ends_on->min($selection->endsOn)); $date = $date->addDay()) {
                $covered[$date->toDateString()] = true;
            }
        }

        $gaps = $this->runs($selection->startsOn, $selection->endsOn, fn (string $date): bool => ! isset($covered[$date]));
        $why = 'Scheduled flights, reserve and training come from imported schedules. On a day no import covers, a missing flight or reserve cannot be noticed, and the day is never treated as a day off.';

        if ($gaps === []) {
            return $this->task('schedule', 'Imported schedule', PayAuditTaskStatus::Complete, 'Imported schedules cover every selected day.', $why,
                $this->limited($imports->map(fn (ScheduleImport $import): array => $this->item('import-'.$import->public_id, $import->label, $import->coverage_starts_on->toDateString().' to '.$import->coverage_ends_on->toDateString()))->all()),
                ['label' => 'Open schedule', 'href' => route('schedule.index', ['month' => $selection->startsOn->format('Y-m')])]);
        }

        return $this->task('schedule', 'Imported schedule', PayAuditTaskStatus::NeedsInput,
            $imports->isEmpty() ? 'No imported schedule covers these dates.' : trans_choice('{1} :count stretch of days has no imported schedule.|[2,*] :count stretches of days have no imported schedule.', count($gaps), ['count' => count($gaps)]),
            $why,
            $this->limited(array_map(fn (array $gap): array => $this->item('gap-'.$gap[0], $gap[0] === $gap[1] ? $gap[0] : $gap[0].' to '.$gap[1], 'No imported schedule',
                ['label' => 'Import a schedule', 'href' => route('schedule.index', ['month' => substr($gap[0], 0, 7)])]), $gaps)),
            ['label' => 'Import a schedule', 'href' => route('schedule.index', ['month' => substr($gaps[0][0], 0, 7)])]);
    }

    /**
     * B. Whether a published payroll month covers the dates, and whether they are all of it.
     *
     * @param  Report  $report
     * @return Task
     */
    private function periodTask(array $report, PayAuditSelection $selection): array
    {
        $periods = $report['official_periods'];
        $why = 'Flight credit is attributed to the payroll month that pays it. Without a published payroll month, credits and contract-Month guarantees are still shown, but not which payroll month pays them.';
        $items = array_map(fn (array $period): array => $this->item('period-'.$period['label'], 'Payroll month '.$period['label'], $period['starts_on'].' to '.$period['ends_on'].($period['coverage'] === 'partial' ? ' · partly selected' : '')), $periods);

        if ($periods === []) {
            return $this->task('payroll_month', 'Payroll month', PayAuditTaskStatus::Unsupported, 'No published payroll month covers these dates.', $why);
        }

        $partial = collect($periods)->firstWhere('coverage', 'partial');

        if ($selection->mode === PayAuditSelectionMode::ExactDates && $partial !== null) {
            return $this->task('payroll_month', 'Payroll month', PayAuditTaskStatus::NeedsReview, 'These dates cover only part of payroll month '.$partial['label'].', so this is a partial view.', $why, $items,
                ['label' => 'Use payroll month '.$partial['label'], 'href' => route('audits.pay', ['mode' => PayAuditSelectionMode::PayrollMonth->value, 'month' => $partial['label'], 'cutoff' => $selection->cutoff->toDateString()])]);
        }

        return $this->task('payroll_month', 'Payroll month', PayAuditTaskStatus::Complete, 'A published payroll month covers these dates.', $why, $items);
    }

    /**
     * Payroll dates and contract Months differ; guarantees use whole contract Months.
     *
     * @param  Report  $report
     */
    private function periodNote(array $report): string
    {
        $months = implode(', ', array_map(fn (array $month): string => $month['label'].' ('.$month['starts_on'].' to '.$month['ends_on'].')', $report['bid_months']));

        return 'Payroll months are the dates payroll publishes. A contract Month is the Bid Period (§2 "Month", §17.B): '.$months.'. Credits are attributed to payroll months; guarantees are compared over each whole contract Month, even where it runs past these dates.';
    }

    /**
     * @param  Report  $report
     */
    private function prospectiveNote(array $report): ?string
    {
        $later = count(array_filter($report['scheduled'], fn (array $leg): bool => ! $leg['completed']))
            + count(array_filter($report['activities'], fn (array $activity): bool => $activity['scope'] !== 'context' && ! $activity['completed']));

        return $later === 0 ? null : trans_choice('{1} :count flight is after the actuals cutoff and is not counted as missing.|[2,*] :count flights are after the actuals cutoff and are not counted as missing.', $later, ['count' => $later]);
    }

    /**
     * C. Scheduled flights without a confirmed entry, drafts, flights the audit cannot place,
     * missing actual block, and possible duplicates. Only flights that have ended by the cutoff.
     *
     * @param  Report  $report
     * @param  array<string, string>  $audit
     * @param  list<array{first: LogbookEntry, second: LogbookEntry, comparison: mixed}>  $pairs  Unresolved possible duplicates in the dates.
     * @return list<Task>
     */
    private function actualTasks(User $user, PayAuditSelection $selection, array $report, array $audit, CarbonImmutable $lastActual, array $pairs): array
    {
        $asOf = $selection->cutoff->addDay()->min(CarbonImmutable::now('UTC'));
        $unlogged = $this->needingEntries->for($user, $selection->startsOn, $selection->endsOn, $asOf)->filter(fn (PilotFlightLeg $leg): bool => $leg->logbookEntry === null)->values();
        $drafts = $user->logbookEntries()->with(['leg'])->whereNull('current_revision_id')
            ->whereBetween('flight_date', [$selection->startsOn->toDateString(), $lastActual->toDateString()])
            ->orderBy('flight_date')->orderBy('id')->get();
        $inScope = array_values(array_filter($report['activities'], fn (array $activity): bool => $activity['scope'] !== 'context' && $activity['completed']));
        $unplaced = array_values(array_filter($inScope, fn (array $activity): bool => $activity['inclusion'] === 'needs_review'));
        $noBlock = array_values(array_filter($inScope, fn (array $activity): bool => $activity['inclusion'] === 'included' && $activity['block_state'] === 'needs_evidence'));
        $actualsWhy = 'Actual block comes only from a confirmed logbook entry. Scheduled times are never used in its place.';

        return [
            $unlogged->isEmpty()
                ? $this->task('unlogged', 'Flights without an entry', PayAuditTaskStatus::Complete, 'Every scheduled flight that ended by the cutoff has a logbook entry.', $actualsWhy)
                : $this->task('unlogged', 'Flights without an entry', PayAuditTaskStatus::NeedsInput,
                    trans_choice('{1} :count scheduled flight has ended without a logbook entry.|[2,*] :count scheduled flights have ended without a logbook entry.', $unlogged->count(), ['count' => $unlogged->count()]),
                    $actualsWhy,
                    $this->limited($unlogged->map(fn (PilotFlightLeg $leg): array => $this->item('leg-'.$leg->public_id, $leg->displayDesignator().' '.$leg->routeLabel(), $leg->scheduled_departure_at->utc()->format('Y-m-d H:i').'Z',
                        ['label' => $leg->participation === FlightParticipation::Deadhead ? 'Log positioning' : 'Log flight', 'href' => route('logbook.entries.create', ['leg' => $leg->public_id, 'audit' => $audit])]))->all())),
            $drafts->isEmpty()
                ? $this->task('drafts', 'Draft entries', PayAuditTaskStatus::Complete, 'No draft entries in these dates.', 'A draft is not counted until you confirm it.')
                : $this->task('drafts', 'Draft entries', PayAuditTaskStatus::NeedsInput,
                    trans_choice('{1} :count draft entry is not confirmed.|[2,*] :count draft entries are not confirmed.', $drafts->count(), ['count' => $drafts->count()]),
                    'A draft is not counted until you confirm it.',
                    $this->limited($drafts->map(fn (LogbookEntry $entry): array => $this->item('draft-'.$entry->public_id, $entry->leg?->displayDesignator() ?? $entry->kind->label(), $entry->flight_date->toDateString(),
                        ['label' => 'Continue entry', 'href' => route('logbook.entries.show', ['entry' => $entry->public_id, 'audit' => $audit])]))->all())),
            $unplaced === []
                ? $this->task('unplaced', 'Flights not on your schedule', PayAuditTaskStatus::Complete, 'Every confirmed flight is linked to your schedule or confirmed for the audit.', 'A confirmed flight not linked to your schedule counts only once you confirm it was Kalitta flying.', inline: 'inclusion')
                : $this->task('unplaced', 'Flights not on your schedule', PayAuditTaskStatus::NeedsReview,
                    trans_choice('{1} :count confirmed flight is not linked to your schedule.|[2,*] :count confirmed flights are not linked to your schedule.', count($unplaced), ['count' => count($unplaced)]),
                    'A confirmed flight not linked to your schedule counts only once you confirm it was Kalitta flying.', inline: 'inclusion'),
            $noBlock === []
                ? $this->task('block', 'Actual block evidence', PayAuditTaskStatus::Complete, 'Every included flight has a known actual block.', 'Flight credit is 1 PCH per hour of actual block (§5.E).')
                : $this->task('block', 'Actual block evidence', PayAuditTaskStatus::NeedsInput,
                    trans_choice('{1} :count included flight has no known actual block.|[2,*] :count included flights have no known actual block.', count($noBlock), ['count' => count($noBlock)]),
                    'Flight credit is 1 PCH per hour of actual block (§5.E). Add OUT and IN to the entry, or confirm that its reported total is the actual block.', inline: 'block'),
            $pairs === []
                ? $this->task('duplicates', 'Possible duplicates', PayAuditTaskStatus::Complete, 'No unresolved possible duplicates in these dates.', 'A flight logged twice would be counted twice.')
                : $this->task('duplicates', 'Possible duplicates', PayAuditTaskStatus::NeedsReview,
                    trans_choice('{1} :count pair of entries may be the same flight.|[2,*] :count pairs of entries may be the same flight.', count($pairs), ['count' => count($pairs)]),
                    'A flight logged twice would be counted twice. Nothing is removed until you decide.',
                    $this->limited(array_map(fn (array $pair): array => $this->item('pair-'.$pair['first']->public_id.'-'.$pair['second']->public_id,
                        trim(($pair['first']->currentRevision?->displayDesignator() ?? 'Flight').' '.($pair['first']->currentRevision?->routeLabel() ?? '')).' and '.trim(($pair['second']->currentRevision?->displayDesignator() ?? 'Flight').' '.($pair['second']->currentRevision?->routeLabel() ?? '')),
                        $pair['first']->flight_date->toDateString()), $pairs)),
                    ['label' => 'Review duplicates', 'href' => route('logbook.index').'#possible-duplicates']),
        ];
    }

    /**
     * D. Day statements and deadhead carriers. A date is listed only where saved evidence (credited
     * activity, or reserve or training in the schedule) shows the statement changes a value.
     *
     * @param  Report  $report
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return list<Task>
     */
    private function dayTasks(User $user, PayAuditSelection $selection, array $report, Collection $inputs, CarbonImmutable $lastActual): array
    {
        $first = $selection->startsOn->toDateString();
        $last = $lastActual->toDateString();
        $within = fn (string $date): bool => $date >= $first && $date <= $last;
        $stated = fn (PayAuditInputType $type): array => $inputs->where('type', $type)->map(fn (PayAuditInput $input): string => (string) $input->subject_date?->toDateString())->flip()->all();
        $reserveDates = array_values(array_filter(array_unique(array_merge([], ...array_column($this->schedule->reserveActivities($user, $selection), 'dates'))), $within));
        $trainingDates = array_values(array_filter($this->schedule->activityDates($user, $selection, ScheduleActivityKind::Training), $within));
        $creditDates = collect($report['components'])->filter(fn (array $component): bool => in_array($component['code'], self::DAY_OFF_SENSITIVE, true))->pluck('date')->all();
        $dayOffDates = array_values(array_filter(array_unique([...$creditDates, ...$reserveDates, ...$trainingDates]), $within));
        sort($dayOffDates);
        sort($reserveDates);
        $deadheads = array_values(array_filter($report['components'], fn (array $component): bool => $component['rule_id'] === PayRuleCatalog::AIR_DEADHEAD && $component['leg_public_id'] !== null && $component['state'] !== 'known'));
        $recorded = $inputs->filter(fn (PayAuditInput $input): bool => in_array($input->type, self::IF_APPLICABLE, true))->sortBy(fn (PayAuditInput $input): string => $input->subject_date?->toDateString().$input->type->value)->values();

        return [
            $this->dateTask('day_status', 'Day off or work day', PayAuditInputType::DayStatus, $dayOffDates, $stated(PayAuditInputType::DayStatus),
                'Flying on a Scheduled Duty Free Day Off is paid × 1.5 above Monthly Pay (§5.L.1); reserve, deadhead and training on one are paid under §5.L.2. Until you state it, those credits assume a work day.',
                'No flying, reserve or training on these dates up to the cutoff.', 'Day with credited activity'),
            $this->dateTask('reserve_status', 'Reserve performed', PayAuditInputType::ReserveStatus, $reserveDates, $stated(PayAuditInputType::ReserveStatus),
                'Planned reserve is not evidence you performed it. R-1 to R-3 earn at least 4 PCH for the Day (§5.G); R-4 earns none (§25.D.6).',
                'No reserve in your saved schedule up to the cutoff.', 'Reserve in your schedule'),
            $this->dateTask('training_status', 'Training attended', PayAuditInputType::TrainingStatus, $trainingDates, $stated(PayAuditInputType::TrainingStatus),
                'A scheduled training day is not evidence you attended. Training is 4 PCH toward Monthly Pay when fewer than 16 Days are scheduled in the contract Month (§5.N.2).',
                'No training in your saved schedule up to the cutoff.', 'Training in your schedule'),
            $deadheads === []
                ? $this->task('deadhead_carrier', 'Deadhead carrier', $this->hasDeadheads($report) ? PayAuditTaskStatus::Complete : PayAuditTaskStatus::NotApplicable,
                    $this->hasDeadheads($report) ? 'Every air deadhead has its carrier category and the timing it needs.' : 'No air deadheads in these dates.',
                    '§5.H.1 credits 50% of scheduled block on a passenger carrier and 50% of actual block on a non-passenger carrier. The carrier code alone does not show which.', inline: 'deadhead')
                : $this->task('deadhead_carrier', 'Deadhead carrier', PayAuditTaskStatus::NeedsInput,
                    trans_choice('{1} :count air deadhead needs its carrier category or timing.|[2,*] :count air deadheads need their carrier category or timing.', count($deadheads), ['count' => count($deadheads)]),
                    '§5.H.1 credits 50% of scheduled block on a passenger carrier and 50% of actual block on a non-passenger carrier. The carrier code alone does not show which.', inline: 'deadhead'),
            $this->task('other_days', 'Other Day statements', $recorded->isEmpty() ? PayAuditTaskStatus::IfApplicable : PayAuditTaskStatus::Complete,
                $recorded->isEmpty() ? 'Nothing recorded. Record one only if it happened.' : trans_choice('{1} :count statement recorded.|[2,*] :count statements recorded.', $recorded->count(), ['count' => $recorded->count()]),
                'Your schedule cannot show vacation or Personal Days, sick leave, CBT completions, company-assigned one-in-sevens or Duty on a day off. Nothing is assumed when they are not recorded.',
                inline: 'days'),
        ];
    }

    /**
     * A statement needed on each listed date, each with its own action.
     *
     * @param  list<string>  $dates
     * @param  array<string, int>  $stated
     * @return Task
     */
    private function dateTask(string $key, string $title, PayAuditInputType $type, array $dates, array $stated, string $why, string $none, string $detail): array
    {
        if ($dates === []) {
            return $this->task($key, $title, PayAuditTaskStatus::NotApplicable, $none, $why);
        }

        $missing = array_values(array_filter($dates, fn (string $date): bool => ! isset($stated[$date])));

        if ($missing === []) {
            return $this->task($key, $title, PayAuditTaskStatus::Complete, trans_choice('{1} Stated for the :count day that needs it.|[2,*] Stated for all :count days that need it.', count($dates), ['count' => count($dates)]), $why);
        }

        return $this->task($key, $title, PayAuditTaskStatus::NeedsInput,
            trans_choice('{1} :count day needs your statement.|[2,*] :count days need your statement.', count($missing), ['count' => count($missing)]),
            $why,
            $this->limited(array_map(fn (string $date): array => $this->item($key.'-'.$date, $date, $detail, ['label' => 'Record', 'day' => ['type' => $type->value, 'date' => $date]]), $missing)));
    }

    /**
     * @param  Report  $report
     */
    private function hasDeadheads(array $report): bool
    {
        return collect($report['components'])->contains(fn (array $component): bool => $component['rule_id'] === PayRuleCatalog::AIR_DEADHEAD);
    }

    /**
     * E. What the results can show: calculated, conditional, waiting on inputs, and not
     * calculated by this version. Codes refer to the daily table's columns.
     *
     * @param  Report  $report
     * @return Results
     */
    private function results(array $report): array
    {
        $table = $report['table'];
        $results = ['calculated' => [], 'zero' => [], 'conditional' => [], 'waiting' => [], 'unsupported' => [], 'guarantees' => [], 'notCalculated' => []];

        foreach ($table['totals'] as $code => $total) {
            $conditionalDates = collect($table['days'])->filter(fn (array $day): bool => ($day['cells'][$code]['state'] ?? null) === 'known' && ($day['cells'][$code]['condition'] ?? null) !== null)->pluck('date')->all();

            match (true) {
                $total['state'] === 'unsupported' => $results['unsupported'][] = $code,
                $total['state'] !== 'known' => $results['waiting'][] = $code,
                $conditionalDates !== [] => $results['conditional'][$code] = $conditionalDates,
                ExactSeconds::isPositive($total['value'] ?? 0) => $results['calculated'][] = $code,
                default => $results['zero'][] = $code,
            };
        }

        foreach (array_keys($table['header']) as $key) {
            if (str_starts_with($key, 'line_guarantee:')) {
                $results['guarantees'][] = $key;
            }
        }

        $results['notCalculated'] = array_column(array_filter($report['coverage'], fn (array $item): bool => $item['state'] === 'unsupported'), 'label');

        return $results;
    }

    /**
     * Inclusive runs of consecutive dates that satisfy a test.
     *
     * @param  callable(string): bool  $test
     * @return list<array{0: string, 1: string}>
     */
    private function runs(CarbonImmutable $from, CarbonImmutable $to, callable $test): array
    {
        $runs = [];
        $start = null;
        $previous = null;

        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            $day = $date->toDateString();

            if ($test($day)) {
                $start ??= $day;
            } elseif ($start !== null) {
                $runs[] = [$start, (string) $previous];
                $start = null;
            }

            $previous = $day;
        }

        if ($start !== null) {
            $runs[] = [$start, (string) $previous];
        }

        return $runs;
    }

    /**
     * The first items of a list, with one more naming how many are not shown.
     *
     * @param  list<Item>  $items
     * @return list<Item>
     */
    private function limited(array $items): array
    {
        if (count($items) <= self::ITEM_LIMIT) {
            return $items;
        }

        $more = count($items) - self::ITEM_LIMIT;

        return [...array_slice($items, 0, self::ITEM_LIMIT), $this->item('more', trans_choice('{1} and :count more|[2,*] and :count more', $more, ['count' => $more]))];
    }
}
