<?php

namespace Tests\Feature\Livewire\FlightPlanBrief\Workspace;

use App\Actions\FlightPlan\BuildFlightPlanData;
use App\DTOs\WeightBalance\AircraftWeightLimits;
use App\Enums\FlightPlanTask;
use App\Livewire\FlightPlanBrief;
use App\Models\User;
use App\Services\FlightPlan\FlightPlanResultSerializer;
use App\Services\Infrastructure\FlightPlanResultStore;
use App\ValueObjects\WeightQuantity;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Livewire\FlightPlanBrief\FlightPlanBriefTestCase;

class UserRampFuelTest extends FlightPlanBriefTestCase
{
    public function test_saved_ramp_fuel_shows_beside_the_planned_value_and_carries_to_flight_init_and_maintenance_log(): void
    {
        $user = User::factory()->admin()->create();
        $key = $this->storeRelease($user);

        $component = Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->set('userRampFuelEntry', '165')
            ->call('saveUserRampFuel');

        $component->assertHasNoErrors()
            ->assertSet('userRampFuelEntry', '165000')
            ->assertSeeHtml('aria-label="Ramp fuel: 162,600 pounds"')
            ->assertSeeHtml('aria-label="Your ramp fuel: 165,000 pounds"')
            ->assertSeeText('163.0 k lbs at takeoff')
            ->assertDontSeeHtml('aria-label="Ramp fuel cautions"');
        $this->assertSame(165000, app(FlightPlanResultStore::class)->userRampFuel($user, $key));

        $component->call('selectTask', FlightPlanTask::FlightInit->value)
            ->assertSeeText('Ramp fuel (pilot entered)')
            ->assertSeeText('165,000 LB')
            ->assertDontSeeText('Estimated ramp fuel');
        $component->call('selectTask', FlightPlanTask::MaintenanceLog->value)
            ->assertSeeText('Ramp fuel, pilot entered (1,000 LB)')
            ->assertSeeText('165.0');
    }

    public function test_ramp_fuel_below_planned_shows_a_caution(): void
    {
        $user = User::factory()->admin()->create();
        $this->storeRelease($user);

        Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->set('userRampFuelEntry', '162.1')
            ->call('saveUserRampFuel')
            ->assertHasNoErrors()
            ->assertSeeText('Below planned ramp fuel by 500 LB.')
            ->assertDontSeeText('exceeds the');
    }

    public function test_ramp_fuel_that_takes_weights_over_their_limits_shows_a_caution_for_each(): void
    {
        $user = User::factory()->admin()->create();
        $this->storeRelease($user);

        Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->set('userRampFuelEntry', '166000')
            ->call('saveUserRampFuel')
            ->assertHasNoErrors()
            ->assertSeeText('Ramp weight 586,000 LB exceeds the 585,000 LB limit by 1,000 LB.')
            ->assertSeeText('Takeoff gross weight 584,000 LB exceeds the 583,000 LB limit by 1,000 LB.')
            ->assertDontSeeText('Estimated landing weight 473,400 LB')
            ->assertDontSeeText('Below planned ramp fuel');
    }

    public function test_weight_and_balance_shows_weights_adjusted_for_the_pilots_ramp_fuel_beside_release_values(): void
    {
        $user = User::factory()->admin()->create();
        $this->storeRelease($user);
        $component = Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->assertSeeText('2 near limit, 1 heavy');

        $component->set('userRampFuelEntry', '166000')->call('saveUserRampFuel');

        $component->assertSeeText('2 over limit, 1 heavy');
        $component->call('selectTask', FlightPlanTask::WeightAndBalance->value)
            ->assertSeeText('Ramp, takeoff and landing weights include your 166,000 LB ramp fuel (+3,400 LB vs planned).')
            ->assertSeeInOrder(['586,000', 'Release: 582,600 LB'])
            ->assertSeeInOrder(['584,000', 'Release: 580,600 LB'])
            ->assertSeeInOrder(['164,000', 'Release: 160,600 LB'])
            ->assertSeeInOrder(['473,400', 'Release: 470,000 LB'])
            ->assertSeeText('420,000')
            ->assertDontSeeText('Release: 420,000 LB')
            ->assertSeeText('Calculated from confirmed zero-fuel weight and your ramp fuel.')
            ->assertSeeText('Structural limit exceeded');
    }

    public function test_fuel_page_keeps_planned_values_and_adds_the_pilots_ramp_and_takeoff_fuel(): void
    {
        $user = User::factory()->admin()->create();
        $this->storeRelease($user);

        Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->set('userRampFuelEntry', '166000')
            ->call('saveUserRampFuel')
            ->call('selectTask', FlightPlanTask::FuelScore->value)
            ->assertSeeInOrder(['Ramp', '162.6', 'Yours', '166.0 k lbs', 'Taxi', '2.0', 'Takeoff', '160.6', 'Yours', '164.0 k lbs', 'Trip']);
    }

