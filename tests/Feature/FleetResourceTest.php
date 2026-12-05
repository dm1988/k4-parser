<?php

namespace Tests\Feature;

use App\Filament\Resources\Fleets\Pages\CreateFleet;
use App\Filament\Resources\Fleets\Pages\EditFleet;
use App\Filament\Resources\Fleets\Pages\ListFleets;
use App\Filament\Resources\Fleets\RelationManagers\AircraftRelationManager;
use App\Models\Aircraft;
use App\Models\Fleet;
use App\Models\User;
use Database\Seeders\FleetSeeder;
use Filament\Actions\AssociateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DissociateAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class FleetResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_create_a_fleet_with_a_unique_bid_fleet_code(): void
    {
        $this->actingAs($this->makeAdminUser());
        Fleet::factory()->create(['code' => '747']);

        Livewire::test(CreateFleet::class)->fillForm(['code' => '777', 'name' => 'Boeing 777', 'is_active' => true])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateFleet::class)->fillForm(['code' => '747', 'name' => 'Duplicate'])->call('create')->assertHasFormErrors(['code' => 'unique']);
        Livewire::test(CreateFleet::class)->fillForm(['code' => 'b77', 'name' => 'Lowercase'])->call('create')->assertHasFormErrors(['code' => 'regex']);

        $this->assertSame(['747', '777'], Fleet::query()->orderBy('code')->pluck('code')->all());
    }

    public function test_admins_add_unassigned_aircraft_to_a_fleet_and_remove_them(): void
    {
        $this->actingAs($this->makeAdminUser());
        $fleet = Fleet::factory()->create(['code' => '777']);
        $aircraft = Aircraft::factory()->create(['tail_number' => 'N900XX']);

        $this->aircraft($fleet)->callAction(TestAction::make(AssociateAction::class)->table(), ['recordId' => $aircraft->id])->assertHasNoFormErrors();
        $this->assertSame($fleet->id, $aircraft->refresh()->fleet_id);

        $this->aircraft($fleet)->callAction(TestAction::make(DissociateAction::class)->table($aircraft));
        $this->assertNull($aircraft->refresh()->fleet_id);
    }

    public function test_a_fleet_in_use_cannot_be_deleted_and_only_admins_manage_fleets(): void
    {
        $this->actingAs($this->makeAdminUser());
        $used = Fleet::factory()->create();
        User::factory()->create(['fleet_id' => $used->id]);
        $unused = Fleet::factory()->create();

        Livewire::test(EditFleet::class, ['record' => $used->getKey()])->assertActionHidden(DeleteAction::class);
        Livewire::test(EditFleet::class, ['record' => $unused->getKey()])->callAction(DeleteAction::class);
        $this->assertModelMissing($unused);

        $this->actingAs(User::factory()->create());
        Livewire::test(ListFleets::class)->assertForbidden();
    }

    public function test_the_fleet_seeder_creates_the_bid_fleets_and_links_aircraft_by_model(): void
    {
        $freighter = Aircraft::factory()->create(['model' => '777-F']);
        $other = Aircraft::factory()->create(['model' => 'A330-300']);

        $this->seed(FleetSeeder::class);
        $this->seed(FleetSeeder::class);

        $this->assertSame(['747', '777'], Fleet::query()->orderBy('code')->pluck('code')->all());
        $this->assertSame('777', $freighter->refresh()->fleet?->code);
        $this->assertNull($other->refresh()->fleet_id);
    }

    private function aircraft(Fleet $fleet): Testable
    {
        return Livewire::test(AircraftRelationManager::class, ['ownerRecord' => $fleet, 'pageClass' => EditFleet::class]);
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
