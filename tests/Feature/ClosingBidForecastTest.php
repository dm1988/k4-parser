<?php

namespace Tests\Feature;

use App\Jobs\RunClosingBidForecast;
use App\Models\BidPackage;
use App\Models\CrewBidSnapshot;
use App\Models\PilotSeniorityList;
use App\Models\User;
use App\Services\CrewBids\ForecastClosingBidHold;
use App\Services\CrewBids\MonthlyBidList;
use App\Services\CrewBids\PredictCrewBidLines;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class ClosingBidForecastTest extends TestCase
{
    use RefreshDatabase;

    public function test_outstanding_senior_bids_from_the_ten_nearest_bidders_move_the_closing_forecast_below_the_current_hold(): void
    {
        $package = BidPackage::factory()->create();
        $user = $this->viewer();
        $this->monthlyList();
        $bidders = $this->bidders(outstanding: '910002');
        for ($junior = 1; $junior <= 9; $junior++) {
            $bidders['92000'.$junior] = ['name' => 'Junior, Pilot '.$junior, 'seniority' => 0, 'numbers' => [$junior === 9 ? 2 : 1]];
        }
        $snapshot = CrewBidSnapshot::factory()->create(['bidders' => $bidders]);

        $prediction = app(PredictCrewBidLines::class)->forUser($package, $snapshot, 'FO', $user, []);

        $this->assertSame('F1', $prediction['likely']);
        $this->assertSame([
            'state' => 'ready',
            'reason' => '500 scenarios model 1 outstanding senior bid from the 10 submitted bids nearest in seniority.',
            'outstanding' => 1,
            'scenarios' => 500,
            'outcomes' => [['line' => 'R2', 'choice' => 2, 'kind' => 'reserve', 'band' => 'Likely', 'scenarios' => 500]],
            'notes' => ['Known bids stay fixed. Late revisions are not modeled.'],
        ], $prediction['forecast']);
        $this->actingAs($user)->get(route('crew-bids.employees.index', $package))->assertOk()
            ->assertSeeInOrder(['Closing forecast', 'Likely', 'R2', 'choice 2 · reserve']);
    }

    public function test_varied_senior_demand_shows_each_outcome_including_no_selected_line(): void
    {
        $package = BidPackage::factory()->create();
        $user = $this->viewer();
        $this->monthlyList();
        $bidders = $this->bidders(outstanding: '910002');
        $bidders['900000']['numbers'] = [2];
        $snapshot = CrewBidSnapshot::factory()->create(['bidders' => $bidders]);

        $forecast = app(PredictCrewBidLines::class)->forUser($package, $snapshot, 'FO', $user, ['F1'])['forecast'];

        $this->assertSame([['F1', 1, 'flying', 'Possible'], [null, null, 'none', 'Possible']], array_map(
            static fn (array $outcome): array => [$outcome['line'], $outcome['choice'], $outcome['kind'], $outcome['band']],
            $forecast['outcomes'],
        ));
        $this->assertSame(500, array_sum(array_column($forecast['outcomes'], 'scenarios')));
    }

    public function test_simulation_runs_once_in_the_background_and_is_shown_after_it_finishes(): void
    {
        $queue = Queue::fake([RunClosingBidForecast::class]);
        $package = BidPackage::factory()->create();
        $user = $this->viewer();
        $this->monthlyList();
        $snapshot = CrewBidSnapshot::factory()->create(['bidders' => $this->bidders(outstanding: '910002')]);
        $predictions = app(PredictCrewBidLines::class);

        $first = $predictions->forUser($package, $snapshot, 'FO', $user, [])['forecast'];
        $second = $predictions->forUser($package, $snapshot, 'FO', $user, [])['forecast'];
        $queue->pushed(RunClosingBidForecast::class)->sole()->handle(app(ForecastClosingBidHold::class));
        $finished = $predictions->forUser($package, $snapshot, 'FO', $user, [])['forecast'];

        $this->assertSame(['pending', 'pending', 'ready'], [$first['state'], $second['state'], $finished['state']]);
        $this->assertSame('Simulating 1 outstanding senior bid in the background. Check again shortly.', $first['reason']);
        $queue->assertPushed(RunClosingBidForecast::class, 1);
    }

    public function test_forecast_is_unavailable_without_the_monthly_bid_list_and_matches_the_hold_when_no_senior_bid_is_outstanding(): void
    {
        $package = BidPackage::factory()->create();
        $user = $this->viewer();
        $snapshot = CrewBidSnapshot::factory()->create(['bidders' => $this->bidders()]);
        $predictions = app(PredictCrewBidLines::class);

        $withoutList = $predictions->forUser($package, $snapshot, 'FO', $user, [])['forecast'];
        $this->monthlyList();
        $complete = $predictions->forUser($package, $snapshot, 'FO', $user, [])['forecast'];

        $this->assertSame(['unavailable', 'Import the monthly bid list and match your name to forecast outstanding senior bids.'], [$withoutList['state'], $withoutList['reason']]);
        $this->assertSame([['line' => 'F1', 'choice' => 1, 'kind' => 'flying', 'band' => 'Likely', 'scenarios' => 1]], $complete['outcomes']);
        $this->assertSame(['All matched senior pilots have bid, so the forecast matches the current hold.'], $complete['notes']);
    }

    public function test_a_senior_displaced_onto_an_unresolved_choice_makes_the_scenario_unknown(): void
    {
        $package = BidPackage::factory()->create();
        $payload = $package->payload;
        $payload['lines']['F1']['first_officers'] = 1;
        $package->forceFill(['payload' => $payload])->save();
        $user = $this->viewer();
        $this->monthlyList();
        $bidders = $this->bidders(outstanding: '910001');
        $bidders['910002']['numbers'] = [1, 3, 2];

        $prediction = app(PredictCrewBidLines::class)->forUser($package, CrewBidSnapshot::factory()->create(['bidders' => $bidders]), 'FO', $user, []);

        $this->assertSame('R2', $prediction['likely']);
        $this->assertSame([['line' => null, 'choice' => null, 'kind' => 'uncertain', 'band' => 'Likely', 'scenarios' => 500]], $prediction['forecast']['outcomes']);
        $this->assertSame('In 500 of 500 scenarios a senior reached a choice outside this package, so your result in those scenarios is unknown.', $prediction['forecast']['notes'][1]);
    }

    public function test_a_sampled_bid_stops_at_its_first_unresolved_choice(): void
    {
        $package = BidPackage::factory()->create();
        $user = $this->viewer();
        $this->monthlyList();
        $bidders = $this->bidders(outstanding: '910001');
        $bidders['900000']['numbers'] = [3, 1];

        $forecast = app(PredictCrewBidLines::class)->forUser($package, CrewBidSnapshot::factory()->create(['bidders' => $bidders]), 'FO', $user, [])['forecast'];

        $this->assertSame([['F1', 'Possible'], [null, 'Possible']], array_map(
            static fn (array $outcome): array => [$outcome['line'], $outcome['band']],
            $forecast['outcomes'],
        ));
    }

    public function test_unresolved_seniors_qualify_a_forecast_with_no_outstanding_matched_bids(): void
    {
        $package = BidPackage::factory()->create();
        $user = $this->viewer();
        app(MonthlyBidList::class)->store('2026-11', '777', ['CA' => ['captain first'], 'FO' => ['example avery', 'unmatched pilot', 'sample morgan', 'demo casey'], 'special' => []]);

        $forecast = app(PredictCrewBidLines::class)->forUser($package, CrewBidSnapshot::factory()->create(['bidders' => $this->bidders()]), 'FO', $user, [])['forecast'];

        $this->assertSame([
            'All matched senior pilots have bid. The result can still change if an unresolved senior bids.',
            '1 unresolved senior rank is not modeled: unmatched names, conflicting seniority or special assignments.',
        ], $forecast['notes']);
    }

    public function test_a_queue_failure_leaves_the_current_hold_and_retries_on_the_next_projection(): void
    {
        Exceptions::fake();
        $this->mock(Dispatcher::class)->shouldReceive('dispatch')->twice()->andThrow(new RuntimeException('Queue unavailable'));
        $package = BidPackage::factory()->create();
        $user = $this->viewer();
        $this->monthlyList();
        $snapshot = CrewBidSnapshot::factory()->create(['bidders' => $this->bidders(outstanding: '910002')]);
        $predictions = app(PredictCrewBidLines::class);

        $prediction = $predictions->forUser($package, $snapshot, 'FO', $user, []);
        $predictions->forUser($package, $snapshot, 'FO', $user, []);

        $this->assertSame('F1', $prediction['likely']);
        $this->assertSame(['unavailable', 'The closing forecast could not be started. Your current hold is unaffected.'], [$prediction['forecast']['state'], $prediction['forecast']['reason']]);
        Exceptions::assertReported(RuntimeException::class);
    }

    private function viewer(): User
    {
        PilotSeniorityList::factory()->create();
        $user = User::factory()->crewBidsAccess()->create();
        $user->forceFill(['crew_bid_employee_number' => '910003', 'crew_bid_employee_verified_at' => now()])->save();

        return $user;
    }

    private function monthlyList(): void
    {
        app(MonthlyBidList::class)->store('2026-11', '777', ['CA' => ['captain first'], 'FO' => ['example avery', 'sample morgan', 'demo casey', 'viewer taylor'], 'special' => []]);
    }

    /** @return array<string, array{name: string, seniority: int, numbers: list<int>}> */
    private function bidders(?string $outstanding = null): array
    {
        $bidders = [
            '910001' => ['name' => 'Example, Avery', 'seniority' => 10, 'numbers' => [1]],
            '910002' => ['name' => 'Sample, Morgan', 'seniority' => 20, 'numbers' => [2]],
            '910003' => ['name' => 'Demo, Casey', 'seniority' => 30, 'numbers' => [1, 2]],
            '900000' => ['name' => 'Viewer, Taylor', 'seniority' => 40, 'numbers' => [1]],
        ];
        if ($outstanding !== null) {
            $bidders[$outstanding]['numbers'] = [];
        }

        return $bidders;
    }
}
