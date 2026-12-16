<?php

namespace App\Services\CrewBids;

use App\Jobs\RunClosingBidForecast;
use App\Models\BidPackage;
use App\Models\CrewBidSnapshot;
use App\Models\PilotSeniorityList;
use Illuminate\Support\Facades\Cache;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Throwable;

/**
 * Monte Carlo forecast of the closing hold. Known senior bids stay fixed; each outstanding eligible senior bids
 * a submitted order sampled from the pilots nearest in seniority, and every scenario runs the seniority allocation.
 *
 * @phpstan-import-type Prediction from PredictCrewBidLines
 *
 * @phpstan-type Choices array{lines: list<string>, complete: bool}
 * @phpstan-type QueuedSenior Choices|array{donors: list<int>}
 * @phpstan-type SimulationInput array{scenarios: int, capacities: array<string, int>, seniors: list<QueuedSenior>, donors: list<Choices>, order: list<string>}
 * @phpstan-type SimulationResult array{scenarios: int, outcomes: array<string, int>, uncertain_seniors: int}
 * @phpstan-type ForecastOutcome array{line: ?string, choice: ?int, kind: string, band: string, scenarios: int}
 * @phpstan-type Forecast array{state: string, reason: string, outstanding: int, scenarios: int, outcomes: list<ForecastOutcome>, notes: list<string>}
 */
class ForecastClosingBidHold
{
    public const MODEL_VERSION = 'nearest-seniority-bootstrap-v1';

    public const SCENARIOS = 500;

    public const NEIGHBORS = 10;

    private const NO_LINE = '';

    private const UNCERTAIN = '?';

    public function __construct(private MonthlyBidList $monthlyLists) {}

    /**
     * @param  Prediction  $prediction
     * @return Forecast
     */
    public function forUser(BidPackage $package, CrewBidSnapshot $working, PilotSeniorityList $list, string $seat, string $employee, array $prediction): array
    {
        if (! $prediction['available'] || ($prediction['likely'] === null && ! $prediction['exhausted'])) {
            return $this->unavailable('The closing forecast needs a current hold.');
        }
        $bidders = $working->bidders;
        $seniors = $this->monthlyLists->forecastSeniors($package, $seat, $list, $employee, $bidders);
        if ($seniors === null) {
            return $this->unavailable('Import the monthly bid list and match your name to forecast outstanding senior bids.');
        }
        $outstanding = $seniors['outstanding'];
        $input = $this->input($prediction, $bidders, $list, $employee, $outstanding);
        if ($input === null) {
            return $this->unavailable('No submitted bids are available to model outstanding senior pilots.');
        }
        $key = hash('sha256', self::MODEL_VERSION.json_encode($input));
        try {
            $result = $input['scenarios'] === 1 ? $this->simulate($key, $input) : $this->cached($key, $input);
        } catch (Throwable $exception) {
            report($exception);

            return $this->unavailable('The closing forecast could not be started. Your current hold is unaffected.');
        }

        return $result === null
            ? ['state' => 'pending', 'reason' => 'Simulating '.count($outstanding).' outstanding senior '.(count($outstanding) === 1 ? 'bid' : 'bids').' in the background. Check again shortly.', 'outstanding' => count($outstanding), 'scenarios' => 0, 'outcomes' => [], 'notes' => []]
            : $this->present($result, $prediction['order'], count($outstanding), $seniors['unresolved']);
    }

    /**
     * @param  SimulationInput  $input
     */
    public function run(string $key, array $input): void
    {
        try {
            Cache::put($this->resultKey($key), $this->simulate($key, $input), now()->addHours(12));
        } finally {
            $this->release($key);
        }
    }

    public function release(string $key): void
    {
        Cache::forget($this->resultKey($key).':queued');
    }

