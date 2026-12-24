<?php

namespace App\Services\FlightPlan;

use Carbon\CarbonImmutable;

/**
 * Matches raw TAF text to a scheduled UTC time without decoding the weather it describes.
 *
 * Each TAF is split into its opening block and change groups (FM, BECMG, TEMPO, PROB30/40).
 * Only the most recently issued TAF whose validity covers the time is marked. Text that cannot
 * be read completely is returned unmarked, so nothing is highlighted on a guess.
 *
 * @phpstan-type TafBlock array{start: int, end: int, kind: string, from: ?CarbonImmutable, to: ?CarbonImmutable, restatesAll: bool}
 * @phpstan-type ParsedTaf array{issued: CarbonImmutable, validFrom: CarbonImmutable, validTo: CarbonImmutable, blocks: list<TafBlock>}
 * @phpstan-type TafSegment array{text: string, emphasis: ?string, kind: ?string}
 */
class TafTimeMatcher
{
    /**
     * Conditions in effect: the opening block or FM group in use, and any BECMG group that has
     * started since, unless a later finished BECMG group has restated them.
     */
    public const string PRIMARY = 'primary';

    /** Conditions of the TAF in use that a later FM or finished BECMG group has replaced. */
    public const string SUPERSEDED = 'superseded';

    /** A TEMPO or PROB group whose period includes the time. */
    public const string ALSO_APPLIES = 'also_applies';

    /** How far ahead, in minutes, the next change group is reported. */
    public const int NEXT_CHANGE_WINDOW_MINUTES = 120;

    private const string HEADER_PATTERN = '/^TAF(?:\s+(?:AMD|COR))*\s+[A-Z]{4}\s+(?<issued>\d{6})Z\s+(?<from>\d{4})\/(?<to>\d{4})(?=\s|$)/';

    private const string GROUP_PATTERN = '/(?<=\s)(?:FM(?<fm>\d{6})|BECMG\s+(?<becmgFrom>\d{4})\/(?<becmgTo>\d{4})|PROB(?:30|40)(?:\s+TEMPO)?\s+(?<probFrom>\d{4})\/(?<probTo>\d{4})|TEMPO\s+(?<tempoFrom>\d{4})\/(?<tempoTo>\d{4}))(?=\s|$)/';

    /** Any token that starts a change group, read or not, so a malformed heading is never skipped. */
    private const string HEADING_PATTERN = '/(?<=\s)(?:FM|BECMG|TEMPO|PROB)\S*/';

    /**
     * @param  list<string>  $tafs
     * @return array{matchedIndex: ?int, hasUnreadable: bool, nextChangeAt: ?CarbonImmutable, segments: list<list<TafSegment>>}
     */
    public function match(array $tafs, ?CarbonImmutable $time, ?CarbonImmutable $releaseDate): array
    {
        $anchor = ($releaseDate ?? $time)?->utc()->startOfDay();
        $parsed = array_map(
            fn (string $taf): ?array => $anchor === null ? null : $this->parse($taf, $anchor),
            $tafs,
        );
        $matched = $time === null ? null : $this->matchedTaf($parsed, $time->utc());

        return [
            'matchedIndex' => $matched['index'] ?? null,
            'hasUnreadable' => in_array(null, $parsed, true),
            'nextChangeAt' => $matched === null ? null : $this->nextChangeAt($matched['taf'], $matched['time']),
            'segments' => array_map(
                fn (string $taf, int $index): array => $matched !== null && $index === $matched['index']
                    ? $this->markedSegments($taf, $matched['taf'], $matched['time'])
                    : [['text' => $taf, 'emphasis' => null, 'kind' => null]],
                $tafs,
                array_keys($tafs),
            ),
        ];
    }

    /**
     * @param  list<ParsedTaf|null>  $parsed
     * @return array{index: int, taf: ParsedTaf, time: CarbonImmutable}|null
     */
    private function matchedTaf(array $parsed, CarbonImmutable $time): ?array
    {
        $index = $this->coveringIndex($parsed, $time);
        $taf = $index === null ? null : $parsed[$index];

        return $index === null || $taf === null ? null : ['index' => $index, 'taf' => $taf, 'time' => $time];
    }

    /** @param  list<ParsedTaf|null>  $parsed */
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

    /** @return ParsedTaf|null */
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

        if (! $this->readsEveryChangeGroup($taf, strlen($header[0]), $groups)) {
            return null;
        }

        $blocks = [];
        $openingEnd = $groups[0][0][1] ?? strlen($taf);
        $blocks[] = ['start' => 0, 'end' => $openingEnd, 'kind' => 'opening', 'from' => null, 'to' => null, 'restatesAll' => true];

        foreach ($groups as $index => $group) {
            $block = $this->groupBlock($group, $anchor);

            if ($block === null) {
                return null;
            }

            $start = $group[0][1];
            $end = $groups[$index + 1][0][1] ?? strlen($taf);
            $headingLength = strlen((string) $group[0][0]);

            $blocks[] = [
                'start' => $start,
                'end' => $end,
                ...$block,
                'restatesAll' => $block['kind'] === 'fm' || $this->restatesWindVisibilityAndCloud(substr($taf, $start + $headingLength, $end - $start - $headingLength)),
            ];
        }