    public function test_without_a_pilot_ramp_fuel_weight_and_balance_and_fuel_show_release_values_only(): void
    {
        $user = User::factory()->admin()->create();
        $this->storeRelease($user);
        $component = Livewire::actingAs($user)->test(FlightPlanBrief::class);

        $component->call('selectTask', FlightPlanTask::WeightAndBalance->value)
            ->assertSeeText('582,600')
            ->assertDontSeeText('Release:')
            ->assertDontSeeText('include your');
        $component->call('selectTask', FlightPlanTask::FuelScore->value)
            ->assertDontSeeText('Yours');
    }

    #[TestWith(['lots', 'Enter ramp fuel as a number.'])]
    #[TestWith(['400', 'Enter ramp fuel between 81,300 LB and 325,200 LB.'])]
    #[TestWith(['80000', 'Enter ramp fuel between 81,300 LB and 325,200 LB.'])]
    public function test_unreasonable_ramp_fuel_is_rejected_without_saving(string $entry, string $message): void
    {
        $user = User::factory()->admin()->create();
        $key = $this->storeRelease($user);

        Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->set('userRampFuelEntry', $entry)
            ->call('saveUserRampFuel')
            ->assertHasErrors(['userRampFuelEntry' => $message])
            ->assertSeeText($message)
            ->assertDontSeeHtml('aria-label="Your ramp fuel:');

        $this->assertNull(app(FlightPlanResultStore::class)->userRampFuel($user, $key));
    }

    public function test_using_planned_clears_the_saved_ramp_fuel(): void
    {
        $user = User::factory()->admin()->create();
        $key = $this->storeRelease($user);
        app(FlightPlanResultStore::class)->saveUserRampFuel($user, $key, 165000);

        $component = Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->assertSet('userRampFuelEntry', '165000')
            ->call('clearUserRampFuel');

        $component->assertHasNoErrors()
            ->assertSet('userRampFuelEntry', '')
            ->assertDontSeeHtml('aria-label="Your ramp fuel:');
        $this->assertNull(app(FlightPlanResultStore::class)->userRampFuel($user, $key));

        $component->call('selectTask', FlightPlanTask::FlightInit->value)
            ->assertSeeText('Estimated ramp fuel')
            ->assertSeeText('162,600 LB');
    }

    public function test_a_new_release_starts_without_the_previous_ramp_fuel(): void
    {
        $user = User::factory()->admin()->create();
        $store = app(FlightPlanResultStore::class);
        $store->saveUserRampFuel($user, $this->storeRelease($user), 165000);

        $newKey = $this->storeRelease($user);

        $this->assertNull($store->userRampFuel($user, $newKey));
    }

    public function test_another_users_brief_ramp_fuel_cannot_be_changed(): void
    {
        $owner = User::factory()->admin()->create();
        $key = $this->storeRelease($owner);

        $saved = app(FlightPlanResultStore::class)->saveUserRampFuel(User::factory()->admin()->create(), $key, 165000);

        $this->assertFalse($saved);
        $this->assertNull(app(FlightPlanResultStore::class)->userRampFuel($owner, $key));
    }

    /**
     * Planned ramp 162,600 LB on a 420,000 LB zero-fuel weight: ramp weight 582,600 of 585,000,
     * takeoff 580,600 of 583,000 and landing 470,000 of 485,000 LB.
     */
    private function storeRelease(User $user): string
    {
        $parsed = $this->parsedFlightPlan(
            fuel: [
                'ramp' => ['amount' => 162600.0, 'unit' => 'lb'],
                'taxi' => ['amount' => 2000.0, 'unit' => 'lb'],
                'takeoff' => ['amount' => 160600.0, 'unit' => 'lb'],
            ],
            weightBalance: [
                'planned_zero_fuel_weight' => ['amount' => 420000, 'unit' => 'lb', 'status' => 'confirmed'],
                'planned_takeoff_gross_weight' => ['amount' => 580600, 'unit' => 'lb', 'status' => 'confirmed'],
                'planned_estimated_landing_weight' => ['amount' => 470000, 'unit' => 'lb', 'status' => 'confirmed'],
            ],
            crewMembers: [['name' => 'MORGAN A', 'role' => 'PIC', 'base' => null, 'employee_number' => '4387']],
        );
        $plan = app(BuildFlightPlanData::class)->handle($parsed, new AircraftWeightLimits(
            ramp: WeightQuantity::pounds(585000),
            takeoff: WeightQuantity::pounds(583000),
            landing: WeightQuantity::pounds(485000),
        ));

        return app(FlightPlanResultStore::class)->save($user, app(FlightPlanResultSerializer::class)->serialize($plan));
    }
}
