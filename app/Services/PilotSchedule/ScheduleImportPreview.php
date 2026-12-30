<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleImportSource;
use App\DTOs\ScheduleObservationData;
use App\DTOs\ScheduleTimeChange;
use App\Enums\ReconciliationAction;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use Carbon\CarbonImmutable;

/**
 * Arranges a reconciliation plan in the order a pilot checks it: moved report times, proposed
 * cancellations, and undecided matches before the remaining changes and new assignments.
 * Every time is UTC and carries its date.
 *
 * @phpstan-type TimeRow array{label: string, before: string, after: string, shift: ?string}
 * @phpstan-type ChangeRow array{key: string, label: string, files: list<string>, times: list<TimeRow>, changes: list<string>}
 * @phpstan-type Record array{source: string, title: string, code: ?string, times: string, overnight: ?string}
 * @phpstan-type ReviewRow array{key: string, label: string, reason: ?string, observed: Record, options: list<array{decision: string, status: string, record: Record}>}
 */
final readonly class ScheduleImportPreview
{
    /**
     * @param  list<ChangeRow>  $reportChanges
     * @param  list<array{decision: string, status: string, record: Record}>  $cancellations
     * @param  list<ReviewRow>  $undecided
     * @param  list<ChangeRow>  $otherChanges
     * @param  list<Record>  $additions
     */
    private function __construct(
        public array $reportChanges,
        public array $cancellations,
        public array $undecided,
        public array $otherChanges,
        public array $additions,
    ) {}

    public static function build(ReconciliationPlan $plan, ScheduleImportSource $source, ScheduleWriter $writer): self
    {
        $reportChanges = [];
        $undecided = [];
        $otherChanges = [];
        $additions = [];

        foreach ($plan->items as $item) {
            $files = $source->sourceFiles[$item->observation->occurrenceKey] ?? [];

            if ($item->action === ReconciliationAction::Review) {
                $undecided[] = [
                    'key' => $item->observation->occurrenceKey,
                    'label' => $item->observation->labelWithTime(),
                    'reason' => $item->reason,
                    'observed' => self::observed($item->observation, $files),
                    'options' => array_map(static fn (PilotFlightLeg|ScheduleActivity $record): array => self::option($record, $writer), $item->candidates),
                ];
            } elseif ($item->action === ReconciliationAction::Create) {
                $additions[] = self::observed($item->observation, $files);
            } elseif ($item->action === ReconciliationAction::Update) {
                $row = [
                    'key' => $item->observation->occurrenceKey,
                    'label' => $item->observation->label(),
                    'files' => $files,
                    'times' => array_map(self::timeRow(...), $item->timeChanges),
                    'changes' => array_values(array_diff($item->changes, array_map(static fn (ScheduleTimeChange $change): string => $change->summary(), $item->timeChanges))),
                ];

                if (array_filter($item->timeChanges, static fn (ScheduleTimeChange $change): bool => $change->isReport) !== []) {
                    $reportChanges[] = $row;
                } else {
                    $otherChanges[] = $row;
                }
            }
        }

        return new self(
            $reportChanges,
            array_map(static fn (PilotFlightLeg|ScheduleActivity $record): array => self::option($record, $writer), $plan->removals),
            $undecided,
            $otherChanges,
            $additions,
        );
    }

    /**
     * @return TimeRow
     */
    private static function timeRow(ScheduleTimeChange $change): array
    {
        return [
            'label' => $change->label,
            'before' => self::instant($change->before) ?? ucfirst($change->missing),
            'after' => self::instant($change->after) ?? ucfirst($change->missing),
            'shift' => $change->dateShift(),
        ];
    }

    /**
     * @param  list<string>  $files
     * @return Record
     */
    private static function observed(ScheduleObservationData $observation, array $files): array
    {
        return [
            'source' => $files === [] ? 'This import' : implode(', ', $files),
            'title' => $observation->label(),
            'code' => $observation->details['activity_code'] ?? null,
            ...self::period($observation->allDay ? null : $observation->startsAt, $observation->endsAt, CarbonImmutable::parse($observation->serviceDate, 'UTC')),
        ];
    }

    /**
     * @return array{decision: string, status: string, record: Record}
     */
    private static function option(PilotFlightLeg|ScheduleActivity $record, ScheduleWriter $writer): array
    {
        $isLeg = $record instanceof PilotFlightLeg;
        $record->loadMissing('currentObservation.import');

        return [
            'decision' => $writer->decisionReference($record),
            'status' => $record->disposition->label().(($record->corrected_fields ?? []) === [] ? '' : ' · corrected by you'),
            'record' => [
                'source' => $record->currentObservation->import->label ?? $record->authority->label(),
                'title' => $isLeg ? $record->displayDesignator().' '.$record->routeLabel() : (string) ($record->details['title'] ?? $record->kind->label()),
                'code' => $isLeg ? null : ($record->details['activity_code'] ?? null),
                ...($isLeg
                    ? self::period($record->scheduled_departure_at, $record->scheduled_arrival_at, $record->service_date)
                    : self::period($record->all_day ? null : $record->starts_at, $record->ends_at, $record->service_date)),
            ],
        ];
    }

    /**
     * @return array{times: string, overnight: ?string}
     */
    private static function period(?CarbonImmutable $start, ?CarbonImmutable $end, CarbonImmutable $day): array
    {
        if ($start === null) {
            return ['times' => $day->format('D M j, Y').' · all day', 'overnight' => null];
        }

        $sameDay = $end !== null && $end->utc()->isSameDay($start->utc());

        return [
            'times' => $sameDay
                ? $start->utc()->format('D M j, Y H:i').' – '.$end->utc()->format('H:i').' UTC'
                : self::instant($start).($end === null ? '' : ' – '.self::instant($end)),
            'overnight' => $end === null || $sameDay ? null : 'Ends '.$end->utc()->format('D M j'),
        ];
    }

    private static function instant(?CarbonImmutable $value): ?string
    {
        return $value === null ? null : $value->utc()->format('D M j, Y H:i').' UTC';
    }
}
