<?php

namespace App\Services\FlightPlan;

use Carbon\CarbonImmutable;

/**
 * Matches raw TAF text to a scheduled UTC time without decoding the weather it describes.
 *
 * Each TAF is split into its opening block and change groups (FM, BECMG, TEMPO, PROB30/40).
 * Only the most recently issued TAF whose validity covers the time is marked. Text that cannot
 * be read completely is returned unmarked, so nothing is highlighted on a guess.
 */
class TafTimeMatcher
{
    /** The FM group in effect, or the opening block before any FM group starts. */
    public const string PRIMARY = 'primary';

    /** The opening block once a later FM group has replaced its initial conditions. */
    public const string SUPERSEDED_OPENING = 'superseded_opening';

    /** A TEMPO, PROB or BECMG group that also applies at the time. */
    public const string ALSO_APPLIES = 'also_applies';

    private const string HEADER_PATTERN = '/^TAF(?:\s+(?:AMD|COR))*\s+[A-Z]{4}\s+(?<issued>\d{6})Z\s+(?<from>\d{4})\/(?<to>\d{4})(?=\s|$)/';

    private const string GROUP_PATTERN = '/(?<=\s)(?:FM(?<fm>\d{6})|BECMG\s+(?<becmgFrom>\d{4})\/(?<becmgTo>\d{4})|PROB(?:30|40)(?:\s+TEMPO)?\s+(?<probFrom>\d{4})\/(?<probTo>\d{4})|TEMPO\s+(?<tempoFrom>\d{4})\/(?<tempoTo>\d{4}))(?=\s|$)/';

    /**
     * @param  list<string>  $tafs
     * @return array{matchedIndex: ?int, hasUnreadable: bool, segments: list<list<array{text: string, emphasis: ?string}>>}
     */
    public function match(array $tafs, ?CarbonImmutable $time, ?CarbonImmutable $releaseDate): array
    {
        $anchor = ($releaseDate ?? $time)?->utc()->startOfDay();
        $parsed = array_map(
            fn (string $taf): ?array => $anchor === null ? null : $this->parse($taf, $anchor),
            $tafs,
        );
        $matchedIndex = $time === null ? null : $this->coveringIndex($parsed, $time->utc());

        return [
            'matchedIndex' => $matchedIndex,
            'hasUnreadable' => in_array(null, $parsed, true),
            'segments' => array_map(
                fn (string $taf, ?array $parsedTaf, int $index): array => $index === $matchedIndex && $parsedTaf !== null && $time !== null
                    ? $this->markedSegments($taf, $parsedTaf, $time->utc())
                    : [['text' => $taf, 'emphasis' => null]],
                $tafs,
                $parsed,
                array_keys($tafs),
            ),
        ];
    }

    /**
     * @param  list<array{issued: CarbonImmutable, validFrom: CarbonImmutable, validTo: CarbonImmutable, blocks: list<array{start: int, end: int, kind: string, from: ?CarbonImmutable, to: ?CarbonImmutable}>}|null>  $parsed
     */
    private function coveringIndex(array $parsed, CarbonImmutable $time): ?int
    {
        $matchedIndex = null;

        foreach ($parsed as $index => $taf) {
            if ($taf === null || $time->lt($taf['validFrom']) || $time->gte($taf['validTo'])) {
                continue;
            }

            if ($matchedIndex === null || $taf['issued']->gt($parsed[$matchedIndex]['issued'] ?? $taf['issued'])) {
                $matchedIndex = $index;
            }
        }

        return $matchedIndex;
    }