    /**
     * @param  SimulationInput  $input
     * @return SimulationResult
     */
    public function simulate(string $key, array $input): array
    {
        $random = new Randomizer(new Xoshiro256StarStar(hash('sha256', $key, true)));
        $outcomes = [];
        $uncertainSeniors = 0;
        for ($scenario = 0; $scenario < $input['scenarios']; $scenario++) {
            $remaining = $input['capacities'];
            $uncertain = false;
            foreach ($input['seniors'] as $senior) {
                ['lines' => $lines, 'complete' => $complete] = isset($senior['donors'])
                    ? $input['donors'][$senior['donors'][$random->getInt(0, count($senior['donors']) - 1)]]
                    : $senior;
                $placed = false;
                foreach ($lines as $line) {
                    if ($remaining[$line] > 0) {
                        $remaining[$line]--;
                        $placed = true;
                        break;
                    }
                }
                $uncertain = $uncertain || (! $placed && ! $complete);
            }
            $uncertainSeniors += (int) $uncertain;
            $outcome = $uncertain ? self::UNCERTAIN : $this->hold($input['order'], $remaining);
            $outcomes[$outcome] = ($outcomes[$outcome] ?? 0) + 1;
        }

        return ['scenarios' => $input['scenarios'], 'outcomes' => $outcomes, 'uncertain_seniors' => $uncertainSeniors];
    }

    /**
     * @param  Prediction  $prediction
     * @param  array<string, array{seniority: int, numbers: list<int>}>  $bidders
     * @param  list<string>  $outstanding
     * @return SimulationInput|null
     */
    private function input(array $prediction, array $bidders, PilotSeniorityList $list, string $employee, array $outstanding): ?array
    {
        $capacities = $numbers = [];
        foreach ($prediction['lines'] as $id => $line) {
            if ($line['status'] !== 'unknown' && $line['capacity'] > 0) {
                $capacities[$id] = $line['capacity'];
                if (preg_match('/\A[FQR]\s*([1-9]\d{0,3})\z/', $id, $match)) {
                    $numbers[(int) $match[1]] = $id;
                }
            }
        }
        $self = $bidders[$employee]['seniority'];
        $queue = $donors = [];
        foreach ($bidders as $id => $bidder) {
            if ((string) $id === $employee || $bidder['numbers'] === []) {
                continue;
            }
            $choices = $this->choices($bidder['numbers'], $numbers);
            if ($bidder['seniority'] < $self) {
                $queue[] = ['seniority' => $bidder['seniority'], 'senior' => $choices];
            }
            $donors[] = ['seniority' => $bidder['seniority'], 'choices' => $choices];
        }
        if ($outstanding !== [] && $donors === []) {
            return null;
        }
        foreach ($outstanding as $id) {
            $seniority = $list->pilots[$id]['seniority'];
            $nearest = array_keys($donors);
            usort($nearest, static fn (int $left, int $right): int => [abs($donors[$left]['seniority'] - $seniority), $donors[$left]['seniority']]
                <=> [abs($donors[$right]['seniority'] - $seniority), $donors[$right]['seniority']]);
            $queue[] = ['seniority' => $seniority, 'senior' => ['donors' => array_slice($nearest, 0, self::NEIGHBORS)]];
        }
        usort($queue, static fn (array $left, array $right): int => $left['seniority'] <=> $right['seniority']);

        return [
            'scenarios' => $outstanding === [] ? 1 : self::SCENARIOS,
            'capacities' => $capacities,
            'seniors' => array_column($queue, 'senior'),
            'donors' => array_column($donors, 'choices'),
            'order' => $prediction['order'],
        ];
    }

    /**
     * @param  list<string>  $order
     * @param  array<string, int>  $remaining
     */
    private function hold(array $order, array $remaining): string
    {
        foreach ($order as $line) {
            if (! isset($remaining[$line])) {
                return self::UNCERTAIN;
            }
            if ($remaining[$line] > 0) {
                return $line;
            }
        }

        return self::NO_LINE;
    }

