<?php

namespace App\View\Models\Extract;

use App\DTOs\ScheduleValidity\ScheduleValidityData;
use App\Enums\ScheduleFindingSeverity;
use Illuminate\Support\Str;

/** @phpstan-type EventFinding array{id: string, isWarning: bool, icon: string, title: string, summary: string} */
final readonly class ScheduleValidityViewModel
{
    /**
     * @param  list<ScheduleFindingViewModel>  $findings
     * @param  list<string>  $gaps
     * @param  array<string, list<EventFinding>>  $eventFindings
     */
    private function __construct(
        public bool $isEvaluated,
        public string $summary,
        public array $findings = [],
        public array $gaps = [],
        public ?string $hiddenEventsLabel = null,
        private array $eventFindings = [],
    ) {}

    public static function unevaluated(): self
    {
        return new self(false, 'Duty and rest were not checked for this result. Extract the schedule again to check it.');
    }

    /** @param list<string> $visibleEventKeys */
    public static function fromData(ScheduleValidityData $validity, array $visibleEventKeys): self
    {
        $groups = [];

        foreach ($validity->findings as $index => $finding) {
            $groups[$finding->group === null ? "finding-{$index}" : "group-{$finding->group}"][] = $finding;
        }

        $findings = [];
        $eventFindings = [];

        foreach (array_values($groups) as $index => $group) {
            $model = ScheduleFindingViewModel::fromFindings($group, $index + 1, $visibleEventKeys);
            $findings[] = $model;

            foreach ($group as $finding) {
                foreach (array_unique(array_column($finding->events, 'key')) as $key) {
                    $eventFindings[$key][] = [
                        'id' => $model->id,
                        'isWarning' => $model->isWarning,
                        'icon' => $model->icon,
                        'title' => $model->title,
                        'summary' => implode(', ', array_filter([ScheduleFindingViewModel::measureFor($finding), ScheduleFindingViewModel::differenceFor($finding)])),
                    ];
                }
            }
        }

        $hiddenEventCount = count(array_diff(array_keys($eventFindings), $visibleEventKeys));

        return new self(
            isEvaluated: true,
            summary: self::summary($validity, $findings),
            findings: $findings,
            gaps: $validity->gaps,
            hiddenEventsLabel: $hiddenEventCount === 0
                ? null
                : "{$hiddenEventCount} ".Str::plural('event', $hiddenEventCount).' behind these findings '.($hiddenEventCount === 1 ? 'is' : 'are').' hidden by your event filter.',
            eventFindings: $eventFindings,
        );
    }

    /** @return list<EventFinding> */
    public function findingsFor(?string $eventKey): array
    {
        return $this->eventFindings[$eventKey] ?? [];
    }

    /** @param list<ScheduleFindingViewModel> $findings */
    private static function summary(ScheduleValidityData $validity, array $findings): string
    {
        if ($validity->dutyPeriodCount === 0) {
            return $findings === []
                ? 'No dated duties were found, so duty and rest could not be checked.'
                : self::counts($findings).'. No dated duties were found to check further.';
        }

        $duties = $validity->dutyPeriodCount.' '.Str::plural('duty period', $validity->dutyPeriodCount);
        $coverage = $validity->coverageStart === null || $validity->coverageEnd === null
            ? ''
            : ', '.ScheduleFindingViewModel::time($validity->coverageStart).' to '.ScheduleFindingViewModel::time($validity->coverageEnd);

        return ($findings === [] ? 'No conflicts found' : self::counts($findings))." in {$duties}{$coverage}.";
    }

    /** @param list<ScheduleFindingViewModel> $findings */
    private static function counts(array $findings): string
    {
        $warnings = count(array_filter($findings, static fn (ScheduleFindingViewModel $finding): bool => $finding->isWarning));
        $cautions = count($findings) - $warnings;

        return implode(' and ', array_filter([
            $warnings === 0 ? null : $warnings.' '.Str::plural(mb_strtolower(ScheduleFindingSeverity::Warning->label()), $warnings),
            $cautions === 0 ? null : $cautions.' '.Str::plural(mb_strtolower(ScheduleFindingSeverity::Caution->label()), $cautions),
        ]));
    }
}