    /**
     * @return array{issued: CarbonImmutable, validFrom: CarbonImmutable, validTo: CarbonImmutable, blocks: list<array{start: int, end: int, kind: string, from: ?CarbonImmutable, to: ?CarbonImmutable}>}|null
     */
    private function parse(string $taf, CarbonImmutable $anchor): ?array
    {
        $header = [];

        if (preg_match(self::HEADER_PATTERN, $taf, $header) !== 1) {
            return null;
        }

        $issued = $this->resolve($header['issued'], $anchor);
        $validFrom = $this->resolve($header['from'], $anchor);
        $validTo = $this->resolve($header['to'], $anchor);

        if ($issued === null || $validFrom === null || $validTo === null || $validTo->lte($validFrom)) {
            return null;
        }

        $groups = [];
        preg_match_all(self::GROUP_PATTERN, $taf, $groups, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        $blocks = [];
        $openingEnd = $groups[0][0][1] ?? strlen($taf);
        $blocks[] = ['start' => 0, 'end' => $openingEnd, 'kind' => 'opening', 'from' => null, 'to' => null];

        foreach ($groups as $index => $group) {
            $block = $this->groupBlock($group, $anchor);

            if ($block === null) {
                return null;
            }

            $blocks[] = [
                'start' => $group[0][1],
                'end' => $groups[$index + 1][0][1] ?? strlen($taf),
                ...$block,
            ];
        }

        return ['issued' => $issued, 'validFrom' => $validFrom, 'validTo' => $validTo, 'blocks' => $blocks];
    }

    /**
     * @param  array<int|string, array{0: ?string, 1: int}>  $group
     * @return array{kind: string, from: CarbonImmutable, to: ?CarbonImmutable}|null
     */
    private function groupBlock(array $group, CarbonImmutable $anchor): ?array
    {
        foreach (['fm' => null, 'becmg' => 'becmgTo', 'prob' => 'probTo', 'tempo' => 'tempoTo'] as $kind => $toKey) {
            $fromValue = $group[$kind === 'fm' ? 'fm' : $kind.'From'][0] ?? null;

            if ($fromValue === null) {
                continue;
            }

            $from = $this->resolve($fromValue, $anchor);
            $to = $toKey === null ? null : $this->resolve((string) $group[$toKey][0], $anchor);

            if ($from === null || ($toKey !== null && ($to === null || $to->lte($from)))) {
                return null;
            }

            return ['kind' => $kind, 'from' => $from, 'to' => $to];
        }

        return null;
    }

    /**
     * @param  array{issued: CarbonImmutable, validFrom: CarbonImmutable, validTo: CarbonImmutable, blocks: list<array{start: int, end: int, kind: string, from: ?CarbonImmutable, to: ?CarbonImmutable}>}  $taf
     * @return list<array{text: string, emphasis: ?string}>
     */
    private function markedSegments(string $text, array $taf, CarbonImmutable $time): array
    {
        $fmStarts = array_values(array_filter(array_map(
            static fn (array $block): ?CarbonImmutable => $block['kind'] === 'fm' ? $block['from'] : null,
            $taf['blocks'],
        )));
        $startedFm = array_values(array_filter($fmStarts, static fn (CarbonImmutable $start): bool => $start->lte($time)));
        $activeFmStart = $startedFm === [] ? null : max($startedFm);
        $segments = [];

        foreach ($taf['blocks'] as $block) {
            $blockText = substr($text, $block['start'], $block['end'] - $block['start']);
            $trimmed = rtrim($blockText);
            $emphasis = $this->emphasis($block, $time, $activeFmStart, $fmStarts);

            $segments[] = ['text' => $trimmed, 'emphasis' => $emphasis];

            if ($trimmed !== $blockText) {
                $segments[] = ['text' => substr($blockText, strlen($trimmed)), 'emphasis' => null];
            }
        }

        return $segments;
    }

    /**
     * @param  array{start: int, end: int, kind: string, from: ?CarbonImmutable, to: ?CarbonImmutable}  $block
     * @param  list<CarbonImmutable>  $fmStarts
     */
    private function emphasis(array $block, CarbonImmutable $time, ?CarbonImmutable $activeFmStart, array $fmStarts): ?string
    {
        return match ($block['kind']) {
            'opening' => $activeFmStart === null ? self::PRIMARY : self::SUPERSEDED_OPENING,
            'fm' => $activeFmStart !== null && $block['from']?->eq($activeFmStart) ? self::PRIMARY : null,
            'tempo', 'prob' => $block['from']?->lte($time) && $block['to']?->gt($time) ? self::ALSO_APPLIES : null,
            'becmg' => $block['from']?->lte($time) && ! $this->replacedByLaterFm($block['from'], $time, $fmStarts) ? self::ALSO_APPLIES : null,
            default => null,
        };
    }

    /** @param  list<CarbonImmutable>  $fmStarts */
    private function replacedByLaterFm(CarbonImmutable $becmgStart, CarbonImmutable $time, array $fmStarts): bool
    {
        foreach ($fmStarts as $fmStart) {
            if ($fmStart->gt($becmgStart) && $fmStart->lte($time)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolves a DDHH or DDHHMM TAF time to the UTC date nearest the release date, so a day
     * number past the month end rolls into the neighbouring month or year. Hour 24 is 00Z the next day.
     */
    private function resolve(string $value, CarbonImmutable $anchor): ?CarbonImmutable
    {
        $day = (int) substr($value, 0, 2);
        $hour = (int) substr($value, 2, 2);
        $minute = strlen($value) === 6 ? (int) substr($value, 4, 2) : 0;

        if ($day < 1 || $hour > 24 || $minute > 59 || ($hour === 24 && $minute !== 0)) {
            return null;
        }

        $nearest = null;

        foreach ([-1, 0, 1] as $monthOffset) {
            $month = $anchor->startOfMonth()->addMonthsNoOverflow($monthOffset);

            if ($day > $month->daysInMonth) {
                continue;
            }

            $candidate = $month->setDay($day);

            if ($nearest === null || abs($candidate->diffInDays($anchor)) < abs($nearest->diffInDays($anchor))) {
                $nearest = $candidate;
            }
        }

        return $nearest?->setTime($hour === 24 ? 0 : $hour, $minute)->addDays($hour === 24 ? 1 : 0);
    }
}
