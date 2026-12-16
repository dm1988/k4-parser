<?php

namespace App\Services\CrewBids;

use App\Models\BidPackage;
use App\Models\PilotSeniorityList;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Roster array{CA:list<string>, FO:list<string>, special:array<string,list<string>>}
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
        $heading = array_shift($rows);
        $month = date('F Y', strtotime($period.'-01'));
        if (($heading['A'] ?? '') !== "$fleet Bidding Seniority - $month") {
            throw ValidationException::withMessages(['files' => 'The monthly bid list heading must match the requested period and fleet.']);
        }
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

    /**
     * @param  array<string, array{numbers:list<int>}>  $bidders
     * @return Coverage|null
     */
    public function coverage(BidPackage $package, string $seat, PilotSeniorityList $list, string $employee, array $bidders): ?array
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
        $submitted = $outstanding = $unresolved = $conflicts = 0;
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
                $outstanding++;
            } else {
                $submitted++;
            }
        }

        return ['rank' => $position + 1, 'total' => count($names), 'submitted' => $submitted, 'outstanding' => $outstanding, 'unresolved' => $unresolved, 'special' => count(array_unique($special)), 'conflicts' => $conflicts];
    }

    private function key(string $name): string
    {
        $parts = explode(',', $name, 2);
        if (isset($parts[1])) {
            $name = $parts[0].' '.explode(' ', trim($parts[1]))[0];
        }

        return mb_strtolower(trim((string) preg_replace('/\s+/u',' ',$name)));
    }
}