    /**
     * A bid order stops at its first choice outside this package's known lines, because what follows depends on it.
     *
     * @param  list<int>  $bid
     * @param  array<int, string>  $numbers
     * @return Choices
     */
    private function choices(array $bid, array $numbers): array
    {
        $lines = [];
        foreach ($bid as $number) {
            if (! isset($numbers[$number])) {
                return ['lines' => $lines, 'complete' => false];
            }
            if (! in_array($numbers[$number], $lines, true)) {
                $lines[] = $numbers[$number];
            }
        }

        return ['lines' => $lines, 'complete' => true];
    }

    /**
     * @param  SimulationInput  $input
     * @return SimulationResult|null
     */
    private function cached(string $key, array $input): ?array
    {
        $resultKey = $this->resultKey($key);
        $result = Cache::get($resultKey);
        if ($result === null && Cache::add($resultKey.':queued', true, 600)) {
            try {
                RunClosingBidForecast::dispatch($key, $input);
            } catch (Throwable $exception) {
                $this->release($key);
                throw $exception;
            }
            $result = Cache::get($resultKey);
        }

        return $result;
    }

    /**
     * @param  SimulationResult  $result
     * @param  list<string>  $order
     * @return Forecast
     */
    private function present(array $result, array $order, int $outstanding, int $unresolved): array
    {
        $outcomes = [];
        foreach ($result['outcomes'] as $line => $scenarios) {
            $line = (string) $line;
            $choice = array_search($line, $order, true);
            $share = $scenarios / $result['scenarios'];
            $outcomes[] = [
                'line' => in_array($line, [self::NO_LINE, self::UNCERTAIN], true) ? null : $line,
                'choice' => $choice === false ? null : $choice + 1,
                'kind' => match (true) {
                    $line === self::NO_LINE => 'none',
                    $line === self::UNCERTAIN => 'uncertain',
                    str_starts_with($line, 'F') => 'flying',
                    default => 'reserve',
                },
                'band' => match (true) {
                    $share >= 0.6 => 'Likely',
                    $share >= 0.25 => 'Possible',
                    $share >= 0.05 => 'Less likely',
                    default => 'Rare',
                },
                'scenarios' => $scenarios,
            ];
        }
        usort($outcomes, static fn (array $left, array $right): int => [$left['choice'] ?? PHP_INT_MAX, $left['kind']] <=> [$right['choice'] ?? PHP_INT_MAX, $right['kind']]);
        $notes = [match (true) {
            $outstanding > 0 => 'Known bids stay fixed. Late revisions are not modeled.',
            $unresolved === 0 => 'All matched senior pilots have bid, so the forecast matches the current hold.',
            default => 'All matched senior pilots have bid. The result can still change if an unresolved senior bids.',
        }];
        if ($unresolved > 0) {
            $notes[] = $unresolved.' unresolved senior '.($unresolved === 1 ? 'rank is' : 'ranks are').' not modeled: unmatched names, conflicting seniority or special assignments.';
        }
        if ($result['uncertain_seniors'] > 0) {
            $notes[] = 'In '.$result['uncertain_seniors'].' of '.$result['scenarios'].' scenarios a senior reached a choice outside this package, so your result in those scenarios is unknown.';
        }

        return [
            'state' => 'ready',
            'reason' => $outstanding === 0 ? 'No matched senior bids are outstanding.'
                : $result['scenarios'].' scenarios model '.$outstanding.' outstanding senior '.($outstanding === 1 ? 'bid' : 'bids').' from the '.self::NEIGHBORS.' submitted bids nearest in seniority.',
            'outstanding' => $outstanding,
            'scenarios' => $result['scenarios'],
            'outcomes' => $outcomes,
            'notes' => $notes,
        ];
    }

    /** @return Forecast */
    private function unavailable(string $reason): array
    {
        return ['state' => 'unavailable', 'reason' => $reason, 'outstanding' => 0, 'scenarios' => 0, 'outcomes' => [], 'notes' => []];
    }

    private function resultKey(string $key): string
    {
        return 'crew-bid-forecast:'.$key;
    }
}
