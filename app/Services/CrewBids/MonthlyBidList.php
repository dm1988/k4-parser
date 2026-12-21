<?php

namespace App\Services\CrewBids;

use App\Models\BidPackage;
use App\Models\PilotSeniorityList;
use DateTimeImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Roster array{CA:list<string>, FO:list<string>, special:array<string,list<string>>}
 * @phpstan-type Workbook array{period:string, fleets:array{747:Roster, 777:Roster}}
 * @phpstan-type Coverage array{rank:int,total:int,submitted:int,outstanding:int,unresolved:int,special:int,conflicts:int}
 */
class MonthlyBidList
{
    public function __construct(private ReadBidWorkbook $reader) {}

    /** @return Roster */
    public function read(string $path, string $period, string $fleet): array
    {
        if (! in_array($fleet, ['747', '777'], true) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $period) || ! is_file($path)) {
            throw ValidationException::withMessages(['files' => 'Provide a readable workbook, YYYY-MM period and 747 or 777 fleet.']);
        }
        [, $rows] = $this->reader->read($path, $fleet);
        if ($this->period($rows[0]['A'] ?? '', $fleet) !== $period) {
            throw ValidationException::withMessages(['files' => 'The monthly bid list heading must match the requested period and fleet.']);
        }

        return $this->roster($rows);
    }

    /** Whether a workbook is a monthly bid list rather than an Overview, whatever month it covers. */
    public function recognizes(string $path): bool
    {
        foreach (['747', '777'] as $fleet) {
            try {
                [, $rows] = $this->reader->read($path, $fleet);
            } catch (ValidationException) {
                continue;
            }
            if (str_contains($rows[0]['A'] ?? '', 'Bidding Seniority')) {
                return true;
            }
        }

        return false;
    }

    /** @return Workbook */
    public function readWorkbook(string $path, string $expectedPeriod): array
    {
        try {
            $fleets = [];
            foreach (['747', '777'] as $fleet) {
                [, $rows] = $this->reader->read($path, $fleet);
                if ($this->period($rows[0]['A'] ?? '', $fleet) !== $expectedPeriod) {
                    throw ValidationException::withMessages(['files' => "The B$fleet bid list heading must match the package month ($expectedPeriod)."]);
                }
                $fleets[$fleet] = $this->roster($rows);
            }

            return ['period' => $expectedPeriod, 'fleets' => $fleets];
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['monthlyList' => $exception->getMessage()]);
        }
    }

    private function period(string $heading, string $fleet): ?string
    {
        $prefix = "$fleet Bidding Seniority - ";
        if (! str_starts_with($heading, $prefix) || ! preg_match('/\A[A-Za-z]+ \d{4}\z/', $month = substr($heading, strlen($prefix)))) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!F Y', $month);

        return $date !== false && $date->format('F Y') === $month ? $date->format('Y-m') : null;
    }

    /** @param list<array<string,string>> $rows
     * @return Roster
     */
    private function roster(array $rows): array
    {
        array_shift($rows);
        $roster = ['CA' => [], 'FO' => [], 'special' => []];
        $groups = [];
        foreach ($rows as $row) {
            foreach (['CA' => ['A', 'B'], 'FO' => ['C', 'D']] as $seat => [$rank,$name]) {
                $number = $row[$rank] ?? '';
                $pilot = $row[$name] ?? '';
                if ($number === '' && $pilot === '') {
                    continue;
                }
                if ($number !== (string) (count($roster[$seat]) + 1) || $pilot === '' || mb_strlen($pilot) > 200) {
                    throw ValidationException::withMessages(['files' => "Invalid $seat name or nonconsecutive monthly rank."]);
                }
                $roster[$seat][] = $this->key($pilot);
            }
            foreach (['G', 'J', 'M'] as $column) {
                $value = $row[$column] ?? '';
                if ($value === '') {
                    continue;
                }
                if (preg_match('/^(Sim Instructors|(?:CA|FO) (?:SIM|OE|CQ SCHEDULED)|VAC (?:CA|FO))$/iD', $value)) {
                    $groups[$column] = strtoupper($value);
                } elseif (isset($groups[$column])) {
                    $roster['special'][$groups[$column]][] = $this->key($value);
                }
            }
        }
        if (! $roster['CA'] || ! $roster['FO']) {
            throw ValidationException::withMessages(['files' => 'Both monthly seating lists are required.']);
        }

        return $roster;
    }

    /** @param Roster $roster */
    public function store(string $period, string $fleet, array $roster): void
    {
        DB::table('monthly_bid_lists')->upsert([['period' => $period, 'fleet' => $fleet, 'roster' => Crypt::encrypt($roster)]], ['period', 'fleet'], ['roster']);
    }

    /** @param Workbook $workbook */
    public function storeWorkbook(array $workbook, bool $replace = true): void
    {
        $rows = [];
        foreach ($workbook['fleets'] as $fleet => $roster) {
            $rows[] = ['period' => $workbook['period'], 'fleet' => (string) $fleet, 'roster' => Crypt::encrypt($roster)];
        }

        if ($replace) {
            DB::table('monthly_bid_lists')->upsert($rows, ['period', 'fleet'], ['roster']);
        } else {
            DB::table('monthly_bid_lists')->insertOrIgnore($rows);
        }
    }

    public function imported(BidPackage $package): bool
    {
        return DB::table('monthly_bid_lists')->where(['period' => $package->period, 'fleet' => $package->fleet])->exists();
    }

    /**
     * @param  array<string, array{numbers:list<int>}>  $bidders
     * @return Coverage|null
     */
    public function coverage(BidPackage $package, string $seat, PilotSeniorityList $list, string $employee, array $bidders): ?array
    {
        $seniors = $this->seniors($package, $seat, $list, $employee, $bidders);
        if ($seniors === null) {
            return null;
        }
        unset($seniors['outstanding_ids']);

        return $seniors;
    }

    /**
     * Matched, eligible pilots ahead of the employee on the monthly list who have not submitted a bid, and the count of senior ranks that could not be resolved.
     *
     * @param  array<string, array{numbers:list<int>}>  $bidders
     * @return array{outstanding: list<string>, unresolved: int}|null
     */
    public function forecastSeniors(BidPackage $package, string $seat, PilotSeniorityList $list, string $employee, array $bidders): ?array
    {
        $seniors = $this->seniors($package, $seat, $list, $employee, $bidders);

        return $seniors === null ? null : ['outstanding' => $seniors['outstanding_ids'], 'unresolved' => $seniors['unresolved']];
    }

    /**
     * @param  array<string, array{numbers:list<int>}>  $bidders
     * @return array{rank:int,total:int,submitted:int,outstanding:int,unresolved:int,special:int,conflicts:int,outstanding_ids:list<string>}|null
     */
    private function seniors(BidPackage $package, string $seat, PilotSeniorityList $list, string $employee, array $bidders): ?array
    {
        $value = DB::table('monthly_bid_lists')->where(['period' => $package->period, 'fleet' => $package->fleet])->value('roster');
        if ($value === null) {
            return null;
        }
        /** @var Roster $roster */
        $roster = Crypt::decrypt($value);
        $names = $roster[$seat];
        $counts = array_count_values($names);
        $pilots = $list->pilots;
        $index = [];
        foreach ($pilots as $id => $pilot) {
            $index[$this->key($pilot['name'])][] = (string) $id;
        }
        $self = $this->key($pilots[$employee]['name']);
        $position = array_search($self, $names, true);
        if ($position === false || $counts[$self] !== 1 || $index[$self] !== [$employee]) {
            return null;
        }
        $special = [];
        foreach ($roster['special'] as $group => $members) {
            if ($group === 'SIM INSTRUCTORS' || in_array($seat, explode(' ', $group), true)) {
                $special = array_merge($special, $members);
            }
        }
        $submitted = $unresolved = $conflicts = 0;
        $outstanding = [];
        $previous = 0;
        foreach (array_slice($names, 0, $position) as $name) {
            if ($counts[$name] !== 1 || count($index[$name] ?? []) !== 1 || in_array($name, $special, true)) {
                $unresolved++;

                continue;
            }
            $id = $index[$name][0];
            $rank = $pilots[$id]['seniority'];
            if ($rank >= $pilots[$employee]['seniority'] || $rank <= $previous) {
                $conflicts++;
                $unresolved++;

                continue;
            }
            $previous = $rank;
            if (empty($bidders[$id]['numbers'])) {
                $outstanding[] = $id;
            } else {
                $submitted++;
            }
        }

        return ['rank' => $position + 1, 'total' => count($names), 'submitted' => $submitted, 'outstanding' => count($outstanding), 'unresolved' => $unresolved, 'special' => count(array_unique($special)), 'conflicts' => $conflicts, 'outstanding_ids' => $outstanding];
    }

    private function key(string $name): string
    {
        $parts = explode(',', $name, 2);
        if (isset($parts[1])) {
            $name = $parts[0].' '.explode(' ', trim($parts[1]))[0];
        }

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
