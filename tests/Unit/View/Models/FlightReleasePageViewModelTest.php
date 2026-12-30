<?php

namespace Tests\Unit\View\Models;

use App\Actions\FlightPlan\BuildFlightPlanPageData;
use App\Enums\FlightPlanTask;
use App\Enums\FlightPlanTaskAvailability;
use App\Enums\MaintenanceListingStatus;
use App\Enums\OperationsSpecification;
use App\Enums\RouteTokenType;
use App\Enums\TaskTone;
use App\View\Models\FlightRelease\WeightBalanceFieldViewModel;
use App\View\Models\FlightReleasePageViewModel;
use App\View\Models\FlightReleasePageViewModelFactory;
use App\View\Presenters\FlightRelease\FuelPresenter;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FlightReleasePageViewModelTest extends TestCase
{
    #[Test]
    public function it_returns_empty_display_values_without_page_data(): void
    {
        $viewModel = app(FlightReleasePageViewModelFactory::class)->make(null);

        $this->assertFalse($viewModel->hasFlightPlan());
        $this->assertSame('', $viewModel->departure());
        $this->assertSame('', $viewModel->destination());
        $this->assertNull($viewModel->alternate());
        $this->assertSame('', $viewModel->filedInitialAltitude());
        $this->assertSame('', $viewModel->fmsInitialAltitude());
        $this->assertSame('', $viewModel->duration());
        $this->assertSame('', $viewModel->route());
        $this->assertSame([], $viewModel->taskAvailability());
        $this->assertNull($viewModel->flightNumber());
        $this->assertSame('', $viewModel->stickyFlightSummary());
        $this->assertSame('Weather', $viewModel->pageTitle(FlightPlanTask::Weather));
        $this->assertNull($viewModel->flightDate());
        $this->assertNull($viewModel->envelopeDate());
        $this->assertSame(OperationsSpecification::Unknown, $viewModel->operationsSpecification());
        $this->assertNull($viewModel->b44BadgeLabel());
        $this->assertNull($viewModel->aircraftType());
        $this->assertNull($viewModel->tailNumber());
        $this->assertNull($viewModel->tripNumber());
        $this->assertNull($viewModel->recallNumber());
        $this->assertNull($viewModel->etdUtc());
        $this->assertNull($viewModel->etaUtc());
        $this->assertNull($viewModel->releaseRevision());
        $this->assertNull($viewModel->overviewEtdUtc());
        $this->assertNull($viewModel->overviewEtaUtc());
        $this->assertNull($viewModel->overviewInitialAltitude());
        $this->assertNull($viewModel->overviewRouteDistance());
        $this->assertNull($viewModel->overviewRampFuel());
        $this->assertNull($viewModel->overviewSlotSummary());
        $this->assertFalse($viewModel->hasSlotTimes());
        $this->assertNull($viewModel->overviewEtopsSummary());
        $this->assertNull($viewModel->overviewEtpCount());
        $this->assertNull($viewModel->overviewEtopsTime());
        $this->assertNull($viewModel->fmsDistanceToDestination());
        $this->assertNull($viewModel->fmsAlternateBurn());
        $this->assertNull($viewModel->fmsReserveFuel());
        $this->assertSame([], $viewModel->fmsFields());
        $this->assertSame([
            ['label' => 'Ramp', 'value' => null, 'unit' => null, 'userValue' => null],
            ['label' => 'Taxi', 'value' => null, 'unit' => null, 'userValue' => null],
            ['label' => 'Takeoff', 'value' => null, 'unit' => null, 'userValue' => null],
            ['label' => 'Trip', 'value' => null, 'unit' => null, 'userValue' => null],
            ['label' => 'Alternate', 'value' => null, 'unit' => null, 'userValue' => null],
            ['label' => 'Release reserve', 'value' => null, 'unit' => null, 'userValue' => null],
            ['label' => 'Estimated landing', 'value' => null, 'unit' => null, 'userValue' => null],
        ], $viewModel->fuelScoreFields());
        $this->assertSame([], $viewModel->fuelScoreWaypoints());
        $this->assertSame('Not confirmed', $viewModel->maintenanceEtopsLabel());
        $this->assertNull($viewModel->maintenanceDate());
        $this->assertNull($viewModel->maintenanceRampFuel());
        $this->assertSame('Estimated ramp fuel', $viewModel->maintenanceRampFuelLabel());
        $this->assertSame('0 source-listed items', $viewModel->maintenanceItemCountLabel());
        $this->assertNull($viewModel->maintenanceTypeSummary());
        $this->assertNull($viewModel->maintenanceStatusSummary());
        $this->assertSame([], $viewModel->maintenanceItems());
        $this->assertSame([], $viewModel->crewMembers());
        $this->assertNull($viewModel->flightInitEtdUtc());
        $this->assertNull($viewModel->flightInitRampFuel());
        $this->assertNull($viewModel->flightInitAcarsDate());
        $this->assertNull($viewModel->flightInitAlternateAirport());
        $this->assertNull($viewModel->flightInitDuration());
        $this->assertSame([], $viewModel->flightInitCrewMembers());
        $this->assertSame('Confirmed release section', $viewModel->tlrSourceLabel());
        $this->assertNull($viewModel->tlrPlannedTakeoffWeight());
        $this->assertSame([], $viewModel->tlrWarnings());
    }

    #[Test]
    public function it_exposes_the_b44_badge_label_only_for_confirmed_b44_releases(): void
    {
        $b44Payload = $this->resultPayload();
        $b44Payload['flight_plan_data']['releaseAuthorization'] = ['operationsSpecification' => 'b44'];
        $b44ViewModel = $this->viewModel($b44Payload);

        $this->assertSame(OperationsSpecification::B44, $b44ViewModel->operationsSpecification());
        $this->assertSame('B44', $b44ViewModel->b44BadgeLabel());

        $b43Payload = $this->resultPayload();
        $b43Payload['flight_plan_data']['releaseAuthorization'] = ['operationsSpecification' => 'b43'];
        $b43ViewModel = $this->viewModel($b43Payload);

        $this->assertSame(OperationsSpecification::B43, $b43ViewModel->operationsSpecification());
        $this->assertNull($b43ViewModel->b44BadgeLabel());

        $unknownViewModel = $this->viewModel($this->resultPayload());

        $this->assertSame(OperationsSpecification::Unknown, $unknownViewModel->operationsSpecification());
        $this->assertNull($unknownViewModel->b44BadgeLabel());
    }

    #[Test]
    public function it_builds_route_and_airport_display_values_from_typed_page_data(): void
    {
        $viewModel = $this->viewModel($this->resultPayload());

        $this->assertTrue($viewModel->hasFlightPlan());
        $this->assertSame('PANC', $viewModel->departure());
        $this->assertSame('KMIA', $viewModel->destination());
        $this->assertSame('KRSW', $viewModel->alternate());
        $this->assertSame('KRSW', $viewModel->alternateLabel());
        $this->assertSame('Ted Stevens Anchorage International Airport', $viewModel->departureAirport()['name']);
        $this->assertSame('Anchorage, Alaska, United States', $viewModel->departureAirport()['location']);
        $this->assertSame('ANC', $viewModel->departureAirport()['iata']);
        $this->assertSame('PANC', $viewModel->departureAirport()['icao']);
        $this->assertSame('FL330', $viewModel->filedInitialAltitude());
        $this->assertSame('FL290', $viewModel->fmsInitialAltitude());
        $this->assertSame('07h12m', $viewModel->duration());
        $this->assertSame('DCT TEST', $viewModel->route());
        $this->assertSame('25R', $viewModel->departureRunway());
        $this->assertSame('SUMMR2', $viewModel->departureSid());
        $this->assertTrue($viewModel->hasPlannedRunways());
    }

    #[Test]
    public function it_formats_flight_levels_and_altitudes_for_feet_and_meters(): void
    {
        $cases = [
            [27000, 'feet', true, 'FL270'],
            [8900, 'meters', true, 'FL089M'],
            [27000, 'feet', false, '27,000 ft'],
            [8900, 'meters', false, '8,900 m'],
        ];

        foreach ($cases as [$value, $unit, $isFlightLevel, $expected]) {
            $payload = $this->resultPayload();
            $payload['flight_plan_data']['flightInit']['filedInitialAltitude'] = [
                'value' => $value,
                'unit' => $unit,
                'isFlightLevel' => $isFlightLevel,
            ];

            $this->assertSame($expected, $this->viewModel($payload)->filedInitialAltitude());
        }
    }

    #[Test]
    public function it_builds_source_backed_fms_fields_with_explicit_units(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['identity']['recallNumber'] = '62930';
        $payload['flight_plan_data']['route']['distanceNauticalMiles'] = 5549;
        $payload['flight_plan_data']['fuelPlan'] = [
            'costIndex' => 200,
            'ramp' => null,
            'taxi' => null,
            'takeoff' => null,
            'trip' => null,
            'contingency' => null,
            'alternate' => ['amount' => 5600.0, 'unit' => 'lb'],
            'finalReserve' => null,
            'estimatedLanding' => null,
            'reserveAdditive' => ['amount' => 8000.0, 'unit' => 'lb'],
            'fmsReserve' => ['amount' => 13600.0, 'unit' => 'lb'],
            'fmsReserveUnavailableReason' => null,
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertSame('62930', $viewModel->recallNumber());
        $this->assertSame('5,549 NM', $viewModel->fmsDistanceToDestination());
        $this->assertSame('5.6 k lbs', $viewModel->fmsAlternateBurn());
        $this->assertSame('13.6 k lbs', $viewModel->fmsReserveFuel());
        $this->assertSame([
            ['label' => 'AC Type', 'value' => 'B777-200F'],
            ['label' => 'Flight Number', 'value' => 'CKS241'],
            ['label' => 'Recall Number', 'value' => '62930'],
            ['label' => 'Alternate', 'value' => 'KRSW'],
            ['label' => 'Distance to Destination', 'value' => '5,549 NM'],
            ['label' => 'Alternate airport burn', 'value' => '5.6 k lbs'],
            ['label' => 'FMS reserve fuel', 'value' => '13.6 k lbs', 'emptyText' => 'Unavailable for this saved release'],
            ['label' => 'FMS initial altitude', 'value' => 'FL290'],
            ['label' => 'Cost Index', 'value' => '200'],
        ], $viewModel->fmsFields());
    }

    #[Test]
    public function it_hides_a_non_five_digit_recall_number_from_fms_presentation(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['identity']['recallNumber'] = '5678';

        $viewModel = $this->viewModel($payload);

        $this->assertNull($viewModel->recallNumber());
        $this->assertNull($viewModel->fmsFields()[2]['value']);
    }

    #[Test]
    public function it_builds_the_complete_fuel_summary_without_losing_zero_values(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['fuelPlan'] = [
            'ramp' => ['amount' => 216800.0, 'unit' => 'lb'],
            'taxi' => ['amount' => 2000.0, 'unit' => 'lb'],
            'takeoff' => ['amount' => 214829.0, 'unit' => 'lb'],
            'trip' => ['amount' => 195116.0, 'unit' => 'lb'],
            'alternate' => ['amount' => 5600.0, 'unit' => 'lb'],
            'finalReserve' => ['amount' => 6900.0, 'unit' => 'lb'],
            'estimatedLanding' => ['amount' => 19713.0, 'unit' => 'lb'],
        ];

        $this->assertSame([
            ['label' => 'Ramp', 'value' => '216.8', 'unit' => 'k lbs', 'userValue' => null],
            ['label' => 'Taxi', 'value' => '2.0', 'unit' => 'k lbs', 'userValue' => null],
            ['label' => 'Takeoff', 'value' => '214.8', 'unit' => 'k lbs', 'userValue' => null],
            ['label' => 'Trip', 'value' => '195.1', 'unit' => 'k lbs', 'userValue' => null],
            ['label' => 'Alternate', 'value' => '5.6', 'unit' => 'k lbs', 'userValue' => null],
            ['label' => 'Release reserve', 'value' => '6.9', 'unit' => 'k lbs', 'userValue' => null],
            ['label' => 'Estimated landing', 'value' => '19.7', 'unit' => 'k lbs', 'userValue' => null],
        ], $this->viewModel($payload)->fuelScoreFields());
    }

    #[Test]
    public function it_scales_and_rounds_overview_ramp_fuel_in_pounds(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['fuelPlan']['ramp'] = ['amount' => 125400.0, 'unit' => 'lb'];

        $this->assertSame([
            'value' => '125.4',
            'unit' => 'k lbs',
            'accessibleLabel' => 'Ramp fuel: 125,400 pounds',
            'taxiLabel' => null,
        ], $this->viewModel($payload)->overviewRampFuel());

        $payload['flight_plan_data']['fuelPlan']['ramp']['amount'] = 125460.0;

        $this->assertSame('125.5', $this->viewModel($payload)->overviewRampFuel()['value']);
    }

    #[Test]
    public function it_uses_known_taxi_fuel_as_the_overview_supporting_line(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['fuelPlan']['ramp'] = ['amount' => 125400.0, 'unit' => 'lb'];
        $payload['flight_plan_data']['fuelPlan']['taxi'] = ['amount' => 2000.0, 'unit' => 'lb'];

        $this->assertSame('2.0k lbs taxi fuel', $this->viewModel($payload)->overviewRampFuel()['taxiLabel']);

        $payload['flight_plan_data']['fuelPlan']['taxi'] = ['amount' => 0.0, 'unit' => 'kg'];

        $this->assertSame('0 kg taxi fuel', $this->viewModel($payload)->overviewRampFuel()['taxiLabel']);
    }

    #[Test]
    public function it_keeps_kilogram_fuel_quantities_in_their_source_unit(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['fuelPlan'] = [
            'ramp' => ['amount' => 98300.0, 'unit' => 'kg'],
            'taxi' => null,
            'takeoff' => null,
            'trip' => null,
            'contingency' => null,
            'alternate' => null,
            'finalReserve' => null,
            'estimatedLanding' => null,
        ];

        $fields = $this->viewModel($payload)->fuelScoreFields();

        $this->assertSame([
            'value' => '98,300',
            'unit' => 'kg',
            'accessibleLabel' => 'Ramp fuel: 98,300 kilograms',
            'taxiLabel' => null,
        ], $this->viewModel($payload)->overviewRampFuel());
        $this->assertSame('98,300', $fields[0]['value']);
        $this->assertSame('KG', $fields[0]['unit']);
        $this->assertNull($fields[1]['value']);
    }

    #[Test]
    public function it_presents_sanitized_waypoints_in_source_order_without_losing_duplicates_or_zero_fuel(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['waypoints'] = [[
            'identifier' => 'FIX01',
            'coordinate' => 'N01 02.3 E004 05.6',
            'legDurationMinutes' => 5,
            'cumulativeDurationMinutes' => 11,
            'remainingFuel' => ['amount' => 147700.0, 'unit' => 'lb'],
        ], [
            'identifier' => 'FIX01',
            'coordinate' => 'N02 03.4 E005 06.7',
            'legDurationMinutes' => null,
            'cumulativeDurationMinutes' => null,
            'remainingFuel' => null,
        ]];

        $this->assertSame([
            [
                'identifier' => 'FIX01',
                'displayLabel' => 'FIX01',
                'kind' => 'fix',
                'isEtopsBoundary' => false,
                'legDurationMinutes' => 5,
                'cumulativeDurationMinutes' => 11,
                'remainingFuel' => '147.7 k lbs',
                'remainingFuelCalculated' => false,
            ],
            [
                'identifier' => 'FIX01',
                'displayLabel' => 'FIX01',
                'kind' => 'fix',
                'isEtopsBoundary' => false,
                'legDurationMinutes' => null,
                'cumulativeDurationMinutes' => null,
                'remainingFuel' => null,
                'remainingFuelCalculated' => false,
            ],
        ], $this->viewModel($payload)->fuelScoreWaypoints());
    }

    #[Test]
    public function it_renders_source_backed_waypoint_labels_in_the_regular_fuel_score(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['waypoints'] = [[
            'identifier' => '50N095',
            'coordinate' => 'N50 00.0 W095 00.0',
            'displayLabel' => 'N50W095',
            'kind' => 'fix',
            'legDurationMinutes' => 28,
            'cumulativeDurationMinutes' => 103,
            'remainingFuel' => ['amount' => 227100.0, 'unit' => 'lb'],
        ], [
            'identifier' => '-CZEG',
            'coordinate' => 'N56 54.1 W105 00.3',
            'displayLabel' => 'CZEG (FIR)',
            'kind' => 'fir',
            'legDurationMinutes' => null,
            'cumulativeDurationMinutes' => 173,
            'remainingFuel' => null,
        ]];
        $model = $this->viewModel($payload);
        $html = Blade::render('<x-flight-release.fuel-score :model="$model" />', ['model' => $model]);

        $this->assertSame(['50N095', '-CZEG'], array_column($model->fuelScoreWaypoints(), 'identifier'));
        $this->assertStringContainsString('>N50W095</th>', $html);
        $this->assertStringContainsString('>CZEG (FIR)</th>', $html);
        $this->assertStringNotContainsString('>-CZEG</th>', $html);
    }

    #[Test]
    public function it_labels_etops_entry_and_exit_rows_in_briefs_saved_before_the_labels_existed(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['waypoints'] = [
            ['identifier' => 'POXED', 'coordinate' => 'N42 00.0 E150 00.0', 'displayLabel' => 'POXED', 'kind' => 'fix'],
            ['identifier' => 'EENT', 'coordinate' => 'N43 17.7 E152 01.1', 'displayLabel' => 'EENT', 'kind' => 'fix'],
            ['identifier' => 'EEXP', 'coordinate' => 'N56 48.1 W175 58.2', 'displayLabel' => 'EEXP', 'kind' => 'fix'],
        ];
        $model = $this->viewModel($payload);
        $calculator = (new FuelPresenter(app(BuildFlightPlanPageData::class)->handle($payload)))->calculatorData();
        $html = Blade::render('<x-flight-release.fuel-score :model="$model" />', ['model' => $model]);

        foreach ([$model->fuelScoreWaypoints(), $calculator['waypoints']] as $waypoints) {
            $this->assertSame(['POXED', 'EENT', 'EEXP'], array_column($waypoints, 'identifier'));
            $this->assertSame(['POXED', 'ETOPS entry', 'ETOPS exit'], array_column($waypoints, 'displayLabel'));
            $this->assertSame([false, true, true], array_column($waypoints, 'isEtopsBoundary'));
        }

        $this->assertMatchesRegularExpression('/<th[^>]*>\s*ETOPS entry\s*<span[^>]*>EENT<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<th[^>]*>\s*ETOPS exit\s*<span[^>]*>EEXP<\/span>/', $html);
    }

    #[Test]
    public function it_calculates_remaining_fuel_only_where_the_release_lists_planned_burn_without_it(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['fuelPlan'] = [
            'takeoff' => ['amount' => 160552.0, 'unit' => 'lb'],
        ];
        $payload['flight_plan_data']['waypoints'] = [
            ['identifier' => 'TOC', 'coordinate' => null, 'kind' => 'toc', 'legDurationMinutes' => 17, 'cumulativeDurationMinutes' => 17, 'remainingFuel' => ['amount' => 147900.0, 'unit' => 'lb'], 'tbo' => '0127'],
            ['identifier' => 'JOH', 'coordinate' => 'N61 00.0 W146 00.0', 'legDurationMinutes' => 2, 'cumulativeDurationMinutes' => 19, 'remainingFuel' => null, 'tbo' => '0134'],
            ['identifier' => '-CZEG', 'coordinate' => 'N60 00.0 W141 00.0', 'displayLabel' => 'CZEG (FIR)', 'kind' => 'fir', 'legDurationMinutes' => null, 'cumulativeDurationMinutes' => 53, 'remainingFuel' => null, 'tbo' => null],
            ['identifier' => 'BEYOND', 'coordinate' => 'N59 00.0 W139 00.0', 'legDurationMinutes' => 9, 'cumulativeDurationMinutes' => 62, 'remainingFuel' => null, 'tbo' => '1700'],
        ];
        $model = $this->viewModel($payload);
        $pageData = app(BuildFlightPlanPageData::class)->handle($payload);

        $this->assertSame(
            [['147.9 k lbs', false], ['147.2 k lbs', true], [null, false], [null, false]],
            array_map(static fn (array $waypoint): array => [$waypoint['remainingFuel'], $waypoint['remainingFuelCalculated']], $model->fuelScoreWaypoints()),
        );

        $calculator = (new FuelPresenter($pageData))->calculatorData();
        $this->assertSame(
            [null, ['amount' => 147200.0, 'unit' => 'lb'], null, null],
            array_column($calculator['waypoints'], 'calculatedRemainingFuel'),
        );
        $this->assertNull($calculator['waypoints'][1]['remainingFuel']);

        $html = Blade::render('<x-flight-release.fuel-score :model="$model" />', ['model' => $model]);
        $this->assertStringContainsString('Show FIR crossings (1)', $html);
        $this->assertMatchesRegularExpression('/<tr\s+hidden\s+x-bind:hidden="! showFirCrossings"[^>]*>\s*<th[^>]*>CZEG \(FIR\)<\/th>/', $html);
        $this->assertMatchesRegularExpression('/147\.2 k lbs\s*<span[^>]*>calc<\/span>/', $html);
        $this->assertStringContainsString('takeoff fuel minus the release\'s planned burn (TBO)', $html);
        $this->assertStringContainsString('max-sm:hidden sm:px-3" scope="col">Leg</th>', $html);
        $this->assertStringNotContainsString('Not present in this release', Str::after($html, 'id="fuel-waypoint-heading"'));
    }

    #[Test]
    public function it_sets_earlier_tafs_aside_by_issue_time_and_states_the_raim_window(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['weather'] = [
            'departure' => ['airport' => 'PANC', 'metars' => [], 'tafs' => [
                'TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020',
                'TAF PANC 112334Z 1200/1306 33009KT P6SM SCT050',
            ]],
            'destination' => ['airport' => 'KMIA', 'metars' => [], 'tafs' => [
                'TAF KMIA 302340Z 3100/0106 VRB04KT P6SM FEW030',
                'TAF AMD KMIA 010015Z 0100/0206 VRB04KT P6SM FEW030',
            ]],
            'alternate' => ['airport' => 'KRSW', 'metars' => [], 'tafs' => [
                'TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC',
                'Unreadable TAF text',
            ]],
            'raim' => 'PASSED RAIM REQUIREMENTS FOR PRIMARY NAVIGATION VALID FROM 1000Z TO 1220Z',
        ];
        $viewModel = $this->viewModel($payload);
        $groups = array_map(static fn (array $group): array => [
            ...$group,
            'tafs' => array_map(static fn (array $taf): string => implode('', array_column($taf['segments'], 'text')), $group['tafs']),
            'earlierTafs' => array_map(static fn (array $taf): string => implode('', array_column($taf['segments'], 'text')), $group['earlierTafs']),
        ], $viewModel->weatherAirportGroups());

        $this->assertSame(['TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020'], $groups[0]['tafs']);
        $this->assertSame(['TAF PANC 112334Z 1200/1306 33009KT P6SM SCT050'], $groups[0]['earlierTafs']);
        $this->assertSame(['TAF AMD KMIA 010015Z 0100/0206 VRB04KT P6SM FEW030'], $groups[1]['tafs']);
        $this->assertSame(['TAF KMIA 302340Z 3100/0106 VRB04KT P6SM FEW030'], $groups[1]['earlierTafs']);
        $this->assertSame(['TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC', 'Unreadable TAF text'], $groups[2]['tafs']);
        $this->assertSame([], $groups[2]['earlierTafs']);

        $this->assertSame('Passed, valid 1000Z–1220Z', $viewModel->weatherRaimSummary());
        $this->assertContains(
            ['label' => 'RAIM', 'availability' => FlightPlanTaskAvailability::Available, 'statusLabel' => 'Passed, valid 1000Z–1220Z', 'tone' => TaskTone::Neutral],
            $viewModel->overviewUnsupportedIndicators(),
        );
        $this->assertContains(['label' => 'Weather', 'availability' => FlightPlanTaskAvailability::Available], $viewModel->overviewUnsupportedIndicators());
    }

    #[Test]
    public function it_says_when_no_taf_covers_the_scheduled_time(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['identity']['flightDate'] = '2026-12-12';
        $payload['flight_plan_data']['schedule']['etdUtc'] = '2026-12-12T10:20:00+00:00';
        $payload['flight_plan_data']['schedule']['etaUtc'] = '2026-12-12T18:01:00+00:00';
        $payload['flight_plan_data']['weather'] = [
            'departure' => ['airport' => 'PANC', 'metars' => [], 'tafs' => ['TAF PANC 121140Z 1212/1318 33010KT P6SM SCT020']],
            'destination' => ['airport' => 'KMIA', 'metars' => [], 'tafs' => ['TAF KMIA 12052 unreadable']],
            'alternate' => ['airport' => 'KRSW', 'metars' => [], 'tafs' => []],
            'raim' => null,
        ];

        $this->assertSame(
            [['Departure 1020Z', 'No TAF covers 1020Z'], ['Arrival 1801Z', 'No readable TAF covers 1801Z'], ['Alternate, based on arrival 1801Z', null]],
            array_map(static fn (array $group): array => [$group['referenceLabel'], $group['tafNotice']], $this->viewModel($payload)->weatherAirportGroups()),
        );
    }

    #[Test]
    public function it_preserves_a_zero_kilogram_alternate_burn_in_an_older_saved_brief(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['fuelPlan'] = [
            'ramp' => null,
            'taxi' => null,
            'takeoff' => null,
            'trip' => null,
            'contingency' => null,
            'alternate' => ['amount' => 0.0, 'unit' => 'kg'],
            'finalReserve' => null,
            'estimatedLanding' => null,
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertSame('0 KG', $viewModel->fmsAlternateBurn());
        $this->assertNull($viewModel->fmsReserveFuel());
        $this->assertSame('Unavailable for this saved release', $viewModel->fmsFields()[6]['emptyText']);
        $alternateBurnField = collect($viewModel->fmsFields())
            ->firstWhere('label', 'Alternate airport burn');

        $this->assertIsArray($alternateBurnField);
        $this->assertSame('0 KG', $alternateBurnField['value']);
    }

    #[Test]
    public function it_formats_the_compact_release_header_from_confirmed_typed_values(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['identity']['releaseRevision'] = '3';
        $payload['flight_plan_data']['schedule']['etdUtc'] = '2026-05-25 18:30';
        $payload['flight_plan_data']['schedule']['etaUtc'] = '2026-05-26 02:15';

        $viewModel = $this->viewModel($payload);

        $this->assertSame('CKS241', $viewModel->flightNumber());
        $this->assertSame('CKS241 · PANC → KMIA', $viewModel->stickyFlightSummary());
        $this->assertSame('Weather · CKS241', $viewModel->pageTitle(FlightPlanTask::Weather));
        $this->assertSame('May 25, 2026', $viewModel->flightDate());
        $this->assertSame('5/25/2026', $viewModel->envelopeDate());
        $this->assertSame('B777-200F', $viewModel->aircraftType());
        $this->assertSame('N774CK', $viewModel->tailNumber());
        $this->assertSame('2026-05-25 18:30', $viewModel->etdUtc());
        $this->assertSame('2026-05-26 02:15', $viewModel->etaUtc());
        $this->assertSame('3', $viewModel->releaseRevision());
    }

    #[Test]
    public function it_uses_the_confirmed_flight_date_when_the_departure_time_is_absent(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['schedule']['etdUtc'] = null;

        $viewModel = $this->viewModel($payload);

        $this->assertSame('May 25, 2026', $viewModel->releaseHeaderDepartureDate());
        $this->assertNull($viewModel->releaseHeaderDepartureTime());
    }

    #[Test]
    public function it_builds_complete_source_backed_overview_values_with_units(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['schedule']['etdUtc'] = '2026-05-25T18:30:00+00:00';
        $payload['flight_plan_data']['schedule']['etaUtc'] = '2026-05-26T02:15:00Z';
        $payload['flight_plan_data']['schedule']['slotTimesUtc'] = [
            '2026-05-25T18:45:00+00:00',
            '2026-05-26T02:30:00+00:00',
        ];
        $payload['flight_plan_data']['schedule']['slots'] = [[
            'direction' => 'departure',
            'airport' => 'PANC',
            'instantUtc' => '2026-05-25T18:45:00+00:00',
            'sourceTime' => '1845Z',
            'toleranceMinutes' => 30,
        ], [
            'direction' => 'arrival',
            'airport' => 'KMIA',
            'instantUtc' => '2026-05-26T02:30:00+00:00',
            'sourceTime' => '0230Z',
            'toleranceMinutes' => 30,
        ]];
        $payload['flight_plan_data']['fuelPlan'] = [
            'ramp' => ['amount' => 120000.0, 'unit' => 'lb'],
            'taxi' => null,
            'takeoff' => null,
            'trip' => null,
            'contingency' => null,
            'alternate' => null,
            'finalReserve' => null,
            'estimatedLanding' => null,
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertSame('May 25, 2026 · 1830Z', $viewModel->overviewEtdUtc());
        $this->assertSame('May 26, 2026 · 0215Z', $viewModel->overviewEtaUtc());
        $this->assertSame('May 25, 2026', $viewModel->releaseHeaderDepartureDate());
        $this->assertSame('1830', $viewModel->releaseHeaderDepartureTime());
        $this->assertSame('May 26, 2026', $viewModel->releaseHeaderArrivalDate());
        $this->assertSame('0215', $viewModel->releaseHeaderArrivalTime());
        $this->assertSame('FL330', $viewModel->overviewInitialAltitude());
        $this->assertSame('4,000 NM', $viewModel->overviewRouteDistance());
        $this->assertSame([
            'value' => '120.0',
            'unit' => 'k lbs',
            'accessibleLabel' => 'Ramp fuel: 120,000 pounds',
            'taxiLabel' => null,
        ], $viewModel->overviewRampFuel());
        $this->assertSame('2 approved slot times', $viewModel->overviewSlotSummary());
        $this->assertSame(['PANC 1845Z', 'KMIA 0230Z'], $viewModel->overviewSlotTimes());
        $this->assertSame(2, $viewModel->overviewSlotCount());
        $this->assertSame([], $viewModel->overviewSlotAlerts());
        $this->assertNull($viewModel->overviewSlotCardClasses());
        $this->assertTrue($viewModel->hasSlotTimes());
        $this->assertSame(2, $viewModel->taskCounter(FlightPlanTask::SlotTimes));
        $this->assertSame([
            'direction' => 'Departure',
            'airport' => 'PANC',
            'date' => 'May 25, 2026',
            'time' => '1845Z',
            'sourceTime' => '1845Z',
            'timeBasis' => 'UTC',
            'tolerance' => '± 30 min',
            'window' => 'May 25, 1815Z–May 25, 1915Z UTC',
            'comparisonHeading' => 'Planned departure comparison',
            'plannedTime' => 'May 25, 1830Z UTC',
            'comparison' => 'Planned ETD is within the confirmed window',
            'plannedPosition' => 37.5,
            'buffer' => '15 min',
            'bufferBasis' => 'Planned ETD minus the earliest departure window time (UTC). Negative values are before the window.',
            'alert' => null,
            'alertDetail' => null,
        ], $viewModel->slotTimes()[0]);
        $this->assertSame('Planned arrival comparison', $viewModel->slotTimes()[1]['comparisonHeading']);
        $this->assertSame('May 26, 0215Z UTC', $viewModel->slotTimes()[1]['plannedTime']);
        $this->assertSame('Planned ETA is within the confirmed window', $viewModel->slotTimes()[1]['comparison']);
        $this->assertSame(37.5, $viewModel->slotTimes()[1]['plannedPosition']);
        $this->assertSame('1 critical point · EENT · EEXP', $viewModel->overviewEtopsSummary());
        $this->assertSame(1, $viewModel->overviewEtpCount());
        $this->assertSame('180 min', $viewModel->overviewEtopsTime());
        $this->assertSame([
            ['label' => 'Weather', 'availability' => FlightPlanTaskAvailability::NotPresent],
            ['label' => 'RAIM', 'availability' => FlightPlanTaskAvailability::NotPresent],
        ], $viewModel->overviewUnsupportedIndicators());
    }

    #[Test]
    public function it_compares_the_planned_arrival_with_the_arrival_slot(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['schedule']['etdUtc'] = '2026-09-17T02:15:00+00:00';
        $payload['flight_plan_data']['schedule']['etaUtc'] = '2026-09-17T04:31:00+00:00';
        $payload['flight_plan_data']['schedule']['slots'] = [[
            'direction' => 'departure',
            'airport' => 'RJAA',
            'instantUtc' => '2026-09-17T02:15:00+00:00',
            'sourceTime' => '0215Z',
            'toleranceMinutes' => 30,
        ], [
            'direction' => 'arrival',
            'airport' => 'RKSI',
            'instantUtc' => '2026-09-17T04:45:00+00:00',
            'sourceTime' => '0445Z',
            'toleranceMinutes' => 30,
        ]];

        $slotTimes = $this->viewModel($payload)->slotTimes();

        $this->assertSame('Departure', $slotTimes[0]['direction']);
        $this->assertSame('RJAA', $slotTimes[0]['airport']);
        $this->assertSame('Planned departure comparison', $slotTimes[0]['comparisonHeading']);
        $this->assertSame('Sep 17, 0215Z UTC', $slotTimes[0]['plannedTime']);
        $this->assertSame('Planned ETD is within the confirmed window', $slotTimes[0]['comparison']);
        $this->assertSame(50.0, $slotTimes[0]['plannedPosition']);
        $this->assertSame('Arrival', $slotTimes[1]['direction']);
        $this->assertSame('RKSI', $slotTimes[1]['airport']);
        $this->assertSame('Sep 17, 0415Z–Sep 17, 0515Z UTC', $slotTimes[1]['window']);
        $this->assertSame('Sep 17, 0431Z UTC', $slotTimes[1]['plannedTime']);
        $this->assertSame('Planned ETA is within the confirmed window', $slotTimes[1]['comparison']);
        $this->assertEqualsWithDelta(38.333333333333, $slotTimes[1]['plannedPosition'], 0.000001);
    }

    #[Test]
    #[DataProvider('slotWindowCases')]
    public function it_calculates_slot_buffers_and_contextual_alerts(
        string $direction,
        string $slotTime,
        ?string $plannedTime,
        ?int $tolerance,
        ?string $expectedBuffer,
        ?string $expectedAlert,
    ): void {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['schedule'] = [
            'etdUtc' => $direction === 'departure' ? $plannedTime : '2026-09-16T12:00:00Z',
            'etaUtc' => $direction === 'arrival' ? $plannedTime : '2026-09-18T12:00:00Z',
            'slots' => [[
                'direction' => $direction,
                'airport' => $direction === 'arrival' ? 'KMIA' : 'PANC',
                'instantUtc' => $slotTime,
                'sourceTime' => '0030Z',
                'toleranceMinutes' => $tolerance,
            ]],
        ];

        $viewModel = $this->viewModel($payload);
        $slot = $viewModel->slotTimes()[0];

        $this->assertSame($expectedBuffer, $slot['buffer']);
        $this->assertSame($expectedAlert, $slot['alert']);
        $this->assertSame($expectedAlert === null ? [] : [$expectedAlert], $viewModel->overviewSlotAlerts());
        $this->assertSame(1, $viewModel->overviewSlotCount());
        $this->assertSame('1 approved slot time', $viewModel->overviewSlotSummary());

        if ($expectedAlert === null) {
            $this->assertNull($viewModel->overviewSlotCardClasses());
        } else {
            $this->assertStringContainsString('border-l-amber-500', $viewModel->overviewSlotCardClasses());
            $this->assertNotNull($slot['alertDetail']);
        }

        if ($expectedBuffer === null) {
            $this->assertNull($slot['plannedPosition']);
            $this->assertNull($slot['comparison']);
            $detail = $this->renderWorkspace($viewModel, FlightPlanTask::SlotTimes);
            $this->assertStringContainsString($tolerance === null ? 'No slot window listed in the release' : 'Unable to calculate', $detail);
            $this->assertStringNotContainsString('Do not depart early', $detail);
        }

        if ($tolerance === 0 && $expectedBuffer === '0 min') {
            $this->assertSame(50.0, $slot['plannedPosition']);
        }
    }

    /** @return iterable<string, array{string, string, ?string, ?int, ?string, ?string}> */
    public static function slotWindowCases(): iterable
    {
        $slot = '2026-09-17T00:30:00Z';

        yield 'departure at earliest time' => ['departure', $slot, '2026-09-17T00:00:00Z', 30, '0 min', 'Do not depart early'];
        yield 'arrival at earliest time' => ['arrival', $slot, '2026-09-17T00:00:00Z', 30, '0 min', 'Do not depart early'];
        yield '10 minutes after opening' => ['departure', $slot, '2026-09-17T00:10:00Z', 30, '10 min', 'Close UTC slot window'];
        yield '11 minutes after opening' => ['departure', $slot, '2026-09-17T00:11:00Z', 30, '11 min', null];
        yield '10 minutes before closing' => ['arrival', $slot, '2026-09-17T00:50:00Z', 30, '50 min', 'Close UTC slot window'];
        yield '11 minutes before closing' => ['arrival', $slot, '2026-09-17T00:49:00Z', 30, '49 min', null];
        yield 'at latest time' => ['departure', $slot, '2026-09-17T01:00:00Z', 30, '60 min', 'Close UTC slot window'];
        yield 'before opening' => ['departure', $slot, '2026-09-16T23:59:00Z', 30, '-1 min', 'Planned time outside slot window'];
        yield 'after closing' => ['arrival', $slot, '2026-09-17T01:01:00Z', 30, '61 min', 'Planned time outside slot window'];
        yield 'window crossing midnight' => ['departure', '2026-09-17T00:00:00Z', '2026-09-16T23:55:00Z', 30, '25 min', null];
        yield 'window crossing year boundary' => ['arrival', '2027-01-01T00:00:00Z', '2026-12-31T23:30:00Z', 30, '0 min', 'Do not depart early'];
        yield 'zero tolerance is explicit' => ['departure', $slot, $slot, 0, '0 min', 'Do not depart early'];
        yield 'missing tolerance' => ['departure', $slot, $slot, null, null, null];
        yield 'missing planned time' => ['arrival', $slot, null, 30, null, null];
        yield 'invalid planned time' => ['departure', $slot, 'not-a-dateZ', 30, null, null];
        yield 'local planned time' => ['departure', $slot, '2026-09-17T00:00:00', 30, null, null];
        yield 'unknown direction' => ['unspecified', $slot, $slot, 30, null, null];
        yield 'same clock on wrong date' => ['departure', $slot, '2026-09-18T00:00:00Z', 30, '1,440 min', 'Planned time outside slot window'];
    }

    #[Test]
    public function it_renders_the_slot_stat_and_boundary_caution_with_detail_buffers(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['schedule'] = [
            'etdUtc' => '2026-09-17T00:00:00Z',
            'slots' => [[
                'direction' => 'departure',
                'airport' => 'PANC',
                'instantUtc' => '2026-09-17T00:30:00Z',
                'sourceTime' => '0030Z',
                'toleranceMinutes' => 30,
            ]],
        ];
        $model = $this->viewModel($payload);
        $overview = Blade::render('<x-flight-release.overview :model="$model" />', ['model' => $model]);

        $this->assertStringContainsString('aria-label="1 approved slot time"', $overview);
        $this->assertStringContainsString('font-mono text-5xl', $overview);
        $this->assertStringContainsString('text-sm font-normal', $overview);
        $this->assertStringContainsString('Do not depart early', $overview);
        $this->assertStringContainsString('border-l-amber-500', $overview);
        $this->assertStringContainsString('selectTask(\'slot_times\')', $overview);
        $this->assertStringNotContainsString('ETD (UTC)', $overview);
        $this->assertStringNotContainsString('ETA (UTC)', $overview);

        $detail = $this->renderWorkspace($model, FlightPlanTask::SlotTimes);
        $this->assertStringContainsString('Buffer from earliest slot time', $detail);
        $this->assertStringContainsString('0 min', $detail);
        $this->assertStringContainsString('Do not depart early', $detail);
        $this->assertStringContainsString('Planned ETD equals the earliest approved departure time (UTC).', $detail);
    }

    #[Test]
    public function it_says_no_slot_window_is_listed_and_shows_the_slot_airport_and_time_on_overview(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['schedule'] = [
            'etdUtc' => '2026-12-03T02:25:00+00:00',
            'slotSourceText' => 'APPROVED SLOT TIMES: VHHH: 0225Z',
            'slots' => [[
                'direction' => 'unspecified',
                'airport' => 'VHHH',
                'instantUtc' => '2026-12-03T02:25:00+00:00',
                'sourceTime' => '0225Z',
                'toleranceMinutes' => null,
            ]],
        ];
        $model = $this->viewModel($payload);

        $this->assertSame(['VHHH 0225Z'], $model->overviewSlotTimes());
        $this->assertStringContainsString('<li>VHHH 0225Z</li>', Blade::render('<x-flight-release.overview :model="$model" />', ['model' => $model]));

        $detail = $this->renderWorkspace($model, FlightPlanTask::SlotTimes);
        $this->assertStringContainsString('No slot window listed in the release', $detail);
        $this->assertStringNotContainsString('Unable to calculate', $detail);
        $this->assertStringNotContainsString('A confirmed slot direction is required', $detail);
        $this->assertStringNotContainsString('Buffer from earliest slot time', $detail);
    }

    #[Test]
    public function it_does_not_render_the_slot_times_overview_card_for_missing_data(): void
    {
        $model = $this->viewModel($this->resultPayload());
        $overview = Blade::render('<x-flight-release.overview :model="$model" />', ['model' => $model]);

        $this->assertNull($model->overviewSlotCount());
        $this->assertSame([], $model->overviewSlotAlerts());
        $this->assertNull($model->overviewSlotCardClasses());
        $this->assertStringNotContainsString('0 approved slot', $overview);
        $this->assertStringNotContainsString('flight-plan-overview-card-slot_times', $overview);
        $this->assertStringNotContainsString('Slot times', $overview);
        $this->assertStringNotContainsString('selectTask(\'slot_times\')', $overview);
    }

    #[Test]
    public function it_reports_a_detected_general_declaration_as_available(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['generalDeclaration'] = ['sectionPresent' => true];

        $viewModel = $this->viewModel($payload);

        $this->assertTrue($viewModel->hasGeneralDeclaration());
        $this->assertSame('GENDEC found in flight plan.', $viewModel->overviewGendecMessage());
        $this->assertNull($viewModel->overviewGendecCardClasses());
        $this->assertNotContains('GENDEC', array_column($viewModel->overviewUnsupportedIndicators(), 'label'));
    }

    #[Test]
    public function it_renders_overview_cards_in_a_responsive_auto_fit_grid_with_increased_spacing(): void
    {
        $model = $this->viewModel($this->resultPayload());
        $html = Blade::render('<x-flight-release.overview :model="$model" />', ['model' => $model]);

        $this->assertStringContainsString('flex min-w-0 flex-col gap-6 p-4 sm:p-6', $html);
        $this->assertStringContainsString(
            'grid min-w-0 grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4 sm:gap-5',
            $html,
        );
        $this->assertStringContainsString(
            'relative flex min-w-0 flex-col gap-5 rounded-xl border p-5 text-left shadow-sm',
            $html,
        );
        $this->assertStringNotContainsString('xl:grid-cols-6', $html);
        $this->assertStringNotContainsString('xl:col-span-', $html);
    }

    #[Test]
    #[DataProvider('gendecStates')]
    public function it_renders_a_dedicated_gendec_card(?string $country, bool $present, string $message, bool $warning): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['route']['departureAirport'] = ['icao' => 'PANC', 'country' => 'US'];
        $payload['flight_plan_data']['route']['destinationAirport'] = $country === null
            ? null
            : ['icao' => 'KMIA', 'country' => $country];
        $payload['flight_plan_data']['generalDeclaration'] = ['sectionPresent' => $present];
        $model = $this->viewModel($payload);
        $html = Blade::render('<x-flight-release.overview :model="$model" />', ['model' => $model]);

        $this->assertSame($message, $model->overviewGendecMessage());
        $this->assertSame($warning, $model->overviewGendecNeedsReview());
        $this->assertSame(1, preg_match('/<article[^>]*id="overview-gendec-card"[^>]*>.*?<\/article>/s', $html, $matches));
        $card = $matches[0];
        $this->assertStringContainsString($message, $card);
        $this->assertStringNotContainsString('selectTask', $card);
        $this->assertSame($warning, str_contains($card, 'border-l-amber-500'));
        $this->assertSame($warning, str_contains($card, 'dark:border-l-amber-400'));
        $this->assertSame($present, str_contains($card, 'text-emerald-600 dark:text-emerald-400'));
        $this->assertSame(1, preg_match('/<section aria-labelledby="overview-support-status-heading".*?<\/section>/s', $html, $support));
        $this->assertStringNotContainsString('GENDEC', $support[0]);
    }

    public static function gendecStates(): iterable
    {
        yield 'domestic absent' => ['US', false, 'Domestic flight: GENDEC likely not required', false];
        yield 'international absent' => ['JP', false, 'GENDEC not found in flight plan. Verify against actual flight plan.', true];
        yield 'unknown absent' => [null, false, 'Flight type undetermined. GENDEC not found in flight plan. Verify against actual flight plan.', true];
        yield 'domestic present' => ['US', true, 'GENDEC found in flight plan.', false];
        yield 'international present' => ['JP', true, 'GENDEC found in flight plan.', false];
        yield 'unknown present' => [null, true, 'GENDEC found in flight plan.', false];
    }

    #[Test]
    public function it_presents_only_operational_weight_alerts_on_the_overview(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['weightBalance'] = [
            'plannedZeroFuelWeight' => [
                'plannedValue' => ['amount' => 900, 'unit' => 'lb'],
                'sourceStatus' => 'confirmed',
                'permittedLimit' => ['amount' => 1000, 'unit' => 'lb'],
                'limitStatus' => 'confirmed',
            ],
        ];

        $heavyViewModel = $this->viewModel($payload);

        $this->assertTrue($heavyViewModel->hasOverviewWeightBalanceAlerts());
        $this->assertSame(1, $heavyViewModel->overviewWeightBalanceAlertCount());
        $this->assertSame('1 operational weight alert', $heavyViewModel->overviewWeightBalanceAlertCountLabel());
        $this->assertSame(
            'border-slate-200 border-l-4 border-l-sky-600 bg-sky-500/5 dark:border-slate-700 dark:border-l-sky-400 dark:bg-sky-400/10',
            $heavyViewModel->overviewWeightBalanceAlertCardClasses(),
        );
        $this->assertSame('1 heavy', $heavyViewModel->overviewWeightBalanceAlertSummary());
        $this->assertStringContainsString(
            'wire:key="flight-plan-overview-card-weight_and_balance"',
            $this->renderWorkspace($heavyViewModel, FlightPlanTask::Overview),
        );

        $payload['flight_plan_data']['weightBalance']['plannedZeroFuelWeight']['plannedValue']['amount'] = 899;
        $safeViewModel = $this->viewModel($payload);

        $this->assertFalse($safeViewModel->hasOverviewWeightBalanceAlerts());
        $this->assertSame(0, $safeViewModel->overviewWeightBalanceAlertCount());
        $this->assertNull($safeViewModel->overviewWeightBalanceAlertCardClasses());
        $this->assertNull($safeViewModel->overviewWeightBalanceAlertSummary());
        $this->assertStringNotContainsString(
            'wire:key="flight-plan-overview-card-weight_and_balance"',
            $this->renderWorkspace($safeViewModel, FlightPlanTask::Overview),
        );
    }

    #[Test]
    public function it_orders_weight_balance_fields_for_operational_review(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['weightBalance'] = [];

        $groups = $this->viewModel($payload)->weightBalanceGroups();

        $this->assertSame(['Base & Payload', 'Departure', 'Arrival'], array_column($groups, 'label'));
        $this->assertSame(
            ['Zero-fuel weight', 'Basic operating weight', 'Payload'],
            array_map(static fn (WeightBalanceFieldViewModel $field): string => $field->label, $groups[0]['fields']),
        );
        $this->assertSame(
            ['Ramp weight', 'Takeoff gross weight', 'Takeoff fuel'],
            array_map(static fn (WeightBalanceFieldViewModel $field): string => $field->label, $groups[1]['fields']),
        );
        $this->assertSame(
            ['Estimated landing weight'],
            array_map(static fn (WeightBalanceFieldViewModel $field): string => $field->label, $groups[2]['fields']),
        );
    }

    #[Test]
    public function it_formats_maintenance_context_items_statuses_and_crew_from_typed_data(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['identity']['tripNumber'] = '109546';
        $payload['flight_plan_data']['crewMembers'][0]['employeeNumber'] = '4827';
        $payload['flight_plan_data']['fuelPlan'] = [
            'ramp' => ['amount' => 216800.0, 'unit' => 'lb'],
            'taxi' => null,
            'takeoff' => null,
            'trip' => null,
            'contingency' => null,
            'alternate' => null,
            'finalReserve' => null,
            'estimatedLanding' => null,
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertSame('109546', $viewModel->tripNumber());
        $this->assertSame('05 25 26', $viewModel->maintenanceDate());
        $this->assertSame('Yes', $viewModel->maintenanceEtopsLabel());
        $this->assertSame('216.8', $viewModel->maintenanceRampFuel());
        $this->assertSame('Estimated ramp fuel (1,000 LB)', $viewModel->maintenanceRampFuelLabel());
        $this->assertSame('2 source-listed items', $viewModel->maintenanceItemCountLabel());
        $this->assertSame('1 MEL · 1 CDL', $viewModel->maintenanceTypeSummary());
        $this->assertSame('1 OPEN · 1 DEFERRED', $viewModel->maintenanceStatusSummary());
        $this->assertSame('28-22-01', $viewModel->maintenanceItems()[0]['number']);
        $this->assertSame('Minimum Equipment List', $viewModel->maintenanceItems()[0]['typeTitle']);
        $this->assertStringContainsString('required aircraft systems', $viewModel->maintenanceItems()[0]['typeDescription']);
        $this->assertStringContainsString('bg-red-100', $viewModel->maintenanceItems()[0]['typeBadgeColor']);
        $this->assertTrue($viewModel->maintenanceItems()[0]['copyable']);
        $this->assertTrue($viewModel->maintenanceItems()[1]['copyable']);
        $this->assertSame('CP', $viewModel->crewMembers()[0]['role']);
        $this->assertSame('CP', $viewModel->crewMembers()[0]['roleBadgeLabel']);
        $this->assertStringContainsString('bg-emerald-700', $viewModel->crewMembers()[0]['roleBadgeColor']);
        $this->assertSame('YIP', $viewModel->crewMembers()[0]['details']);
        $this->assertSame('4827', $viewModel->crewMembers()[0]['employeeNumber']);
        $this->assertFalse($viewModel->crewMembers()[0]['highMins']);
    }

    #[Test]
    public function it_prioritizes_the_review_task_and_exposes_the_combined_maintenance_counter(): void
    {
        $viewModel = $this->viewModel($this->resultPayload());

        $this->assertSame(FlightPlanTask::Overview, $viewModel->tasks()[0]);
        $this->assertSame(FlightPlanTask::ReviewMelCdl, $viewModel->tasks()[1]);
        $this->assertSame(2, $viewModel->taskCounter(FlightPlanTask::ReviewMelCdl));
        $this->assertSame(2, $viewModel->overviewMelCdlItemCount());
        $this->assertTrue($viewModel->hasOverviewMelCdlItems());
        $this->assertSame('2 Active MEL/CDL Items', $viewModel->overviewMelCdlItemCountLabel());
        $this->assertSame(
            'border-red-500/30 border-l-4 border-l-red-500 bg-red-500/5 backdrop-blur dark:border-red-400/30 dark:border-l-red-400 dark:bg-red-400/10',
            $viewModel->overviewMelCdlCardClasses(),
        );
        $this->assertNull($viewModel->taskCounter(FlightPlanTask::MaintenanceLog));
        $this->assertNotContains(FlightPlanTask::SlotTimes, $viewModel->tasks());
        $this->assertSame(0, $viewModel->taskCounter(FlightPlanTask::SlotTimes));

        $payload = $this->resultPayload();
        $payload['flight_plan_data']['maintenanceLog']['items'] = [];
        $emptyViewModel = $this->viewModel($payload);

        $this->assertSame(FlightPlanTask::ReviewMelCdl, $emptyViewModel->tasks()[array_key_last($emptyViewModel->tasks()) - 1]);
        $this->assertSame(FlightPlanTask::Notes, $emptyViewModel->tasks()[array_key_last($emptyViewModel->tasks())]);
        $this->assertSame(0, $emptyViewModel->taskCounter(FlightPlanTask::ReviewMelCdl));
        $this->assertSame(0, $emptyViewModel->overviewMelCdlItemCount());
        $this->assertFalse($emptyViewModel->hasOverviewMelCdlItems());
        $this->assertSame('0 Active MEL/CDL Items', $emptyViewModel->overviewMelCdlItemCountLabel());
        $this->assertNull($emptyViewModel->overviewMelCdlCardClasses());
        $this->assertNotContains('Maintenance', array_column($emptyViewModel->overviewUnsupportedIndicators(), 'label'));

        $missingSectionPayload = $this->resultPayload();
        $missingSectionPayload['flight_plan_data']['maintenanceLog'] = null;
        $missingSectionViewModel = $this->viewModel($missingSectionPayload);

        $this->assertSame(0, $missingSectionViewModel->overviewMelCdlItemCount());
        $this->assertFalse($missingSectionViewModel->hasOverviewMelCdlItems());
        $this->assertNotContains('Maintenance', array_column($missingSectionViewModel->overviewUnsupportedIndicators(), 'label'));

        $this->assertSame(MaintenanceListingStatus::NoneListed, $emptyViewModel->overviewMelCdlStatus());
        $this->assertSame(MaintenanceListingStatus::NoneListed, $emptyViewModel->maintenanceItemStatus());
        $this->assertSame(MaintenanceListingStatus::NotPresent, $missingSectionViewModel->overviewMelCdlStatus());
        $this->assertSame(MaintenanceListingStatus::NotPresent, $missingSectionViewModel->maintenanceItemStatus());
        $this->assertNull($missingSectionViewModel->taskCounter(FlightPlanTask::ReviewMelCdl));
        $this->assertSame(FlightPlanTaskAvailability::NotPresent, $missingSectionViewModel->availabilityFor(FlightPlanTask::ReviewMelCdl));
        $this->assertSame(
            'border-amber-500/30 border-l-4 border-l-amber-500 bg-amber-500/5 backdrop-blur dark:border-amber-400/30 dark:border-l-amber-400 dark:bg-amber-400/10',
            $missingSectionViewModel->overviewMelCdlCardClasses(),
        );
    }

    #[Test]
    public function it_surfaces_dispatcher_notes_that_mention_maintenance_terms_but_not_other_notes(): void
    {
        $tirePressureNotice = 'TIRE PRESSURE INDICATION SYSTEM DEACTIVATED BY EO 3249-25-01. THE FOLLOWING STATUS MESSAGES MAY BE DISPLAYED AND A MAINTENANCE WRITE UP IS NOT REQUIRED TIRE PRESS, TIRE PRESS SYS';
        $tirePressureNoticeWithInstruction = $tirePressureNotice.'. CONTACT MX CONTROL BEFORE DEPARTURE.';
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['dispatcherNotes'] = array_map(
            static fn (string $text): array => ['text' => $text],
            [
                "AIRCRAFT REPETITIVE MAINTENANCE ITEMS:\nSTATIC FEEDBACK IN FLIGHT INTERPHONE",
                'MAINTAIN FL350 UNTIL ADVISED',
                '#2 PACK INOP',
                'CONTACT MX CONTROL BEFORE DEPARTURE',
                'MEL 21-51-01 APPLIES',
                'ALTERNATE YMML MELBOURNE',
                'FUEL BURN INCLUDES 0.5% PENALTY FOR PERISHABLES',
                'AIRCRAFT REPETITIVE MAINTENANCE ITEMS: N/A',
                'AIRCRAFT REPETITIVE MAINTENANCE ITEMS: NA',
                'AIRCRAFT REPETITIVE MAINTENANCE ITEMS: nil.',
                'AIRCRAFT REPETITIVE MAINTENANCE ITEMS: NONE',
                'AIRCRAFT REPETITIVE MAINTENANCE ITEMS:',
                'OPEN MEL ITEMS: MEL 21-1 PACK',
                mb_strtolower(str_replace('THE FOLLOWING', "\nTHE FOLLOWING", $tirePressureNotice)),
                $tirePressureNoticeWithInstruction,
            ],
        );

        $viewModel = $this->viewModel($payload);

        $this->assertSame([
            "AIRCRAFT REPETITIVE MAINTENANCE ITEMS:\nSTATIC FEEDBACK IN FLIGHT INTERPHONE",
            '#2 PACK INOP',
            'CONTACT MX CONTROL BEFORE DEPARTURE',
            'MEL 21-51-01 APPLIES',
            'OPEN MEL ITEMS: MEL 21-1 PACK',
            $tirePressureNoticeWithInstruction,
        ], $viewModel->maintenanceRelatedNotes());
        $this->assertCount(15, $viewModel->dispatcherNotes());
    }

    #[Test]
    public function it_colors_the_maintenance_counter_by_the_highest_priority_item_type(): void
    {
        $cases = [
            [['DMI', 'NEF', 'CDL', 'MEL'], 'bg-red-100 text-red-900 dark:bg-red-400/15 dark:text-red-200', 'border-red-500/30 border-l-4 border-l-red-500 bg-red-500/5 backdrop-blur dark:border-red-400/30 dark:border-l-red-400 dark:bg-red-400/10'],
            [['DMI', 'NEF', 'CDL'], 'bg-orange-100 text-orange-900 dark:bg-orange-400/15 dark:text-orange-200', 'border-orange-500/30 border-l-4 border-l-orange-500 bg-orange-500/5 backdrop-blur dark:border-orange-400/30 dark:border-l-orange-400 dark:bg-orange-400/10'],
            [['DMI', 'NEF'], 'bg-gray-100 text-gray-900 dark:bg-gray-700 dark:text-gray-100', 'border-gray-500/30 border-l-4 border-l-gray-500 bg-gray-500/5 backdrop-blur dark:border-gray-400/30 dark:border-l-gray-400 dark:bg-gray-400/10'],
            [['DMI'], 'bg-yellow-100 text-yellow-900 dark:bg-yellow-400/15 dark:text-yellow-200', 'border-yellow-500/30 border-l-4 border-l-yellow-500 bg-yellow-500/5 backdrop-blur dark:border-yellow-400/30 dark:border-l-yellow-400 dark:bg-yellow-400/10'],
        ];

        foreach ($cases as [$types, $expectedBadgeClasses, $expectedCardClasses]) {
            $payload = $this->resultPayload();
            $payload['flight_plan_data']['maintenanceLog']['items'] = array_map(
                static fn (string $type): array => [
                    'type' => $type,
                    'number' => $type.'-1',
                    'description' => $type.' test item.',
                    'reference' => null,
                    'status' => null,
                    'limitations' => null,
                    'procedures' => null,
                ],
                $types,
            );

            $viewModel = $this->viewModel($payload);

            $this->assertSame(
                $expectedBadgeClasses,
                $viewModel->taskCounterColorClasses(FlightPlanTask::ReviewMelCdl),
            );
            $this->assertSame($expectedCardClasses, $viewModel->overviewMelCdlCardClasses());
            $this->assertStringContainsString(
                $expectedBadgeClasses,
                $this->renderWorkspace($viewModel, FlightPlanTask::Overview),
            );

            if ($viewModel->hasOverviewMelCdlItems()) {
                $this->assertStringContainsString(
                    $expectedCardClasses,
                    $this->renderWorkspace($viewModel, FlightPlanTask::Overview),
                );
                $this->assertStringContainsString(
                    'font-mono text-5xl font-black leading-none text-[#0B0E14] dark:text-slate-100',
                    $this->renderWorkspace($viewModel, FlightPlanTask::Overview),
                );
            }
        }

        $payload = $this->resultPayload();
        $payload['flight_plan_data']['maintenanceLog']['items'] = [];
        $emptyViewModel = $this->viewModel($payload);

        $this->assertNull($emptyViewModel->taskCounterColorClasses(FlightPlanTask::ReviewMelCdl));
        $this->assertStringContainsString(
            'bg-emerald-100 px-1.5',
            $this->renderWorkspace($emptyViewModel, FlightPlanTask::Overview),
        );
    }

    #[Test]
    public function it_uses_etops_applicability_to_control_overview_and_task_visibility(): void
    {
        $confirmedEtops = $this->viewModel($this->resultPayload());

        $this->assertTrue($confirmedEtops->shouldShowEtopsOverviewCard());
        $this->assertSame(1, $confirmedEtops->overviewEtpCount());
        $this->assertSame('1 ETP point', $confirmedEtops->overviewEtpCountLabel());
        $this->assertSame(180, $confirmedEtops->overviewEtopsRatingMinutes());
        $this->assertSame('180 min', $confirmedEtops->overviewEtopsTime());
        $this->assertSame('ETOPS 180', $confirmedEtops->etopsBadgeLabel());
        $this->assertTrue($confirmedEtops->isTaskVisible(FlightPlanTask::Etops));
        $this->assertContains(FlightPlanTask::Etops, $confirmedEtops->tasks());

        $nonEtopsPayload = $this->resultPayload();
        $nonEtopsPayload['flight_plan_data']['etops'] = [
            'sectionPresent' => true,
            'applicability' => 'confirmed_non_etops',
            'ratingMinutes' => null,
            'entryPoint' => null,
            'exitPoint' => null,
            'equalTimePoints' => [],
            'alternates' => [],
            'scenarios' => [],
        ];
        $confirmedNonEtops = $this->viewModel($nonEtopsPayload);

        $this->assertFalse($confirmedNonEtops->shouldShowEtopsOverviewCard());
        $this->assertNull($confirmedNonEtops->overviewEtpCount());
        $this->assertNull($confirmedNonEtops->overviewEtopsTime());
        $this->assertNull($confirmedNonEtops->etopsBadgeLabel());
        $this->assertFalse($confirmedNonEtops->isTaskVisible(FlightPlanTask::Etops));
        $this->assertNotContains(FlightPlanTask::Etops, $confirmedNonEtops->tasks());
        $this->assertSame([
            'label' => 'ETOPS',
            'availability' => FlightPlanTaskAvailability::NotPresent,
            'statusLabel' => 'Non ETOPS',
            'tone' => TaskTone::Neutral,
        ], $confirmedNonEtops->overviewUnsupportedIndicators()[0]);

        $unknownPayload = $this->resultPayload();
        $unknownPayload['flight_plan_data']['etops'] = null;
        $unknown = $this->viewModel($unknownPayload);

        $this->assertFalse($unknown->shouldShowEtopsOverviewCard());
        $this->assertNull($unknown->overviewEtpCount());
        $this->assertNull($unknown->overviewEtopsTime());
        $this->assertNull($unknown->etopsBadgeLabel());
        $this->assertFalse($unknown->isTaskVisible(FlightPlanTask::Etops));
        $this->assertNotContains(FlightPlanTask::Etops, $unknown->tasks());
        $this->assertNotContains('ETOPS', array_column($unknown->overviewUnsupportedIndicators(), 'label'));
    }

    #[Test]
    public function it_presents_only_source_backed_etp_count_and_etops_time_in_the_overview(): void
    {
        $payload = $this->resultPayload();
        $secondPoint = $payload['flight_plan_data']['etops']['equalTimePoints'][0];
        $secondPoint['label'] = 'ETP2';
        $secondPoint['sequence'] = 3;
        $payload['flight_plan_data']['etops']['equalTimePoints'][] = $secondPoint;
        $payload['flight_plan_data']['etops']['ratingMinutes'] = 210;

        $viewModel = $this->viewModel($payload);

        $this->assertSame(2, $viewModel->overviewEtpCount());
        $this->assertSame('2 ETP points', $viewModel->overviewEtpCountLabel());
        $this->assertSame(210, $viewModel->overviewEtopsRatingMinutes());
        $this->assertSame('210 min', $viewModel->overviewEtopsTime());
        $this->assertSame('ETOPS 210', $viewModel->etopsBadgeLabel());
        $overview = $this->renderWorkspace($viewModel, FlightPlanTask::Overview);
        $this->assertSame(1, preg_match('/<article[^>]*wire:key="flight-plan-overview-card-etops"[^>]*>.*?<\/article>/s', $overview, $card));
        $this->assertStringContainsString('aria-label="ETOPS time: 210 min"', $card[0]);
        $this->assertStringContainsString('font-mono text-4xl font-black', $card[0]);
        $this->assertStringContainsString('sm:text-5xl', $card[0]);
        $this->assertStringContainsString('2 ETP points', $card[0]);

        $payload['flight_plan_data']['etops']['equalTimePoints'] = [];
        $missingCount = $this->viewModel($payload);
        $overview = $this->renderWorkspace($missingCount, FlightPlanTask::Overview);
        $this->assertSame(1, preg_match('/<article[^>]*wire:key="flight-plan-overview-card-etops"[^>]*>.*?<\/article>/s', $overview, $card));
        $this->assertStringContainsString('aria-label="ETOPS time: 210 min"', $card[0]);
        $this->assertStringContainsString('ETP points not present in this release', $card[0]);

        $payload['flight_plan_data']['etops']['ratingMinutes'] = null;
        $missingValues = $this->viewModel($payload);

        $this->assertTrue($missingValues->shouldShowEtopsOverviewCard());
        $this->assertNull($missingValues->overviewEtpCount());
        $this->assertNull($missingValues->overviewEtpCountLabel());
        $this->assertNull($missingValues->overviewEtopsRatingMinutes());
        $this->assertNull($missingValues->overviewEtopsTime());
        $this->assertNull($missingValues->etopsBadgeLabel());
        $overview = $this->renderWorkspace($missingValues, FlightPlanTask::Overview);
        $this->assertSame(1, preg_match('/<article[^>]*wire:key="flight-plan-overview-card-etops"[^>]*>.*?<\/article>/s', $overview, $card));
        $this->assertStringContainsString('ETP points', $card[0]);
        $this->assertStringContainsString('ETOPS time', $card[0]);
        $this->assertSame(2, substr_count($card[0], 'Not present in this release'));
    }

    #[Test]
    public function it_exposes_an_explicit_unsupported_etops_section_without_treating_it_as_absent(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['etops'] = [
            'sectionPresent' => true,
            'applicability' => 'unknown',
            'ratingMinutes' => null,
            'entryPoint' => null,
            'exitPoint' => null,
            'equalTimePoints' => [],
            'alternates' => [],
            'scenarios' => [],
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertSame(FlightPlanTaskAvailability::NotSupported, $viewModel->availabilityFor(FlightPlanTask::Etops));
        $this->assertTrue($viewModel->isTaskVisible(FlightPlanTask::Etops));
        $this->assertContains(FlightPlanTask::Etops, $viewModel->tasks());
        $this->assertStringContainsString('Not supported yet', $this->renderWorkspace($viewModel, FlightPlanTask::Etops));
    }

    #[Test]
    public function it_groups_raw_weather_reports_by_airport_role_without_interpretation(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['weather'] = [
            'departure' => [
                'airport' => 'PANC',
                'metars' => ['METAR PANC 250553Z 22006KT 10SM FEW060 14/06 A2991'],
                'tafs' => ['TAF PANC 250521Z 2506/2612 28006KT P6SM BKN070'],
                'earlierTafs' => [],
            ],
            'destination' => [
                'airport' => 'KMIA',
                'metars' => ['METAR KMIA 250553Z 00000KT 10SM SCT250 25/22 A3003'],
                'tafs' => [],
                'earlierTafs' => [],
            ],
            'alternate' => null,
            'raim' => 'PASSED RAIM REQUIREMENTS FOR PRIMARY NAVIGATION VALID FROM 1020Z TO 1240Z',
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertSame([
            ['Departure', 'PANC', 'Departure time not listed', ['METAR PANC 250553Z 22006KT 10SM FEW060 14/06 A2991'], [[['text' => 'TAF PANC 250521Z 2506/2612 28006KT P6SM BKN070', 'emphasis' => null, 'kind' => null, 'label' => null]]], [], null],
            ['Destination', 'KMIA', 'Arrival time not listed', ['METAR KMIA 250553Z 00000KT 10SM SCT250 25/22 A3003'], [], [], null],
            ['Alternate', 'KRSW', 'Alternate, arrival time not listed', [], [], [], null],
        ], array_map(static fn (array $group): array => [
            $group['role'],
            $group['airport'],
            $group['referenceLabel'],
            $group['metars'],
            array_column($group['tafs'], 'segments'),
            $group['earlierTafs'],
            $group['tafNotice'],
        ], $viewModel->weatherAirportGroups()));
        $this->assertSame(
            'PASSED RAIM REQUIREMENTS FOR PRIMARY NAVIGATION VALID FROM 1020Z TO 1240Z',
            $viewModel->weatherRaim(),
        );
        $this->assertSame(FlightPlanTaskAvailability::Available, $viewModel->availabilityFor(FlightPlanTask::Weather));
    }

    #[Test]
    public function it_does_not_offer_copying_for_dmi_item_numbers(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['maintenanceLog']['items'][] = [
            'type' => 'DMI',
            'number' => 'DMI-2099',
            'description' => 'Source-listed inspection item.',
            'reference' => null,
            'status' => null,
            'limitations' => null,
            'procedures' => null,
        ];

        $items = $this->viewModel($payload)->maintenanceItems();

        $this->assertFalse($items[2]['copyable']);
    }

    #[Test]
    public function it_formats_flight_init_fields_and_employee_numbers_from_typed_data(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['schedule']['etdUtc'] = '2026-05-25T02:20:00+00:00';
        $payload['flight_plan_data']['fuelPlan'] = [
            'ramp' => ['amount' => 225500.0, 'unit' => 'lb'],
            'taxi' => null,
            'takeoff' => null,
            'trip' => null,
            'contingency' => null,
            'alternate' => null,
            'finalReserve' => null,
            'estimatedLanding' => null,
        ];
        $payload['flight_plan_data']['flightInit'] = [
            'sectionPresent' => true,
            'acarsInitDate' => '11',
            'filedInitialAltitude' => [
                'value' => 33000,
                'unit' => 'feet',
                'isFlightLevel' => true,
            ],
            'fmsInitialAltitude' => [
                'value' => 29000,
                'unit' => 'feet',
                'isFlightLevel' => true,
            ],
        ];
        $payload['flight_plan_data']['crewMembers'][0]['employeeNumber'] = '4827';

        $viewModel = $this->viewModel($payload);

        $this->assertSame('0220Z', $viewModel->flightInitEtdUtc());
        $this->assertSame('225,500 LB', $viewModel->flightInitRampFuel());
        $this->assertSame('11', $viewModel->flightInitAcarsDate());
        $this->assertSame('KRSW', $viewModel->flightInitAlternateAirport());
        $this->assertSame('07h12m', $viewModel->flightInitDuration());
        $this->assertSame('4827', $viewModel->flightInitCrewMembers()[0]['employeeNumber']);
        $this->assertSame('CP', $viewModel->flightInitCrewMembers()[0]['role']);
        $this->assertSame('CP', $viewModel->flightInitCrewMembers()[0]['roleBadgeLabel']);
        $this->assertStringContainsString('bg-emerald-700', $viewModel->flightInitCrewMembers()[0]['roleBadgeColor']);
        $this->assertSame('YIP', $viewModel->flightInitCrewMembers()[0]['details']);
        $this->assertSame([
            'flight-init-acars-init-date',
            'flight-init-departure',
            'flight-init-arrival',
            'flight-init-alternate',
            'flight-init-duration',
            'flight-init-etd',
            'flight-init-ramp-fuel',
        ], array_column($viewModel->flightInitFields(), 'id'));
        $this->assertSame([
            'ACARS init date',
            'Departure airport',
            'Arrival airport',
            'Alternate airport',
            'Flight duration',
            'ETD (UTC)',
            'Estimated ramp fuel',
        ], array_column($viewModel->flightInitFields(), 'label'));
        $this->assertSame([
            '11',
            'PANC',
            'KMIA',
            'KRSW',
            '07h12m',
            '0220Z',
            '225,500 LB',
        ], array_column($viewModel->flightInitFields(), 'value'));
    }

    #[Test]
    public function it_formats_the_confirmed_tlr_result_without_calculating_a_status(): void
    {
        $viewModel = $this->viewModel($this->resultPayload());

        $this->assertSame('Takeoff and Landing Report', $viewModel->tlrSourceLabel());
        $this->assertSame('TLR-30 SEQ-48273190 25MAY26 0115Z', $viewModel->tlrReportReference());
        $this->assertSame('KLAX', $viewModel->tlrAirport());
        $this->assertSame('25R', $viewModel->tlrPlannedRunway());
        $this->assertSame('18.0 °C', $viewModel->tlrOutsideAirTemperature());
        $this->assertSame('250M08', $viewModel->tlrWind());
        $this->assertSame('29.92 inHg', $viewModel->tlrQnh());
        $this->assertSame('15', $viewModel->tlrFlapSetting());
        $this->assertSame('No', $viewModel->tlrAntiIce());
        $this->assertSame('768,000 LB', $viewModel->tlrMaximumRunwayTakeoffWeight());
        $this->assertSame('766,000 LB', $viewModel->tlrMaximumFieldTakeoffWeight());
        $this->assertSame('612,400 LB', $viewModel->tlrPlannedTakeoffWeight());
        $this->assertSame('151 kt', $viewModel->tlrV1());
        $this->assertSame('158 kt', $viewModel->tlrRotateSpeed());
        $this->assertSame('164 kt', $viewModel->tlrV2());
        $this->assertSame(['32-41-03 - SOURCE BRAKE MESSAGE'], $viewModel->tlrWarnings());
    }

    #[Test]
    public function it_formats_source_qnh_hectopascals_without_converting_units(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['takeoffLandingReport']['qnhInchesMercury'] = null;
        $payload['flight_plan_data']['takeoffLandingReport']['qnhHectopascals'] = 1015;

        $this->assertSame('1015 hPa', $this->viewModel($payload)->tlrQnh());
    }

    #[Test]
    public function it_keeps_legitimate_zero_kilogram_ramp_fuel_distinct_from_sparse_overview_values(): void
    {
        $payload = $this->resultPayload();
        $payload['initial_altitude'] = null;
        $payload['flight_plan_data']['flightInit']['filedInitialAltitude'] = null;
        $payload['flight_plan_data']['etops'] = null;
        $payload['etps'] = [];
        $payload['eent_coordinates'] = null;
        $payload['eexp_coordinates'] = null;
        $payload['flight_plan_data']['schedule']['etdUtc'] = 'not-a-confirmed-utc-instant';
        $payload['flight_plan_data']['route']['alternate'] = null;
        $payload['flight_plan_data']['route']['distanceNauticalMiles'] = null;
        $payload['flight_plan_data']['fuelPlan'] = [
            'ramp' => ['amount' => 0.0, 'unit' => 'kg'],
            'taxi' => null,
            'takeoff' => null,
            'trip' => null,
            'contingency' => null,
            'alternate' => null,
            'finalReserve' => null,
            'estimatedLanding' => null,
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertNull($viewModel->alternate());
        $this->assertNull($viewModel->overviewEtdUtc());
        $this->assertNull($viewModel->overviewEtaUtc());
        $this->assertNull($viewModel->overviewInitialAltitude());
        $this->assertNull($viewModel->overviewRouteDistance());
        $this->assertSame([
            'value' => '0',
            'unit' => 'kg',
            'accessibleLabel' => 'Ramp fuel: 0 kilograms',
            'taxiLabel' => null,
        ], $viewModel->overviewRampFuel());
        $this->assertSame('0.0', $viewModel->maintenanceRampFuel());
        $this->assertSame('Estimated ramp fuel (1,000 KG)', $viewModel->maintenanceRampFuelLabel());
        $this->assertNull($viewModel->overviewSlotSummary());
        $this->assertNull($viewModel->overviewEtopsSummary());
    }

    #[Test]
    public function it_normalizes_numeric_regions_and_iso_country_codes_for_airport_display(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['route']['destinationAirport'] = [
            'icao' => 'KMIA',
            'iata' => 'MIA',
            'name' => 'Miami International Airport',
            'city' => 'Miami',
            'state' => '12',
            'country' => 'US',
        ];

        $viewModel = $this->viewModel($payload);

        $this->assertSame('Miami, United States', $viewModel->destinationAirport()['location']);
    }

    #[Test]
    public function it_classifies_normalized_route_tokens_for_display(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['route']['route'] = 'DCT OSUDO4A Q139 DSM/N0486F350 GETME';
        $payload['route'] = 'CONFLICTING LEGACY ROUTE';

        $viewModel = $this->viewModel($payload);

        $this->assertSame([
            ['value' => 'DCT', 'type' => RouteTokenType::DIRECT, 'class' => 'text-[#4A5568]/50 dark:text-slate-400'],
            ['value' => 'OSUDO4A', 'type' => RouteTokenType::FIX, 'class' => 'text-[#0B0E14] dark:text-slate-100'],
            ['value' => 'Q139', 'type' => RouteTokenType::AIRWAY, 'class' => 'font-bold text-[#1B365D] dark:text-sky-300'],
            ['value' => 'DSM/N0486F350', 'type' => RouteTokenType::SPEED, 'class' => 'text-amber-700 dark:text-amber-300'],
            ['value' => 'GETME', 'type' => RouteTokenType::FIX, 'class' => 'text-[#0B0E14] dark:text-slate-100'],
        ], $viewModel->routeTokens());
    }

    #[Test]
    public function it_adapts_normalized_etops_data_without_exposing_dtos_to_blade(): void
    {
        $viewModel = $this->viewModel($this->resultPayload());

        $this->assertTrue($viewModel->hasEtopsData());
        $this->assertSame('Yes', $viewModel->etopsApplicabilityLabel());
        $this->assertSame('ETOPS 180', $viewModel->etopsBadgeLabel());
        $this->assertSame([
            ['label' => 'EENT', 'coordinates' => 'N40 31.1 W131 22.6'],
            ['label' => 'EEXP', 'coordinates' => 'N45 19.3 E151 36.4'],
        ], $viewModel->etopsBoundaryPoints());
        $this->assertSame('KSFO-PACD', $viewModel->etps()[0]['airports']);
        $this->assertSame(['KSFO', 'PACD'], $viewModel->etpAirports($viewModel->etps()[0]));
        $this->assertSame(['KSFO', 'PACD'], $viewModel->etopsAlternates());
        $this->assertSame([[
            'name' => 'ALL ENGINE/DECOMPRESSION/LRC',
            'equalTimePointLabel' => 'ETP1',
        ]], $viewModel->etopsScenarios());
        $this->assertSame('N40 31.1 W131 22.6', $viewModel->eentCoordinates());
        $this->assertSame(FlightPlanTaskAvailability::Available, $viewModel->availabilityFor(FlightPlanTask::Etops));
    }

    #[Test]
    public function it_counts_equal_time_points_for_the_etops_task_badge(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['etops']['scenarios'] = [];

        $viewModel = $this->viewModel($payload);

        $this->assertSame(1, $viewModel->taskCounter(FlightPlanTask::Etops));
    }

    #[Test]
    public function it_keeps_notes_last_and_renders_their_neutral_counter_and_cards_in_source_order(): void
    {
        $viewModel = $this->viewModel($this->resultPayload());

        $this->assertSame(FlightPlanTask::Notes, $viewModel->tasks()[array_key_last($viewModel->tasks())]);
        $this->assertSame(2, $viewModel->taskCounter(FlightPlanTask::Notes));
        $this->assertSame(
            'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
            $viewModel->taskCounterColorClasses(FlightPlanTask::Notes),
        );
        $this->assertSame([
            'First dispatcher note.',
            "Second dispatcher note.\nAdditional detail.",
        ], $viewModel->dispatcherNotes());

        $html = $this->renderWorkspace($viewModel, FlightPlanTask::Notes);

        $this->assertStringContainsString('Notes: 2 notes', $html);
        $this->assertStringContainsString('whitespace-pre-wrap', $html);
        $this->assertLessThan(
            strpos($html, 'Second dispatcher note.'),
            strpos($html, 'First dispatcher note.'),
        );
        $this->assertStringNotContainsString('Note 1', $html);
    }

    #[Test]
    public function it_reports_missing_alternate_airport_details_without_losing_the_normalized_code(): void
    {
        $payload = $this->resultPayload();
        $payload['flight_plan_data']['route']['alternateAirport'] = null;

        $viewModel = $this->viewModel($payload);

        $this->assertSame('KRSW', $viewModel->alternate());
        $this->assertNull($viewModel->alternateAirport());
        $this->assertSame('Airport details unavailable.', $viewModel->alternateAirportFallback());
    }

    #[Test]
    public function it_renders_every_visible_task_from_the_normalized_contract(): void
    {
        $viewModel = $this->viewModel($this->resultPayload());

        foreach ($viewModel->tasks() as $task) {
            $html = $this->renderWorkspace($viewModel, $task);

            $this->assertStringContainsString(
                'wire:key="flight-plan-task-panel-'.$task->value.'"',
                $html,
            );

            $document = new \DOMDocument;
            @$document->loadHTML('<meta charset="utf-8">'.$html);
            $xpath = new \DOMXPath($document);
            $summaryButtons = $xpath->query('//nav[@aria-labelledby="flight-plan-task-navigation-heading"]//button[@aria-label="CKS241 · PANC → KMIA, back to release summary"]');

            $this->assertCount(1, $summaryButtons, $task->value);
            $summaryButton = $summaryButtons->item(0);
            $this->assertInstanceOf(\DOMElement::class, $summaryButton, $task->value);
            $this->assertFalse($summaryButton->hasAttribute('hidden'), $task->value);
            $this->assertFalse($summaryButton->hasAttribute('x-bind:hidden'), $task->value);
        }
    }

    /** @param array<string, mixed> $payload */
    private function viewModel(array $payload): FlightReleasePageViewModel
    {
        $pageData = app(BuildFlightPlanPageData::class)->handle($payload);
        $this->assertNotNull($pageData);

        return app(FlightReleasePageViewModelFactory::class)->make($pageData);
    }

    private function renderWorkspace(FlightReleasePageViewModel $model, FlightPlanTask $activeTask): string
    {
        return Blade::render(
            '<x-flight-release.workspace :tasks="$tasks" :active-task="$activeTask" :model="$model" />',
            [
                'tasks' => $model->tasks(),
                'activeTask' => $activeTask,
                'model' => $model,
            ],
        );
    }

    /** @return array<string, mixed> */
    private function resultPayload(): array
    {
        return [
            'flight_plan_data' => [
                'identity' => [
                    'flightNumber' => 'CKS241',
                    'tripNumber' => null,
                    'recallNumber' => null,
                    'aircraftType' => 'B777-200F',
                    'tailNumber' => 'N774CK',
                    'flightDate' => '2026-05-25',
                    'releaseRevision' => null,
                ],
                'schedule' => [
                    'etdUtc' => null,
                    'etaUtc' => null,
                    'blockDuration' => '07h12m',
                    'reportTimeUtc' => null,
                    'dutyEndUtc' => null,
                    'slotTimesUtc' => [],
                ],
                'route' => [
                    'departure' => 'PANC',
                    'destination' => 'KMIA',
                    'alternate' => 'KRSW',
                    'departureAirport' => [
                        'icao' => 'PANC',
                        'iata' => 'ANC',
                        'name' => 'Ted Stevens Anchorage International Airport',
                        'city' => 'Anchorage',
                        'state' => 'Alaska',
                        'country' => 'United States',
                    ],
                    'destinationAirport' => null,
                    'alternateAirport' => null,
                    'route' => 'DCT TEST',
                    'departureRunway' => '25R',
                    'arrivalRunway' => '27',
                    'departureSid' => 'SUMMR2',
                    'arrivalStar' => 'FROGZ5',
                    'distanceNauticalMiles' => 4000,
                ],
                'fuelPlan' => null,
                'maintenanceLog' => [
                    'sectionPresent' => true,
                    'items' => [
                        [
                            'type' => 'MEL',
                            'number' => '28-22-01',
                            'description' => 'Center tank override pump inoperative.',
                            'reference' => '1042',
                            'status' => 'OPEN',
                            'limitations' => null,
                            'procedures' => null,
                        ],
                        [
                            'type' => 'CDL',
                            'number' => '52-10-02',
                            'description' => 'Forward cargo door fairing segment missing.',
                            'reference' => null,
                            'status' => 'DEFERRED',
                            'limitations' => 'Source-listed limitation.',
                            'procedures' => 'Source-listed procedure.',
                        ],
                    ],
                ],
                'takeoffLandingReport' => [
                    'sectionPresent' => true,
                    'sourceType' => 'takeoff_landing_report',
                    'reportReference' => 'TLR-30 SEQ-48273190 25MAY26 0115Z',
                    'airport' => 'KLAX',
                    'plannedRunway' => '25R',
                    'outsideAirTemperatureCelsius' => 18.0,
                    'wind' => '250M08',
                    'qnhInchesMercury' => 29.92,
                    'qnhHectopascals' => null,
                    'maximumRunwayTakeoffWeight' => ['amount' => 768000, 'unit' => 'lb'],
                    'flapSetting' => '15',
                    'antiIce' => false,
                    'v1Knots' => 151,
                    'rotateKnots' => 158,
                    'v2Knots' => 164,
                    'plannedTakeoffWeight' => ['amount' => 612400, 'unit' => 'lb'],
                    'maximumFieldTakeoffWeight' => ['amount' => 766000, 'unit' => 'lb'],
                    'sourceWarnings' => ['32-41-03 - SOURCE BRAKE MESSAGE'],
                ],
                'flightInit' => [
                    'sectionPresent' => true,
                    'acarsInitDate' => null,
                    'filedInitialAltitude' => [
                        'value' => 33000,
                        'unit' => 'feet',
                        'isFlightLevel' => true,
                    ],
                    'fmsInitialAltitude' => [
                        'value' => 29000,
                        'unit' => 'feet',
                        'isFlightLevel' => true,
                    ],
                ],
                'etops' => [
                    'sectionPresent' => true,
                    'applicability' => 'confirmed_etops',
                    'ratingMinutes' => 180,
                    'entryPoint' => [
                        'label' => 'EENT',
                        'coordinate' => ['latitude' => 'N40 31.1', 'longitude' => 'W131 22.6'],
                        'sequence' => 0,
                    ],
                    'exitPoint' => [
                        'label' => 'EEXP',
                        'coordinate' => ['latitude' => 'N45 19.3', 'longitude' => 'E151 36.4'],
                        'sequence' => 2,
                    ],
                    'equalTimePoints' => [[
                        'label' => 'ETP1',
                        'coordinate' => ['latitude' => 'N45 43.7', 'longitude' => 'W143 53.1'],
                        'sequence' => 1,
                        'firstAlternate' => 'KSFO',
                        'secondAlternate' => 'PACD',
                    ]],
                    'alternates' => [],
                    'scenarios' => [[
                        'name' => 'ALL ENGINE/DECOMPRESSION/LRC',
                        'equalTimePointLabel' => 'ETP1',
                        'diversion' => null,
                        'criticalFuel' => null,
                        'remarks' => null,
                    ]],
                ],
                'dispatcherNotes' => [
                    ['text' => 'First dispatcher note.'],
                    ['text' => "Second dispatcher note.\nAdditional detail."],
                ],
                'crewMembers' => [[
                    'name' => 'Alex Morgan',
                    'role' => 'CP',
                    'base' => 'YIP',
                ]],
            ],
        ];
    }
}
