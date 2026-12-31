<?php

namespace App\DTOs;

use App\Enums\RosterPeriodStatus;
use Carbon\CarbonImmutable;

/**
 * The period a roster document prints for itself, which is separate from the dates of the
 * assignments found in it. Only a stated period has dates.
 */
final readonly class RosterPeriod
{
    private function __construct(
        public RosterPeriodStatus $status,
        public string $label,
        public ?CarbonImmutable $startsOn = null,
        public ?CarbonImmutable $endsOn = null,
    ) {}

    /**
     * @param  array{ranges?: list<string>, planning_months?: list<string>}  $document  Printed ranges such as `01Dec-31Dec2026` and planning months such as `2026-12`.
     */
    public static function fromDocument(array $document): self
    {
        $printed = array_values(array_unique($document['ranges'] ?? []));
        $months = array_values(array_unique($document['planning_months'] ?? []));
        $monthNames = implode(' and ', array_map(static fn (string $month): string => CarbonImmutable::parse($month.'-01', 'UTC')->format('F Y'), $months));
        $ranges = array_values(array_filter(array_map(self::range(...), $printed)));

        if (count($printed) > 1 || count($months) > 1) {
            return new self(RosterPeriodStatus::Conflicting, 'This file prints more than one period: '.implode(', ', array_filter([...$printed, $monthNames])).'.');
        }

        if ($ranges === []) {
            return match (true) {
                $printed !== [] => new self(RosterPeriodStatus::Unclear, 'The printed period "'.$printed[0].'" could not be read.'),
                $months !== [] => new self(RosterPeriodStatus::Unclear, 'The file names '.$monthNames.' as its planning period but prints no dates.'),
                default => new self(RosterPeriodStatus::Missing, 'Not shown in this file.'),
            };
        }

        [$startsOn, $endsOn] = $ranges[0];
        $dates = $startsOn->format('M j, Y').' – '.$endsOn->format('M j, Y');

        if ($months !== [] && ($months[0] < $startsOn->format('Y-m') || $months[0] > $endsOn->format('Y-m'))) {
            return new self(RosterPeriodStatus::Conflicting, 'The printed dates '.$dates.' do not include the planning period '.$monthNames.'.');
        }

        return new self(RosterPeriodStatus::Stated, $dates, $startsOn, $endsOn);
    }

    public function isStated(): bool
    {
        return $this->status === RosterPeriodStatus::Stated;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private static function range(string $printed): ?array
    {
        if (preg_match('/\A(\d{2}[A-Za-z]{3})-(\d{2}[A-Za-z]{3})(\d{4})\z/', $printed, $matches) !== 1) {
            return null;
        }

        $startsOn = self::date($matches[1], (int) $matches[3]);
        $endsOn = self::date($matches[2], (int) $matches[3]);

        if ($startsOn === null || $endsOn === null) {
            return null;
        }

        // Only the end prints a year, so a period that runs into January starts the year before.
        return [$startsOn > $endsOn ? $startsOn->subYear() : $startsOn, $endsOn];
    }

    private static function date(string $dayAndMonth, int $year): ?CarbonImmutable
    {
        $value = ucfirst(strtolower(substr($dayAndMonth, 2)));
        $day = substr($dayAndMonth, 0, 2);

        if (! CarbonImmutable::hasFormat($day.$value.$year, 'dMY')) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!dMY', $day.$value.$year, 'UTC');

        return $date?->format('d') === $day ? $date : null;
    }
}
