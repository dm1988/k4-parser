<?php

namespace App\Services\CrewBids;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ReadBidOverview
{
    /** @return array{period: string, fleet: string, lines: array<string, array<string, mixed>>} */
    public function read(string $path): array
    {
        [$fleet, $rows] = (new ReadBidWorkbook)->read($path);

        return $this->normalize($rows, $fleet);
    }

    /** @param list<array<string, string>> $rows
     * @return array{period: string, fleet: string, lines: array<string, array<string, mixed>>}
     */
    private function normalize(array $rows, string $fleet): array
    {
        $header = array_shift($rows) ?? [];
        if (($header['A'] ?? '') !== 'Line Name' || ($header['B'] ?? '') !== 'Crew Complement' || ($header['C'] ?? '') !== 'Credit') {
            $this->invalid('The Overview headers are not supported.');
        }
        $dates = [];
        foreach ($header as $column => $value) {
            if (ctype_digit($value) && (int) $value >= 40000 && (int) $value <= 80000) {
                $dates[$column] = CarbonImmutable::parse('1899-12-30', 'UTC')->addDays((int) $value)->format('Y-m-d');
            }
        }
        if (count($dates) < 28 || substr(reset($dates), 8) !== '01') {
            $this->invalid('The Overview needs dated daily columns beginning on the first of the month.');
        }
        $period = substr(reset($dates), 0, 7);
        $month = CarbonImmutable::parse($period.'-01', 'UTC');
        $lines = [];
        foreach ($rows as $row) {
            $id = $row['A'] ?? '';
            if ($id === '' || $id === 'Line Name') {
                continue;
            }
            if (! preg_match('/^[FQR]\d{1,4}$/', $id) || isset($lines[$id])) {
                $this->invalid('The Overview contains an unsupported or duplicate line ID.');
            }
            if (! preg_match('/^(?:(\d+) CA (\d+) FO|(\d+) FO ONLY)$/', $row['B'] ?? '', $crew)) {
                $this->invalid('The Overview contains an unsupported crew complement.');
            }
            $reserve = $id[0] !== 'F';
            $calendar = [];
            $pairings = [];
            $dateColumns = $dates;
            if ($reserve) {
                /** Reserve sections omit the three summary columns; their date cells start at D. */
                $dateColumns = [];
                for ($day = 1; $day <= $month->daysInMonth; $day++) {
                    $dateColumns[$this->column($day + 3)] = $month->addDays($day - 1)->format('Y-m-d');
                }
            }
            foreach ($dateColumns as $column => $date) {
                $value = $row[$column] ?? '';
                $status = match (true) {
                    $value === '' => 'off',
                    strtolower($value) === 'x', ctype_digit($value), in_array(strtoupper($value), ['RSV', 'TRN', 'DH'], true) => 'occupied',
                    default => 'unknown',
                };
                $calendar[$date] = ['status' => $status, 'activity' => $status === 'occupied' ? ($reserve ? 'Reserve' : 'Trip / occupied') : ucfirst($status)];
                if (! $reserve && ctype_digit($value)) {
                    $pairings[] = ['id' => $value, 'date' => $date];
                }
            }
            for ($day = 1; $day <= $month->daysInMonth; $day++) {
                $date = $month->addDays($day - 1)->format('Y-m-d');
                $calendar[$date] ??= ['status' => 'unknown', 'activity' => 'Unknown'];
            }
            ksort($calendar);
            $lines[$id] = [
                'id' => $id, 'type' => $reserve ? 'reserve' : 'flying',
                'captains' => (int) $crew[1], 'first_officers' => (int) ($crew[2] !== '' ? $crew[2] : $crew[3]),
                'crew' => $row['B'], 'credit' => $this->credit($row['C'] ?? ''),
                'calendar' => $calendar, 'pairings' => $pairings, 'start_city' => null,
                'duty_days' => ! $reserve && ctype_digit($row['D'] ?? '') ? (int) $row['D'] : null,
                'carry_in' => ! $reserve && ctype_digit($row['F'] ?? '') ? (int) $row['F'] : null,
            ];
        }
        if ($lines === []) {
            $this->invalid('The Overview contains no supported lines.');
        }

        return ['period' => $period, 'fleet' => $fleet, 'lines' => $lines];
    }

    public function credit(string $value): ?int
    {
        return preg_match('/^(\d{1,3})[:+](\d{2})$/', trim($value), $match) && (int) $match[2] < 60
            ? (int) $match[1] * 60 + (int) $match[2] : null;
    }

    private function column(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + $number % 26).$name;
            $number = intdiv($number, 26);
        }

        return $name;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['files' => $message]);
    }
}