        return ['issued' => $issued, 'validFrom' => $validFrom, 'validTo' => $validTo, 'blocks' => $blocks];
    }

    /**
     * Whether every change-group heading after the header was read as a group. A heading with a
     * truncated or malformed time, such as FM1208, would otherwise be absorbed into the block
     * before it and its conditions shown as in effect for that block's whole period.
     *
     * @param  list<array<int|string, array{0: ?string, 1: int}>>  $groups
     */
    private function readsEveryChangeGroup(string $taf, int $headerLength, array $groups): bool
    {
        $headings = [];
        preg_match_all(self::HEADING_PATTERN, $taf, $headings, PREG_OFFSET_CAPTURE, $headerLength);

        foreach ($headings[0] as [, $offset]) {
            $isRead = array_any(
                $groups,
                static fn (array $group): bool => $offset >= $group[0][1] && $offset < $group[0][1] + strlen((string) $group[0][0]),
            );

            if (! $isRead) {
                return false;
            }
        }

        return true;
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
     * @param  ParsedTaf  $taf
     * @return list<TafSegment>
     */
    private function markedSegments(string $text, array $taf, CarbonImmutable $time): array
    {
        $emphases = $this->emphases($taf['blocks'], $time);
        $segments = [];

        foreach ($taf['blocks'] as $index => $block) {
            $blockText = substr($text, $block['start'], $block['end'] - $block['start']);
            $trimmed = rtrim($blockText);

            $segments[] = ['text' => $trimmed, 'emphasis' => $emphases[$index], 'kind' => $block['kind']];

            if ($trimmed !== $blockText) {
                $segments[] = ['text' => substr($blockText, strlen($trimmed)), 'emphasis' => null, 'kind' => null];
            }
        }

        return $segments;
    }

    /**
     * Marks the conditions in effect at the time. The latest FM group that has started replaces
     * everything before it. A BECMG group is in effect from its start; once it has finished and
     * restates wind, visibility and cloud, it replaces the conditions in effect before it, while
     * one that changes only some of them leaves the earlier block in effect alongside it.
     *
     * @param  list<TafBlock>  $blocks
     * @return list<?string>
     */
    private function emphases(array $blocks, CarbonImmutable $time): array
    {
        $startedFm = array_filter($blocks, static fn (array $block): bool => $block['kind'] === 'fm' && $block['from']?->lte($time) === true);
        $activeFmIndex = $startedFm === [] ? null : array_key_last($startedFm);
        $emphases = [];

        foreach ($blocks as $index => $block) {
            $emphases[] = match ($block['kind']) {
                'opening' => $activeFmIndex === null ? self::PRIMARY : self::SUPERSEDED,
                'fm' => $index === $activeFmIndex ? self::PRIMARY : null,
                'becmg' => $block['from']?->lte($time) === true && ($activeFmIndex === null || $index > $activeFmIndex) ? self::PRIMARY : null,
                'tempo', 'prob' => $block['from']?->lte($time) === true && $block['to']?->gt($time) === true ? self::ALSO_APPLIES : null,
                default => null,
            };
        }

        $replacingIndex = null;

        foreach ($blocks as $index => $block) {
            if ($block['kind'] === 'becmg' && $emphases[$index] === self::PRIMARY && $block['restatesAll'] && $block['to']?->lte($time) === true) {
                $replacingIndex = $index;
            }
        }

        foreach ($emphases as $index => $emphasis) {
            if ($replacingIndex !== null && $index < $replacingIndex && $emphasis === self::PRIMARY) {
                $emphases[$index] = self::SUPERSEDED;
            }
        }

        return $emphases;
    }

    /** @param  ParsedTaf  $taf */
    private function nextChangeAt(array $taf, CarbonImmutable $time): ?CarbonImmutable
    {
        $limit = $time->addMinutes(self::NEXT_CHANGE_WINDOW_MINUTES);
        $next = null;

        foreach ($taf['blocks'] as $block) {
            $from = $block['from'];

            if ($from !== null && $from->gt($time) && $from->lte($limit) && ($next === null || $from->lt($next))) {
                $next = $from;
            }
        }

        return $next;
    }

    /**
     * Whether a change group states wind, visibility and cloud, so it replaces all of them. CAVOK
     * stands for both visibility and cloud.
     */
    private function restatesWindVisibilityAndCloud(string $body): bool
    {
        $tokens = preg_split('/\s+/', trim($body)) ?: [];
        $has = static fn (string $pattern): bool => preg_grep($pattern, $tokens) !== [];
        $cavok = in_array('CAVOK', $tokens, true);

        return $has('/^(?:VRB|\d{3})\d{2,3}(?:G\d{2,3})?(?:KT|MPS|KMH)$/')
            && ($cavok || $has('/^(?:\d{4}(?:NDV)?|[PM]?\d+(?:\/\d+)?SM)$/'))
            && ($cavok || $has('/^(?:(?:FEW|SCT|BKN|OVC)\d{3}(?:CB|TCU)?|VV(?:\d{3}|\/{3})|NSC|SKC|CLR|NCD)$/'));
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
