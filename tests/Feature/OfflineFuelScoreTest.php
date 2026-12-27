<?php

namespace Tests\Feature;

use App\DTOs\WaypointData;
use App\Models\User;
use App\Services\FlightPlan\Extractor\FlightPlanTextExtractor;
use App\Services\FlightPlan\Extractor\WaypointExtractor;
use App\Services\FlightPlan\WaypointDataBuilder;
use App\Services\Infrastructure\FlightPlanResultStore;
use DOMDocument;
use DOMElement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class OfflineFuelScoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_preliminary_context_is_rendered_in_the_cacheable_page_without_leaking_evidence_into_calculator_state(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $result['flight_plan_data']['releaseStatus'] = [
            'status' => 'preliminary',
            'sourceWarning' => 'PRELIMINARY\nPRIVATE-MATCHED-EVIDENCE',
        ];
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $response = $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk()
            ->assertSeeText('Preliminary flight plan')
            ->assertSeeText('Payload estimated — Do not fuel aircraft')
            ->assertSeeText('Preliminary plan comparisons')
            ->assertSeeText('Starting FOB at takeoff')
            ->assertSeeText('Starting FOB is the actual fuel at takeoff')
            ->assertDontSee('PRIVATE-MATCHED-EVIDENCE')
            ->assertViewHas('calculator', function (array $calculator): bool {
                return $calculator['takeoffFuel'] === ['amount' => 150000.0, 'unit' => 'lb']
                    && ! array_key_exists('releaseStatus', $calculator)
                    && ! array_key_exists('sourceWarning', $calculator);
            })
            ->assertHeader('X-Offline-Fuel-Page', '1');

        $this->assertSame(1, substr_count($response->getContent(), 'Preliminary flight plan'));
    }

    public function test_owner_can_open_a_source_backed_calculator_page(): void
    {
        $owner = User::factory()->admin()->create();
        $key = app(FlightPlanResultStore::class)->save($owner, $this->flightPlanResult());

        $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk()
            ->assertSee('<title>Offline fuel calculator · CKS241 · '.config('app.name').'</title>', false)
            ->assertSeeText('CKS241')
            ->assertSeeText('Inputs are saved on this device for this flight and restored after switching apps, refreshing, or reopening the calculator.')
            ->assertSeeText('Once offline recovery is ready')
            ->assertSeeText('Preparing offline recovery')
            ->assertHeader('X-Offline-Fuel-Page', '1')
            ->assertHeader('X-Offline-Fuel-Owner', (string) $owner->getKey())
            ->assertHeader('X-Offline-Fuel-Key', $key)
            ->assertSeeText('Browser storage is unavailable.')
            ->assertSeeHtml('x-show="draftUnavailable"')
            ->assertSeeInOrder(['Reset inputs</button>', 'id="fuel-score-off-time"', 'id="fuel-score-starting-fob"'], escape: false)
            ->assertSeeHtml(':disabled="!hasInputs()"')
            ->assertSeeHtml('x-on:click="undoReset()" :hidden="!canUndoReset()"')
            ->assertSeeHtml('aria-describedby="fuel-score-off-time-error"')
            ->assertSeeHtml(':hidden="!offTimeReason()" x-text="offTimeReason()"')
            ->assertSeeHtml(':hidden="!startingFobWarning()" x-text="startingFobWarning()"')
            ->assertSeeHtml(':hidden="!actualFobWarning(waypoint)" x-text="actualFobWarning(waypoint)"')
            ->assertViewHas('draftScope', [
                'ownerId' => (string) $owner->getKey(),
                'flightPlanKey' => $key,
            ])
            ->assertSeeText('Off time (UTC, HHMM)')
            ->assertSeeHtml('<span>Starting FOB at takeoff (<span x-text="fuelUnit?.toUpperCase() ?? \'unit unavailable\'"></span>)</span>')
            ->assertSeeText('ATA (UTC, HHMM)')
            ->assertSeeText('ETA vs ATA')
            ->assertSeeHtml(':hidden="!hasValidAta(waypoint)"')
            ->assertSeeText('AFOB')
            ->assertSeeText('TBO (source, cumulative)')
            ->assertDontSeeText('Planned FOB (FRMG)')
            ->assertSeeText('85.5 = 85,500 LB')
            ->assertSeeText('Actual burn (ABO, cumulative)')
            ->assertSeeText('Cumulative burn vs TBO')
            ->assertSeeHtml('x-text="fobVarianceLabel(waypoint)"')
            ->assertSeeHtml('x-text="actualBurnLabel(waypoint)"')
            ->assertSeeHtml('x-text="burnVarianceLabel(waypoint)"')
            ->assertSeeText('Fuel on board')
            ->assertSeeText('Collapsed rows show planned FOB from the release; calc marks one worked out from takeoff fuel and TBO')
            ->assertSeeText('Each ETA is Off time plus the waypoint’s cumulative time. Entering an ATA only changes that waypoint’s comparison.')
            ->assertSeeText('Estimated fuel at destination')
            ->assertDontSeeText('Calculated FOB')
            ->assertSeeInOrder([
                '>Waypoint</th>',
                '>ETA</th>',
                '>T/TME</th>',
                '>Fuel on board<span class="sm:hidden"',
                '<span class="sr-only">Estimated fuel at destination</span></th>',
            ], escape: false)
            ->assertSeeHtml('class="px-2 py-2 text-right sm:px-3">ETA</th>')
            ->assertSeeHtml('class="px-2 py-2 text-right sm:px-3">T/TME</th>')
            ->assertDontSeeHtml('>ETA (UTC)</th>')
            ->assertSeeHtml('scope="row" class="whitespace-nowrap px-2 py-1 text-left align-middle font-normal sm:px-3"')
            ->assertSeeHtml(':aria-expanded="waypoint.expanded.toString()"')
            ->assertSeeHtml('<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"')
            ->assertSeeHtml('class="h-4 w-4 transition-transform" :class="waypoint.expanded ? \'rotate-90\' : \'\'"')
            ->assertSeeHtml('x-show="waypoint.expanded" x-cloak')
            ->assertSeeHtml('colspan="5"')
            ->assertSeeHtml('class="whitespace-nowrap px-2 py-1 text-right align-middle sm:px-3" x-text="plannedEta(waypoint)"')
            ->assertSeeHtml(':hidden="!etaBasisLabel(waypoint)"')
            ->assertSeeHtml(':hidden="isWaypointHidden(waypoint)"')
            ->assertSeeHtml('x-show="firCrossingCount() > 0"')
            ->assertSeeHtml(':hidden="!isPlannedFuelCalculated(waypoint)"')
            ->assertSeeHtml('x-text="durationValue(waypoint.cumulativeDurationMinutes)"')
            ->assertSeeHtml('x-text="durationUnit(waypoint.cumulativeDurationMinutes)"')
            ->assertSeeHtml('x-text="sourceFuelValue(plannedFuel(waypoint))"')
            ->assertSeeHtml('x-text="destinationValue(waypoint)"')
            ->assertSeeHtml('x-text="destinationUnit(waypoint)"')
            ->assertSeeHtml(':class="plannedFuel(waypoint)?.unit === fuelUnit ? \'max-sm:hidden\' : \'\'" x-text="sourceFuelUnit(plannedFuel(waypoint))"')
            ->assertSeeHtml(':class="isDestinationPending(waypoint) ? \'text-slate-400 dark:text-slate-600\' : \'\'"')
            ->assertSeeHtml(':hidden="!hasActualFob(waypoint)"')
            ->assertSeeHtml(':hidden="!destinationReason(waypoint)" x-text="destinationReason(waypoint)"')
            ->assertViewHas('calculator', function (array $calculator): bool {
                return $calculator['fuelUnit'] === 'lb'
                    && $calculator['takeoffFuel'] === ['amount' => 150000.0, 'unit' => 'lb']
                    && $calculator['estimatedLandingFuel'] === ['amount' => 30000.0, 'unit' => 'lb']
                    && $calculator['waypoints'][0]['coordinate'] === 'N01 02.3 E004 05.6'
                    && $calculator['waypoints'][0]['tbo'] === '0011'
                    && $calculator['waypoints'][0]['remainingFuel'] === ['amount' => 120000.0, 'unit' => 'lb'];
            });
    }

    public function test_calculator_fields_have_unique_identifiers_and_associated_labels(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $result['flight_plan_data']['waypoints'] = array_fill(0, 50, $result['flight_plan_data']['waypoints'][0]);
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $response = $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk();

        $document = new DOMDocument;
        $this->assertTrue($document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING));
        $inputs = $document->getElementsByTagName('input');
        $this->assertCount(4, $inputs);
        $identifiers = [];
        $names = [];

        foreach ($inputs as $input) {
            $isWaypointInput = $input->hasAttribute(':id');
            $identifier = $input->getAttribute($isWaypointInput ? ':id' : 'id');
            $name = $input->getAttribute($isWaypointInput ? ':name' : 'name');
            $this->assertNotEmpty($identifier);
            $this->assertNotEmpty($name);
            $this->assertInstanceOf(DOMElement::class, $input->parentNode);
            $this->assertSame('label', $input->parentNode->tagName);
            $this->assertSame($identifier, $input->parentNode->getAttribute($isWaypointInput ? ':for' : 'for'));

            if ($isWaypointInput) {
                $this->assertStringContainsString('${index}', $identifier);
                $this->assertStringContainsString('${index}', $name);
            }

            foreach ($isWaypointInput ? array_keys($result['flight_plan_data']['waypoints']) : [0] as $index) {
                $identifiers[] = trim(str_replace('${index}', (string) $index, $identifier), '`');
                $names[] = trim(str_replace('${index}', (string) $index, $name), '`');
            }
        }

        $this->assertCount(102, $identifiers);
        $this->assertSame($identifiers, array_values(array_unique($identifiers)));
        $this->assertSame($names, array_values(array_unique($names)));
    }

    public function test_calculator_uses_display_labels_without_changing_source_waypoint_identity(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $result['flight_plan_data']['waypoints'][0]['identifier'] = '50N095';
        $result['flight_plan_data']['waypoints'][0]['coordinate'] = 'N50 00.0 W095 00.0';
        $result['flight_plan_data']['waypoints'][0]['displayLabel'] = 'N50W095';
        $result['flight_plan_data']['waypoints'][0]['kind'] = 'fix';
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk()
            ->assertSeeHtml('x-text="waypoint.displayLabel"')
            ->assertSeeHtml('for ${waypoint.displayLabel}')
            ->assertViewHas('calculator', function (array $calculator): bool {
                return $calculator['waypoints'][0]['identifier'] === '50N095'
                    && $calculator['waypoints'][0]['displayLabel'] === 'N50W095'
                    && $calculator['waypoints'][0]['coordinate'] === 'N50 00.0 W095 00.0'
                    && $calculator['waypoints'][0]['kind'] === 'fix';
            });
    }

    public function test_calculator_includes_extracted_toc_and_tod_in_release_order(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $source = file_get_contents(base_path('tests/Fixtures/FlightPlan/waypoints/cks024201rjgg-computed.txt'));
        $this->assertIsString($source);
        $extracted = app(WaypointExtractor::class)->extract($source);
        $waypoints = app(WaypointDataBuilder::class)->fromExtracted($extracted['data'], $result['flight_plan_data']['fuelPlan']);
        $result['flight_plan_data']['waypoints'] = array_map(static fn (WaypointData $waypoint): array => $waypoint->toArray(), $waypoints);
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk()
            ->assertSeeHtml('x-text="plannedEta(waypoint)"')
            ->assertViewHas('calculator', function (array $calculator): bool {
                $identifiers = array_column($calculator['waypoints'], 'identifier');

                return count($calculator['waypoints']) === 49
                    && array_slice($identifiers, 6, 3) === ['ESPAN', 'TOC', 'KEC']
                    && array_slice($identifiers, 39, 3) === ['-VHHK', 'TOD', 'MAGOG']
                    && $calculator['waypoints'][7]['displayLabel'] === 'TOC'
                    && $calculator['waypoints'][7]['kind'] === 'toc'
                    && $calculator['waypoints'][7]['coordinate'] === null
                    && $calculator['waypoints'][7]['cumulativeDurationMinutes'] === 15
                    && $calculator['waypoints'][7]['remainingFuel'] === ['amount' => 80100.0, 'unit' => 'lb']
                    && $calculator['waypoints'][7]['tbo'] === '0103'
                    && $calculator['waypoints'][40]['displayLabel'] === 'TOD'
                    && $calculator['waypoints'][40]['kind'] === 'tod'
                    && $calculator['waypoints'][40]['coordinate'] === null
                    && $calculator['waypoints'][40]['cumulativeDurationMinutes'] === 174
                    && $calculator['waypoints'][40]['remainingFuel'] === ['amount' => 40000.0, 'unit' => 'lb']
                    && $calculator['waypoints'][40]['tbo'] === '0505';
            });
    }

    public function test_calculator_excludes_the_alternate_route_when_primary_headers_span_pages(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $source = file_get_contents(base_path('tests/Fixtures/FlightPlan/waypoints/primary-header-page-break.txt'));
        $this->assertIsString($source);
        $extracted = app(WaypointExtractor::class)->extract($source);
        $waypoints = app(WaypointDataBuilder::class)->fromExtracted($extracted['data'], $result['flight_plan_data']['fuelPlan']);
        $result['flight_plan_data']['waypoints'] = array_map(static fn (WaypointData $waypoint): array => $waypoint->toArray(), $waypoints);
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $response = $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk();

        $calculator = $response->viewData('calculator');
        $this->assertSame(['35464N', 'ARIES', 'TOC', 'VHHH'], array_column($calculator['waypoints'], 'identifier'));
        $this->assertSame(252, $calculator['waypoints'][3]['cumulativeDurationMinutes']);
        $this->assertSame(['amount' => 19800.0, 'unit' => 'lb'], $calculator['waypoints'][3]['remainingFuel']);
        $response->assertDontSee('22178N')->assertDontSee('VMMC');
    }

    public function test_supplied_rjaa_pdf_keeps_the_primary_route_in_the_calculator(): void
    {
        $path = storage_path('app/private/flight_releases/CKS024231RJAA.pdf');

        if (! is_file($path)) {
            $this->markTestSkipped('The private flight-release fixture is not available.');
        }

        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $source = app(FlightPlanTextExtractor::class)->extract($path);
        $extracted = app(WaypointExtractor::class)->extract($source);
        $waypoints = app(WaypointDataBuilder::class)->fromExtracted($extracted['data'], $result['flight_plan_data']['fuelPlan']);
        $result['flight_plan_data']['waypoints'] = array_map(static fn (WaypointData $waypoint): array => $waypoint->toArray(), $waypoints);
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $response = $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk();

        $calculator = $response->viewData('calculator');
        $identifiers = array_column($calculator['waypoints'], 'identifier');
        $this->assertSame(['35464N', 'ARIES', 'A4L11'], array_slice($identifiers, 0, 3));
        $this->assertSame(['LIMES', 'VHHH'], array_slice($identifiers, -2));
        $this->assertNotContains('22178N', $identifiers);
        $this->assertNotContains('HH411', $identifiers);
        $this->assertNotContains('VMMC', $identifiers);
        $this->assertStringNotContainsString('VMMC', $extracted['source_fragments']['computed_flight_plan_waypoints']);
        $destination = $calculator['waypoints'][array_key_last($calculator['waypoints'])];
        $this->assertSame(252, $destination['cumulativeDurationMinutes']);
        $this->assertSame(['amount' => 19800.0, 'unit' => 'lb'], $destination['remainingFuel']);
    }

    public function test_result_access_is_scoped_to_the_authenticated_verified_owner(): void
    {
        $owner = User::factory()->admin()->create();
        $key = app(FlightPlanResultStore::class)->save($owner, $this->flightPlanResult());
        $url = route('flight-release.fuel-score', ['flightPlanKey' => $key]);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->admin()->create())
            ->get($url)->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertNotFound();
        $this->actingAs($owner)->get(route('flight-release.fuel-score', ['flightPlanKey' => 'not-a-key']))->assertNotFound();
    }

    public function test_unavailable_fuel_fields_are_passed_as_missing_without_inventing_zero(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $result['flight_plan_data']['fuelPlan'] = null;
        $result['flight_plan_data']['waypoints'][0]['remainingFuel'] = null;
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk()
            ->assertViewHas('calculator', function (array $calculator): bool {
                return $calculator['fuelUnit'] === null
                    && $calculator['takeoffFuel'] === null
                    && $calculator['estimatedLandingFuel'] === null
                    && $calculator['waypoints'][0]['remainingFuel'] === null;
            });
    }

    public function test_starting_fob_is_prefilled_from_the_pilots_ramp_fuel_minus_taxi_fuel(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $result['flight_plan_data']['fuelPlan']['ramp'] = ['amount' => 152000.0, 'unit' => 'lb'];
        $result['flight_plan_data']['fuelPlan']['taxi'] = ['amount' => 2000.0, 'unit' => 'lb'];
        $store = app(FlightPlanResultStore::class);
        $key = $store->save($owner, $result);
        $store->saveUserRampFuel($owner, $key, 155500);

        $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk()
            ->assertSeeText('Prefilled from your 155,500 LB ramp fuel minus 2,000 LB taxi fuel.')
            ->assertViewHas('calculator', fn (array $calculator): bool => $calculator['startingFobPrefill'] === '153500'
                && $calculator['takeoffFuel'] === ['amount' => 150000.0, 'unit' => 'lb']);
    }

    public function test_starting_fob_is_not_prefilled_without_a_pilot_ramp_fuel(): void
    {
        $owner = User::factory()->admin()->create();
        $result = $this->flightPlanResult();
        $result['flight_plan_data']['fuelPlan']['ramp'] = ['amount' => 152000.0, 'unit' => 'lb'];
        $result['flight_plan_data']['fuelPlan']['taxi'] = ['amount' => 2000.0, 'unit' => 'lb'];
        $key = app(FlightPlanResultStore::class)->save($owner, $result);

        $this->actingAs($owner)
            ->get(route('flight-release.fuel-score', ['flightPlanKey' => $key]))
            ->assertOk()
            ->assertDontSeeText('Prefilled from your')
            ->assertViewHas('calculator', fn (array $calculator): bool => $calculator['startingFobPrefill'] === null);
    }

    public function test_route_enforces_the_flight_release_feature_and_entitlement(): void
    {
        $owner = User::factory()->admin()->create();
        $key = app(FlightPlanResultStore::class)->save($owner, $this->flightPlanResult());
        $url = route('flight-release.fuel-score', ['flightPlanKey' => $key]);

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        Config::set('features.flight_release.enabled', false);
        $this->actingAs($owner)->get($url)->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function flightPlanResult(): array
    {
        return ['flight_plan_data' => [
            'identity' => ['flightNumber' => 'CKS241', 'flightDate' => '2026-05-25'],
            'schedule' => [],
            'route' => ['departure' => 'PANC', 'destination' => 'KMIA'],
            'fuelPlan' => [
                'takeoff' => ['amount' => 150000.0, 'unit' => 'lb'],
                'estimatedLanding' => ['amount' => 30000.0, 'unit' => 'lb'],
            ],
            'waypoints' => [[
                'identifier' => 'FIX01',
                'tbo' => '0011',
                'coordinate' => 'N01 02.3 E004 05.6',
                'legDurationMinutes' => 5,
                'cumulativeDurationMinutes' => 11,
                'remainingFuel' => ['amount' => 120000.0, 'unit' => 'lb'],
            ]],
        ]];
    }
}
