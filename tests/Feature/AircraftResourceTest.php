<?php

namespace Tests\Feature;

use App\Filament\Resources\Aircraft\Pages\CreateAircraft;
use App\Filament\Resources\Aircraft\Pages\EditAircraft;
use App\Filament\Resources\Aircraft\Pages\ListAircraft;
use App\Models\Aircraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AircraftResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_can_search_aircraft_in_the_resource_table(): void
    {
        $this->actingAs($this->makeAdminUser());

        $firstAircraft = Aircraft::factory()->create([
            'tail_number' => 'N770CK',
            'max_ramp_weight' => 872000,
            'max_zero_fuel_weight' => 610000,
            'max_takeoff_weight' => 870000,
            'max_landing_weight' => 652000,
            'minimum_flight_weight' => 352293,
            'reserve_fuel_additive_lb' => 8000,
        ]);
        $secondAircraft = Aircraft::factory()->create([
            'tail_number' => 'N771CK',
        ]);

        Livewire::test(ListAircraft::class)
            ->assertCanSeeTableRecords([$firstAircraft, $secondAircraft])
            ->assertSee([
                '872,000 lb',
                '610,000 lb',
                '870,000 lb',
                '652,000 lb',
                '352,293 lb',
                '8,000 lb',
            ])
            ->searchTable('N770CK')
            ->assertCanSeeTableRecords([$firstAircraft])
            ->assertCanNotSeeTableRecords([$secondAircraft]);
    }

    public function test_admins_can_create_aircraft_from_the_resource_form(): void
    {
        $this->actingAs($this->makeAdminUser());

        Livewire::test(CreateAircraft::class)
            ->fillForm([
                'tail_number' => 'N999CK',
                'manufacturer' => 'Boeing',
                'type' => 'Boeing 777-F',
                'model' => '777-F',
                'is_active' => true,
                'airline' => 'Kalitta Air, LLC',
                'max_ramp_weight' => 872000,
                'max_zero_fuel_weight' => 610000,
                'max_takeoff_weight' => 870000,
                'max_landing_weight' => 652000,
                'minimum_flight_weight' => 352293,
                'reserve_fuel_additive_lb' => 8000,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('aircraft', [
            'tail_number' => 'N999CK',
            'manufacturer' => 'Boeing',
            'model' => '777-F',
            'is_active' => true,
            'max_ramp_weight' => 872000,
            'max_zero_fuel_weight' => 610000,
            'max_takeoff_weight' => 870000,
            'max_landing_weight' => 652000,
            'minimum_flight_weight' => 352293,
            'reserve_fuel_additive_lb' => 8000,
        ]);
    }

    public function test_admins_can_edit_aircraft_from_the_resource_form(): void
    {
        $this->actingAs($this->makeAdminUser());

        $aircraft = Aircraft::factory()->create([
            'tail_number' => 'N770CK',
            'model' => '777-F',
        ]);

        Livewire::test(EditAircraft::class, ['record' => $aircraft->getKey()])
            ->fillForm([
                'tail_number' => 'N770CK',
                'manufacturer' => 'Boeing',
                'type' => 'Boeing 777-300ERSF',
                'model' => '777-300ERSF',
                'is_active' => true,
                'airline' => 'Kalitta Air, LLC',
                'max_ramp_weight' => 877000,
                'max_zero_fuel_weight' => 635000,
                'max_takeoff_weight' => 875000,
                'max_landing_weight' => 666000,
                'minimum_flight_weight' => 353313,
                'reserve_fuel_additive_lb' => 9000,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('aircraft', [
            'id' => $aircraft->getKey(),
            'type' => 'Boeing 777-300ERSF',
            'model' => '777-300ERSF',
            'max_ramp_weight' => 877000,
            'max_zero_fuel_weight' => 635000,
            'max_takeoff_weight' => 875000,
            'max_landing_weight' => 666000,
            'minimum_flight_weight' => 353313,
            'reserve_fuel_additive_lb' => 9000,
        ]);
    }

    public function test_aircraft_weight_fields_reject_negative_values(): void
    {
        $this->actingAs($this->makeAdminUser());

        Livewire::test(CreateAircraft::class)
            ->fillForm([
                'tail_number' => 'N999CK',
                'is_active' => true,
                'max_ramp_weight' => -1,
                'max_zero_fuel_weight' => -1,
                'max_takeoff_weight' => -1,
                'max_landing_weight' => -1,
                'minimum_flight_weight' => -1,
                'reserve_fuel_additive_lb' => -1,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'max_ramp_weight' => 'min',
                'max_zero_fuel_weight' => 'min',
                'max_takeoff_weight' => 'min',
                'max_landing_weight' => 'min',
                'minimum_flight_weight' => 'min',
                'reserve_fuel_additive_lb' => 'min',
            ]);
    }

    public function test_aircraft_form_requires_a_tail_number_and_active_state(): void
    {
        $this->actingAs($this->makeAdminUser());

        Livewire::test(CreateAircraft::class)
            ->fillForm([
                'tail_number' => null,
                'is_active' => null,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'tail_number' => 'required',
                'is_active' => 'required',
            ]);
    }

    public function test_non_admin_users_can_not_access_aircraft_resource_pages(): void
    {
        $aircraft = Aircraft::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->get('/admin/aircraft')->assertForbidden();
        $this->get('/admin/aircraft/create')->assertForbidden();
        $this->get("/admin/aircraft/{$aircraft->getKey()}/edit")->assertForbidden();
    }

    public function test_admins_can_delete_aircraft_from_resource_actions(): void
    {
        $this->actingAs($this->makeAdminUser());
        $aircraft = Aircraft::factory()->create(['tail_number' => 'N900CK']);

        Livewire::test(EditAircraft::class, ['record' => $aircraft->getKey()])
            ->assertActionVisible('delete')
            ->callAction('delete')
            ->assertRedirect();

        $this->assertModelMissing($aircraft);

        $aircraftToDelete = Aircraft::factory()->count(2)->sequence(
            ['tail_number' => 'N901CK'],
            ['tail_number' => 'N902CK'],
        )->create();

        Livewire::test(ListAircraft::class)
            ->assertTableBulkActionVisible('delete')
            ->callTableBulkAction('delete', $aircraftToDelete);

        foreach ($aircraftToDelete as $deletedAircraft) {
            $this->assertModelMissing($deletedAircraft);
        }
    }

    public function test_non_admin_users_are_not_authorized_to_delete_aircraft(): void
    {
        $user = User::factory()->create();
        $aircraft = Aircraft::factory()->create();

        $this->assertFalse($user->can('delete', $aircraft));
        $this->assertFalse($user->can('deleteAny', Aircraft::class));
    }

    private function makeAdminUser(): User
    {
        $user = User::factory()->create();

        $user->forceFill([
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        return $user->refresh();
    }
}
