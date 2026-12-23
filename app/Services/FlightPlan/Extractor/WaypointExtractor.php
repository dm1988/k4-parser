<?php

namespace App\Services\FlightPlan\Extractor;

use App\Enums\WaypointKind;
use App\Services\FlightPlan\FlightPlanTextNormalizer;
use Illuminate\Support\Str;

class WaypointExtractor
{
    private const PRIMARY_HEADER = 'IDENT DIST MC FL WIND CMP TAS/MAC TIME ETA ATA TBO FRMG EFB';

    private const SECONDARY_HEADER = 'FRQ DTGO MH W/S OAT G/S T/TME REV REM ABO AFOB DSTN';

    private const HEADER_PATTERN = '/IDENT\h+DIST\h+MC\h+FL\h+WIND\h+CMP\h+TAS\/MAC\h+TIME\h+ETA\h+ATA\h+TBO\h+FRMG\h+EFB'
        .'\s*FRQ\h+DTGO\h+MH\h+W\/S\h+OAT\h+G\/S\h+T\/TME\h+REV\h+REM\h+ABO\h+AFOB\h+DSTN/i';

    private const COORDINATE_PATTERN = '/(?<latitude>[NS](?:[0-8]\d|90)\h+[0-5]\d(?:\.\d+)?)'
        .'\h*\/?\h*(?<longitude>[EW](?:0\d{2}|1[0-7]\d|180)\h+[0-5]\d(?:\.\d+)?)/i';

    /**
     * @return array{
     *     data: list<array{coordinate: ?string, identifier: string, display_label: string, kind: string, time: ?string, total_time: ?string, remaining_fuel: ?string, tbo: ?string}>,
     *     source_fragments: array<string, string>
     * }
     */
    public function extract(string $text): array
    {
        $text = FlightPlanTextNormalizer::normalize($text);
        $section = $this->computedFlightPlanSection($text);

        if ($section === null) {
            return ['data' => [], 'source_fragments' => []];
        }

        $waypoints = [];
        $sourceLines = [self::PRIMARY_HEADER, self::SECONDARY_HEADER];

        $records = $this->phaseDelimitedRecords($this->coordinateDelimitedRecords($section));

        foreach ($records as $record) {
            $detail = $this->detail($record['content']);

            if ($detail === null) {
                continue;
            }

            $totalTime = $this->totalTime($record['content']);
            $kind = $this->kind($record['content'], $detail['identifier']);

            if ($record['coordinate'] === null && ! in_array($kind, [WaypointKind::Toc, WaypointKind::Tod], true)) {
                continue;
            }

            $waypoints[] = [
                'coordinate' => $record['coordinate'],
                'identifier' => $detail['identifier'],
                'display_label' => $this->displayLabel($record['coordinate'], $detail['identifier'], $kind),
                'kind' => $kind->value,
                'time' => $detail['time'],
                'total_time' => $totalTime,
                'remaining_fuel' => $detail['remaining_fuel'],
                'tbo' => $detail['tbo'],
            ];

            $sourceLines[] = implode(' ', array_filter([
                $record['coordinate'],
                $detail['identifier'],
                $detail['time'],
                $totalTime,
                $detail['remaining_fuel'],
                $detail['tbo'],
                $kind === WaypointKind::Fir ? 'FIR-> '.substr($detail['identifier'], 1).' <-' : null,
            ], static fn (?string $value): bool => $value !== null));
        }

        return [
            'data' => $waypoints,
            'source_fragments' => $waypoints === [] ? [] : [
                'computed_flight_plan_waypoints' => Str::squish(implode("\n", $sourceLines)),
            ],
        ];
    }

    private function computedFlightPlanSection(string $text): ?string
    {
        $matches = [];

        if (preg_match('/-{3,}\h*ALTERNATE\b|\bALTERNATE\h+(?:ROUT(?:E|ING)|WAYPOINT\h+SUMMARY)\b|(?:^|\f)\h*ALTERNATE\h*(?=\f|$)/im', $text, $matches, PREG_OFFSET_CAPTURE) === 1) {
            $text = substr($text, 0, $matches[0][1]);
        }

        if (preg_match(self::HEADER_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $header = $matches[0][0];
        $sectionStart = $matches[0][1] + strlen($header);
        $remainingText = substr($text, $sectionStart);

        return $this->textUntilSectionEnd($remainingText);
    }

    private function textUntilSectionEnd(string $text): string
    {
        $matches = [];

        if (preg_match('/\b(?:ATC|ICAO)\h+FLIGHT\h+PLAN\b|\b(?:FUEL\h+SUMMARY|ETOPS|NOTAMS?|WEATHER|MEL\h*\/\h*CDL|RAIM)\b/i', $text, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            return $text;
        }

        return substr($text, 0, $matches[0][1]);
    }

    /**
     * @return list<array{coordinate: ?string, content: string}>
     */
    private function coordinateDelimitedRecords(string $section): array
    {
        $matches = [];

        if (preg_match_all(self::COORDINATE_PATTERN, $section, $matches, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $coordinates = $matches[0];
        $records = [[
            'coordinate' => null,
            'content' => Str::squish(substr($section, 0, $coordinates[0][1] ?? strlen($section))),
        ]];

        foreach ($coordinates as $index => [$rawCoordinate, $offset]) {
            $contentStart = $offset + strlen($rawCoordinate);
            $contentEnd = $coordinates[$index + 1][1] ?? strlen($section);
            $latitude = $matches['latitude'][$index][0];
            $longitude = $matches['longitude'][$index][0];
            $content = substr($section, $contentStart, $contentEnd - $contentStart);
            [$longitude, $content] = $this->restoreFlattenedIdentifier($latitude, $longitude, $content);

            $records[] = [
                'coordinate' => preg_match('/\bFIELD\h*$/i', substr($section, 0, $offset)) === 1
                    ? null
                    : Str::upper(Str::squish($latitude.' '.$longitude)),
                'content' => Str::squish($content),
            ];
        }

        return $records;
    }

    /**
     * Flattened PDF rows can join phase labels to a preceding DSTN value or FIR arrow.
     *
     * @param  list<array{coordinate: ?string, content: string}>  $records
     * @return list<array{coordinate: ?string, content: string}>
     */
    private function phaseDelimitedRecords(array $records): array
    {
        $splitRecords = [];

        foreach ($records as $record) {
            $parts = preg_split('/(?:(?<![A-Z0-9-])|(?<=\.\.\h(?:\d{4}|----))|(?<=<-))'
                .'(?=(?:TOC|TOD)\h+(?:\d{4}|----)\h+)/i', $record['content'], -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($parts as $index => $content) {
                $splitRecords[] = [
                    'coordinate' => $index === 0 ? $record['coordinate'] : null,
                    'content' => Str::squish($content),
                ];
            }
        }

        return $splitRecords;
    }

    /**
     * PDF text chunks can join the longitude decimal directly to a numeric IDENT.
     *
     * @return array{string, string}
     */
    private function restoreFlattenedIdentifier(string $latitude, string $longitude, string $content): array
    {
        if (preg_match('/^(?<prefix>[EW]\d{3}\h+[0-5]\d\.)(?<fraction>\d{2,})$/i', $longitude, $longitudeParts) !== 1
            || preg_match('/^(?<tail>[A-Z0-9-]+)\h+(?:\d{4}|----)\h+/i', $content, $contentParts) !== 1) {
            return [$longitude, $content];
        }

        $fraction = $longitudeParts['fraction'];

        for ($cut = 1; $cut < strlen($fraction); $cut++) {
            $coordinate = Str::upper(Str::squish($latitude.' '.$longitudeParts['prefix'].substr($fraction, 0, $cut)));
            $identifier = Str::upper(substr($fraction, $cut).$contentParts['tail']);

            if ($this->matchesCoordinateIdentifier($coordinate, $identifier)) {
                return [$longitudeParts['prefix'].substr($fraction, 0, $cut), substr($fraction, $cut).$content];
            }
        }

        return [$longitude, $content];
    }

    private function matchesCoordinateIdentifier(string $coordinate, string $identifier): bool
    {
        if (preg_match('/^(?<latHem>[NS])(?<latDeg>\d{2}) (?<latMin>\d{2}\.\d+) (?<lonHem>[EW])(?<lonDeg>\d{3}) (?<lonMin>\d{2}\.\d+)$/', $coordinate, $parts) !== 1) {
            return false;
        }

        if (preg_match('/^(?<latDeg>\d{2})(?<latHem>[NS])(?<lonDeg>\d{3})$/', $identifier, $wholeDegree) === 1) {
            return $parts['latDeg'] === $wholeDegree['latDeg']
                && $parts['latHem'] === $wholeDegree['latHem']
                && $parts['lonDeg'] === $wholeDegree['lonDeg']
                && (float) $parts['latMin'] === 0.0
                && (float) $parts['lonMin'] === 0.0;
        }

        if (preg_match('/^(?<latDeg>\d{2})(?<latMin>\d{3})(?<latHem>[NS])$/', $identifier, $latitudeFix) === 1) {
            return $parts['latDeg'] === $latitudeFix['latDeg']
                && $parts['latHem'] === $latitudeFix['latHem']
                && str_replace('.', '', $parts['latMin']) === $latitudeFix['latMin'];
        }

        return false;
    }

    private function kind(string $content, string $identifier): WaypointKind
    {
        if (! str_starts_with($identifier, '-')) {
            return WaypointKind::fromIdentifier($identifier);
        }

        $name = preg_quote(substr($identifier, 1), '/');

        return preg_match('/\bFIR\h*(?:FIR)?\h*->\h*'.$name.'\h*<-/i', $content) === 1
            ? WaypointKind::Fir
            : WaypointKind::Fix;
    }

    private function displayLabel(?string $coordinate, string $identifier, WaypointKind $kind): string
    {
        if ($kind === WaypointKind::Fir) {
            return substr($identifier, 1).' (FIR)';
        }

        if ($coordinate !== null && preg_match('/^(?<latitude>[NS])(?<latDeg>\d{2}) 00\.0+ (?<longitude>[EW])(?<lonDeg>\d{3}) 00\.0+$/', $coordinate, $parts) === 1
            && preg_match('/^\d{2}[NS]\d{3}$/', $identifier) === 1
            && $this->matchesCoordinateIdentifier($coordinate, $identifier)) {
            return $parts['latitude'].$parts['latDeg'].$parts['longitude'].$parts['lonDeg'];
        }

        return $identifier;
    }

    /**
     * Reads a navigation log row. ETOPS entry and exit points are printed in parentheses, such as
     * "(EENT)", and their rows carry a dashed frequency placeholder straight after the EFB dots.
     *
     * @return array{identifier: string, time: ?string, remaining_fuel: ?string, tbo: ?string}|null
     */
    private function detail(string $line): ?array
    {
        $matches = [];

        if (preg_match('/^\h*(?:\((?<boundary>[A-Z0-9]{2,7})\)|(?<identifier>-?[A-Z0-9]{2,7}))\h+(?:\d{4}|----)\h+(?<details>.+)$/i', $line, $matches) !== 1) {
            return null;
        }

        $timeMatches = [];
        $time = preg_match('/\h(?<time>\d{3}|---)\h+\.{2,3}\h+\.{2,3}(?:\h|$)/', $matches['details'], $timeMatches) === 1
            ? $timeMatches['time']
            : null;
        $fuelMatches = [];
        $tboMatches = [];
        $tbo = preg_match('/\h(?:\d{3}|---)\h+(?:\.{2,3}|\d{4})\h+(?:\.{2,3}|\d{4})\h+(?<tbo>\d{4}|----)\h+(?:\d{4}|----)(?:\h|$)/', $matches['details'], $tboMatches) === 1
            ? $tboMatches['tbo']
            : null;
        $remainingFuel = preg_match('/\h(?:\d{4}|----)\h+(?<fuel>\d{4}|----)\h+(?:\d{4}|\.{2,4})(?:\h|$|(?=-{4}))/', $matches['details'], $fuelMatches) === 1
            ? $fuelMatches['fuel']
            : null;

        return [
            'identifier' => Str::upper($matches['boundary'] !== '' ? $matches['boundary'] : $matches['identifier']),
            'time' => $time === '---' ? null : $time,
            'remaining_fuel' => $remainingFuel === '----' ? null : $remainingFuel,
            'tbo' => $tbo === '----' ? null : $tbo,
        ];
    }

    private function totalTime(string $line): ?string
    {
        $matches = [];

        if (preg_match('/\h(?<total_time>\d{2}\.\d{2})\h+\.{2,3}\h+\.{2,3}(?:\h|$)/', $line, $matches) !== 1) {
            return null;
        }

        return $matches['total_time'];
    }
}
