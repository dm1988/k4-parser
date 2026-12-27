<?php

namespace App\View\Models;

use App\DTOs\DispatcherNoteData;
use App\Enums\EtopsApplicability;
use App\Enums\FlightPlanTask;
use App\Enums\FlightPlanTaskAvailability;
use App\Enums\FlightType;
use App\Enums\MaintenanceListingStatus;
use App\Enums\OperationsSpecification;
use App\Enums\ReleaseStatus;
use App\Enums\RouteTokenType;
use App\Enums\TaskTone;
use App\View\Models\FlightRelease\WeightBalanceFieldViewModel;
use App\View\Presenters\FlightRelease\CrewPresenter;
use App\View\Presenters\FlightRelease\EtopsPresenter;
use App\View\Presenters\FlightRelease\FlightInitPresenter;
use App\View\Presenters\FlightRelease\FuelPresenter;
use App\View\Presenters\FlightRelease\MaintenancePresenter;
use App\View\Presenters\FlightRelease\RoutePresenter;
use App\View\Presenters\FlightRelease\SchedulePresenter;
use App\View\Presenters\FlightRelease\TakeoffLandingReportPresenter;
use App\View\Presenters\FlightRelease\WeatherPresenter;
use App\View\Presenters\FlightRelease\WeightBalancePresenter;
use Illuminate\Support\Str;

readonly class FlightReleasePageViewModel
{
    public function __construct(
        public ?FlightPlanPageData $pageData,
        private EtopsPresenter $etopsPresenter,
        private SchedulePresenter $schedulePresenter,
        private FuelPresenter $fuelPresenter,
        private RoutePresenter $routePresenter,
        private FlightInitPresenter $flightInitPresenter,
        private MaintenancePresenter $maintenancePresenter,
        private CrewPresenter $crewPresenter,
        private WeatherPresenter $weatherPresenter,
        private TakeoffLandingReportPresenter $takeoffLandingReportPresenter,
        private WeightBalancePresenter $weightBalancePresenter,
    ) {}

    public function hasFlightPlan(): bool
    {
        return $this->pageData !== null;
    }

    public function isPreliminary(): bool
    {
        return $this->pageData?->flightPlan->releaseStatus->status === ReleaseStatus::Preliminary;
    }

    /** @return array{preliminary: bool, label: ?string, warning: ?string} */
    public function releaseStatusDisplay(): array
    {
        return $this->pageData?->flightPlan->releaseStatus->display()
            ?? ['preliminary' => false, 'label' => null, 'warning' => null];
    }

    public function showOverviewWeightAndFuel(): bool
    {
        return ! $this->isPreliminary();
    }

    public function hasPreliminaryPlanningData(FlightPlanTask $task): bool
    {
        return $this->isPreliminary() && in_array($task, [
            FlightPlanTask::Fms,
            FlightPlanTask::FlightInit,
            FlightPlanTask::Envelope,
            FlightPlanTask::MaintenanceLog,
            FlightPlanTask::FuelScore,
            FlightPlanTask::WeightAndBalance,
            FlightPlanTask::Etops,
        ], true);
    }

    public function flightType(): FlightType
    {
        return $this->routePresenter->flightType();
    }

    /** @return list<FlightPlanTask> */
    public function tasks(): array
    {
        $reviewTask = FlightPlanTask::ReviewMelCdl;
        $notesTask = FlightPlanTask::Notes;
        $tasks = array_values(array_filter(
            FlightPlanTask::cases(),
            fn (FlightPlanTask $task): bool => ! in_array($task, [$reviewTask, $notesTask], true)
                && $this->isTaskVisible($task),
        ));

        if ($this->maintenanceItemCount() === 0) {
            return [...$tasks, $reviewTask, $notesTask];
        }

        return [
            FlightPlanTask::Overview,
            $reviewTask,
            ...array_values(array_filter(
                $tasks,
                static fn (FlightPlanTask $task): bool => $task !== FlightPlanTask::Overview,
            )),
            $notesTask,
        ];
    }

    public function isTaskVisible(FlightPlanTask $task): bool
    {
        return match ($task) {
            FlightPlanTask::SlotTimes => $this->hasSlotTimes(),
            FlightPlanTask::Etops => $this->availabilityFor($task) !== FlightPlanTaskAvailability::NotPresent,
            default => true,
        };
    }

    public function shouldShowEtopsOverviewCard(): bool
    {
        return $this->etopsApplicability() === EtopsApplicability::ConfirmedEtops;
    }

    public function etopsApplicability(): EtopsApplicability
    {
        return $this->etopsPresenter->applicability();
    }

    public function operationsSpecification(): OperationsSpecification
    {
        return $this->pageData?->flightPlan->releaseAuthorization->operationsSpecification
            ?? OperationsSpecification::Unknown;
    }

    public function b44BadgeLabel(): ?string
    {
        return $this->operationsSpecification() === OperationsSpecification::B44 ? 'B44' : null;
    }

    public function taskCounter(FlightPlanTask $task): ?int
    {
        return match ($task) {
            FlightPlanTask::ReviewMelCdl => $this->maintenanceItemStatus() === MaintenanceListingStatus::NotPresent
                ? null
                : $this->maintenanceItemCount(),
            FlightPlanTask::SlotTimes => count($this->slotTimes()),
            FlightPlanTask::Etops => count($this->etps()),
            FlightPlanTask::WeightAndBalance => $this->weightBalancePresenter->operationalAlertCount() ?: null,
            FlightPlanTask::Notes => count($this->dispatcherNotes()),
            default => null,
        };
    }

    public function taskCounterColorClasses(FlightPlanTask $task): ?string
    {
        return match ($task) {
            FlightPlanTask::ReviewMelCdl => $this->maintenancePresenter->counterBadgeColor(),
            FlightPlanTask::WeightAndBalance => $this->weightBalancePresenter->operationalAlertTone()?->badgeClasses(),
            FlightPlanTask::Notes => 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
            default => null,
        };
    }

    /** @return list<string> */
    public function dispatcherNotes(): array
    {
        return array_map(
            static fn (DispatcherNoteData $note): string => $note->text,
            $this->pageData?->flightPlan->dispatcherNotes ?? [],
        );
    }

    public function hasSlotTimes(): bool
    {
        return $this->slotTimes() !== [];
    }

    public function flightNumber(): ?string
    {
        return $this->pageData?->flightPlan->identity->flightNumber;
    }

    /**
     * The flight number and route on one line, for the sticky task bar once the release header scrolls away.
     */
    public function stickyFlightSummary(): string
    {
        $route = implode(' → ', array_filter(
            [$this->departure(), $this->destination()],
            fn (string $airport): bool => $airport !== '',
        ));

        return implode(' · ', array_filter(
            [$this->flightNumber(), $route],
            fn (?string $part): bool => $part !== null && $part !== '',
        ));
    }

    /**
     * The browser tab title for a task page: the task, then the flight number when the release has one.
     */
    public function pageTitle(FlightPlanTask $task): string
    {
        return implode(' · ', array_filter(
            [$task->label(), $this->flightNumber()],
            fn (?string $part): bool => $part !== null && $part !== '',
        ));
    }

    public function flightDate(): ?string
    {
        return $this->pageData?->flightPlan->identity->flightDate?->format('M j, Y');
    }

    public function envelopeDate(): ?string
    {
        return $this->pageData?->flightPlan->identity->flightDate?->format('n/j/Y');
    }

    public function aircraftType(): ?string
    {
        return $this->pageData?->flightPlan->identity->aircraftType;
    }

    public function tailNumber(): ?string
    {
        return $this->pageData?->flightPlan->identity->tailNumber;
    }

    public function tripNumber(): ?string
    {
        return $this->pageData?->flightPlan->identity->tripNumber;
    }

    public function recallNumber(): ?string
    {
        $recallNumber = $this->pageData?->flightPlan->identity->recallNumber;

        return is_string($recallNumber) && strlen($recallNumber) === 5 && ctype_digit($recallNumber)
            ? $recallNumber
            : null;
    }

    public function etdUtc(): ?string
    {
        return $this->schedulePresenter->etdUtc();
    }

    public function etaUtc(): ?string
    {
        return $this->schedulePresenter->etaUtc();
    }

    public function releaseRevision(): ?string
    {
        return $this->pageData?->flightPlan->identity->releaseRevision;
    }

    public function overviewEtdUtc(): ?string
    {
        return $this->schedulePresenter->overviewEtdUtc();
    }

    public function overviewEtaUtc(): ?string
    {
        return $this->schedulePresenter->overviewEtaUtc();
    }

    public function releaseHeaderDepartureDate(): ?string
    {
        return $this->schedulePresenter->departureDate($this->flightDate());
    }

    public function releaseHeaderDepartureTime(): ?string
    {
        return $this->schedulePresenter->departureTime();
    }

    public function releaseHeaderArrivalDate(): ?string
    {
        return $this->schedulePresenter->arrivalDate();
    }

    public function releaseHeaderArrivalTime(): ?string
    {
        return $this->schedulePresenter->arrivalTime();
    }

    public function overviewInitialAltitude(): ?string
    {
        return $this->routePresenter->overviewInitialAltitude();
    }

    public function overviewRouteDistance(): ?string
    {
        return $this->routePresenter->overviewDistance();
    }

    /** @return array{value: string, unit: string, accessibleLabel: string, taxiLabel: ?string}|null */
    public function overviewRampFuel(): ?array
    {
        return $this->fuelPresenter->overviewRampFuel();
    }

    /** @return array{value: string, unit: string, accessibleLabel: string, takeoffLabel: ?string}|null */
    public function overviewUserRampFuel(): ?array
    {
        return $this->fuelPresenter->userRampFuel();
    }

    public function overviewUserRampFuelEntry(): string
    {
        return $this->fuelPresenter->userRampFuelEntry();
    }

    public function overviewUserRampFuelUnit(): ?string
    {
        return $this->fuelPresenter->userRampFuelUnit();
    }

    /** @return list<string> */
    public function overviewUserRampFuelCautions(): array
    {
        return $this->fuelPresenter->userRampFuelCautions();
    }

    public function overviewWeightBalanceAlertCount(): int
    {
        return $this->weightBalancePresenter->operationalAlertCount();
    }

    public function overviewWeightBalanceAlertCountLabel(): string
    {
        return $this->weightBalancePresenter->operationalAlertCountLabel();
    }

    public function overviewWeightBalanceAlertCardClasses(): ?string
    {
        return $this->weightBalancePresenter->operationalAlertCardClasses();
    }

    public function overviewWeightBalanceAlertSummary(): ?string
    {
        return $this->weightBalancePresenter->operationalAlertSummary();
    }

    public function hasOverviewWeightBalanceAlerts(): bool
    {
        return $this->overviewWeightBalanceAlertCount() > 0;
    }

    public function overviewSlotSummary(): ?string
    {
        return $this->schedulePresenter->overviewSlotSummary();
    }

    public function overviewSlotCount(): ?int
    {
        return $this->schedulePresenter->overviewSlotCount();
    }

    public function overviewSlotLabel(): string
    {
        return $this->schedulePresenter->overviewSlotLabel();
    }

    /** @return list<string> */
    public function overviewSlotTimes(): array
    {
        return $this->schedulePresenter->overviewSlotTimes();
    }

    /** @return list<string> */
    public function overviewSlotAlerts(): array
    {
        return $this->schedulePresenter->overviewSlotAlerts();
    }

    public function overviewSlotCardClasses(): ?string
    {
        return $this->schedulePresenter->overviewSlotCardClasses();
    }

    /** @return list<array{direction: string, airport: string, date: string, time: string, sourceTime: string, timeBasis: string, tolerance: ?string, window: ?string, comparisonHeading: ?string, plannedTime: ?string, comparison: ?string, plannedPosition: ?float, buffer: ?string, bufferBasis: string, alert: ?string, alertDetail: ?string}> */
    public function slotTimes(): array
    {
        return $this->schedulePresenter->slotTimes();
    }

    public function slotSourceText(): ?string
    {
        return $this->schedulePresenter->slotSourceText();
    }

    public function overviewEtopsSummary(): ?string
    {
        return $this->etopsPresenter->overviewSummary();
    }

    public function overviewEtpCount(): ?int
    {
        return $this->etopsPresenter->overviewEqualTimePointCount();
    }

    public function overviewEtpCountLabel(): ?string
    {
        $count = $this->overviewEtpCount();

        return $count === null ? null : $count.' ETP '.Str::plural('point', $count);
    }

    public function overviewEtopsRatingMinutes(): ?int
    {
        return $this->etopsPresenter->overviewRatingMinutes();
    }

    public function overviewEtopsTime(): ?string
    {
        return $this->etopsPresenter->overviewRating();
    }

    public function fmsDistanceToDestination(): ?string
    {
        return $this->overviewRouteDistance();
    }

    public function fmsAlternateBurn(): ?string
    {
        return $this->fuelPresenter->alternateBurn();
    }

    public function fmsReserveFuel(): ?string
    {
        return $this->fuelPresenter->fmsReserve();
    }

    /** @return list<array{label: string, value: ?string, unit: ?string}> */
    public function fuelScoreFields(): array
    {
        return $this->fuelPresenter->fields();
    }

    /**
     * @return list<array{identifier: string, displayLabel: string, kind: string, isEtopsBoundary: bool, legDurationMinutes: ?int, cumulativeDurationMinutes: ?int, remainingFuel: ?string, remainingFuelCalculated: bool}>
     */
    public function fuelScoreWaypoints(): array
    {
        return $this->fuelPresenter->waypoints();
    }

    /** @return list<array{label: string, value: ?string, emptyText?: string}> */
    public function fmsFields(): array
    {
        if ($this->pageData === null) {
            return [];
        }

        return [
            ['label' => 'AC Type', 'value' => $this->aircraftType()],
            ['label' => 'Flight Number', 'value' => $this->flightNumber()],
            ['label' => 'Recall Number', 'value' => $this->recallNumber()],
            ['label' => 'Alternate', 'value' => $this->alternate()],
            ['label' => 'Distance to Destination', 'value' => $this->fmsDistanceToDestination()],
            ['label' => 'Alternate airport burn', 'value' => $this->fmsAlternateBurn()],
            ['label' => 'FMS reserve fuel', 'value' => $this->fmsReserveFuel(), 'emptyText' => $this->fuelPresenter->fmsReserveEmptyText()],
            ['label' => 'FMS initial altitude', 'value' => $this->fmsInitialAltitude()],
            ['label' => 'Cost Index', 'value' => $this->fmsCostIndex()],
        ];
    }

    private function fmsCostIndex(): ?string
    {
        $costIndex = $this->pageData?->flightPlan->fuelPlan?->costIndex;

        return $costIndex === null ? null : (string) $costIndex;
    }

    public function hasGeneralDeclaration(): bool
    {
        return $this->pageData?->flightPlan->generalDeclaration->sectionPresent === true;
    }

    public function overviewGendecMessage(): string
    {
        if ($this->hasGeneralDeclaration()) {
            return 'GENDEC found in flight plan.';
        }

        return match ($this->flightType()) {
            FlightType::Domestic => 'Domestic flight: GENDEC likely not required',
            FlightType::International => 'GENDEC not found in flight plan. Verify against actual flight plan.',
            FlightType::Unknown => 'Flight type undetermined. GENDEC not found in flight plan. Verify against actual flight plan.',
        };
    }

    public function overviewGendecNeedsReview(): bool
    {
        return ! $this->hasGeneralDeclaration() && $this->flightType() !== FlightType::Domestic;
    }

    public function overviewGendecCardClasses(): ?string
    {
        return $this->overviewGendecNeedsReview()
            ? 'border-amber-500/30 border-l-4 border-l-amber-500 bg-amber-500/5 backdrop-blur dark:border-amber-400/30 dark:border-l-amber-400 dark:bg-amber-400/10'
            : null;
    }

    /**
     * @return list<array{label: string, availability: FlightPlanTaskAvailability, statusLabel?: string, tone?: TaskTone}>
     */
    public function overviewUnsupportedIndicators(): array
    {
        $raimSummary = $this->weatherRaimSummary();
        $indicators = [
            [
                'label' => 'Weather',
                'availability' => $this->weatherPresenter->hasAirportReports()
                    ? FlightPlanTaskAvailability::Available
                    : FlightPlanTaskAvailability::NotPresent,
            ],
            $raimSummary === null
                ? ['label' => 'RAIM', 'availability' => FlightPlanTaskAvailability::NotPresent]
                : ['label' => 'RAIM', 'availability' => FlightPlanTaskAvailability::Available, 'statusLabel' => $raimSummary, 'tone' => TaskTone::Neutral],
        ];

        if ($this->etopsApplicability() === EtopsApplicability::ConfirmedNonEtops) {
            array_unshift($indicators, [
                'label' => 'ETOPS',
                'availability' => FlightPlanTaskAvailability::NotPresent,
                'statusLabel' => 'Non ETOPS',
                'tone' => TaskTone::Neutral,
            ]);
        }

        return $indicators;
    }

    public function maintenanceEtopsLabel(): string
    {
        return $this->etopsPresenter->applicabilityLabel();
    }

    /**
     * @return list<array{role: string, airport: ?string, referenceLabel: string, metars: list<string>, tafs: list<array{segments: list<array{text: string, emphasis: ?string, label: ?string}>}>, earlierTafs: list<array{segments: list<array{text: string, emphasis: ?string, label: ?string}>}>, earlierTafsInEffect: bool, tafNotice: ?string}>
     */
    public function weatherAirportGroups(): array
    {
        return $this->weatherPresenter->airportGroups();
    }

    public function weatherRaim(): ?string
    {
        return $this->weatherPresenter->raim();
    }

    public function weatherRaimSummary(): ?string
    {
        return $this->weatherPresenter->raimSummary();
    }

    public function hasMaintenanceSection(): bool
    {
        return $this->maintenancePresenter->hasSection();
    }

    public function maintenanceRampFuel(): ?string
    {
        return $this->maintenancePresenter->rampFuel();
    }

    public function maintenanceDate(): ?string
    {
        return $this->maintenancePresenter->date();
    }

    public function maintenanceRampFuelLabel(): string
    {
        return $this->maintenancePresenter->rampFuelLabel();
    }

    public function maintenanceItemCountLabel(): string
    {
        return $this->maintenancePresenter->itemCountLabel();
    }

    public function maintenanceItemCount(): int
    {
        return $this->maintenancePresenter->itemCount();
    }

    public function maintenanceItemStatus(): MaintenanceListingStatus
    {
        return $this->maintenancePresenter->itemStatus();
    }

    public function overviewMelCdlStatus(): MaintenanceListingStatus
    {
        return $this->maintenancePresenter->melCdlStatus();
    }

    /** @return list<string> */
    public function maintenanceRelatedNotes(): array
    {
        return $this->maintenancePresenter->relatedNotes();
    }

    public function overviewMelCdlItemCount(): int
    {
        return $this->maintenancePresenter->melCdlItemCount();
    }

    public function hasOverviewMelCdlItems(): bool
    {
        return $this->overviewMelCdlItemCount() > 0;
    }

    public function overviewMelCdlItemCountLabel(): string
    {
        return $this->maintenancePresenter->melCdlItemCountLabel();
    }

    public function overviewMelCdlCardClasses(): ?string
    {
        return $this->maintenancePresenter->overviewCardClasses();
    }

    public function maintenanceTypeSummary(): ?string
    {
        return $this->maintenancePresenter->typeSummary();
    }

    public function maintenanceStatusSummary(): ?string
    {
        return $this->maintenancePresenter->statusSummary();
    }

    /** @return list<array{name: string, role: ?string, roleBadgeLabel: string, roleBadgeColor: string, details: ?string, employeeNumber: ?string, highMins: bool}> */
    public function crewMembers(): array
    {
        return $this->crewPresenter->maintenanceMembers();
    }

    public function flightInitEtdUtc(): ?string
    {
        return $this->flightInitPresenter->etdUtc();
    }

    public function flightInitRampFuel(): ?string
    {
        return $this->flightInitPresenter->rampFuel();
    }

    public function flightInitAcarsDate(): ?string
    {
        return $this->flightInitPresenter->acarsDate();
    }

    public function flightInitAlternateAirport(): ?string
    {
        return $this->flightInitPresenter->alternateAirport();
    }

    public function flightInitDuration(): ?string
    {
        return $this->flightInitPresenter->flightDuration();
    }

    /** @return list<array{id: string, label: string, value: ?string}> */
    public function flightInitFields(): array
    {
        return $this->flightInitPresenter->fields();
    }

    /** @return list<array{name: string, role: ?string, roleBadgeLabel: string, roleBadgeColor: string, details: ?string, employeeNumber: ?string, highMins: bool}> */
    public function flightInitCrewMembers(): array
    {
        return $this->crewPresenter->flightInitMembers();
    }

    /**
     * @return list<array{type: string, typeTitle: string, typeDescription: string, typeBadgeColor: string, number: string, description: string, reference: ?string, status: ?string, limitations: ?string, procedures: ?string, copyable: bool}>
     */
    public function maintenanceItems(): array
    {
        return $this->maintenancePresenter->items();
    }

    public function tlrSourceLabel(): string
    {
        return $this->takeoffLandingReportPresenter->sourceLabel();
    }

    public function tlrReportReference(): ?string
    {
        return $this->takeoffLandingReportPresenter->reportReference();
    }

    public function tlrAirport(): ?string
    {
        return $this->takeoffLandingReportPresenter->airport();
    }

    public function tlrPlannedRunway(): ?string
    {
        return $this->takeoffLandingReportPresenter->plannedRunway();
    }

    public function tlrOutsideAirTemperature(): ?string
    {
        return $this->takeoffLandingReportPresenter->outsideAirTemperature();
    }

    public function tlrWind(): ?string
    {
        return $this->takeoffLandingReportPresenter->wind();
    }

    public function tlrQnh(): ?string
    {
        return $this->takeoffLandingReportPresenter->qnh();
    }

    public function tlrFlapSetting(): ?string
    {
        return $this->takeoffLandingReportPresenter->flapSetting();
    }

    public function tlrAntiIce(): ?string
    {
        return $this->takeoffLandingReportPresenter->antiIce();
    }

    public function tlrMaximumRunwayTakeoffWeight(): ?string
    {
        return $this->takeoffLandingReportPresenter->maximumRunwayTakeoffWeight();
    }

    public function tlrMaximumFieldTakeoffWeight(): ?string
    {
        return $this->takeoffLandingReportPresenter->maximumFieldTakeoffWeight();
    }

    public function tlrPlannedTakeoffWeight(): ?string
    {
        return $this->takeoffLandingReportPresenter->plannedTakeoffWeight();
    }

    public function tlrV1(): ?string
    {
        return $this->takeoffLandingReportPresenter->v1();
    }

    public function tlrRotateSpeed(): ?string
    {
        return $this->takeoffLandingReportPresenter->rotateSpeed();
    }

    public function tlrV2(): ?string
    {
        return $this->takeoffLandingReportPresenter->v2();
    }

    /** @return list<string> */
    public function tlrWarnings(): array
    {
        return $this->takeoffLandingReportPresenter->warnings();
    }

    /** @return list<array{label: string, description: string, fields: list<WeightBalanceFieldViewModel>}> */
    public function weightBalanceGroups(): array
    {
        return $this->weightBalancePresenter->groups();
    }

    public function weightBalanceUserRampFuelNote(): ?string
    {
        return $this->weightBalancePresenter->userRampFuelNote();
    }

    public function departure(): string
    {
        return $this->routePresenter->departure();
    }

    public function destination(): string
    {
        return $this->routePresenter->destination();
    }

    public function alternate(): ?string
    {
        return $this->routePresenter->alternate();
    }

    public function alternateLabel(): string
    {
        return $this->routePresenter->alternateLabel();
    }

    /**
     * @return array{name: string, location: string, iata: string, icao: string}|null
     */
    public function departureAirport(): ?array
    {
        return $this->routePresenter->departureAirport();
    }

    /**
     * @return array{name: string, location: string, iata: string, icao: string}|null
     */
    public function destinationAirport(): ?array
    {
        return $this->routePresenter->destinationAirport();
    }

    /**
     * @return array{name: string, location: string, iata: string, icao: string}|null
     */
    public function alternateAirport(): ?array
    {
        return $this->routePresenter->alternateAirport();
    }

    public function alternateAirportFallback(): string
    {
        return $this->routePresenter->alternateAirportFallback();
    }

    public function filedInitialAltitude(): string
    {
        return $this->routePresenter->filedInitialAltitude();
    }

    public function fmsInitialAltitude(): string
    {
        return $this->routePresenter->fmsInitialAltitude();
    }

    public function departureRunway(): ?string
    {
        return $this->routePresenter->departureRunway();
    }

    public function arrivalRunway(): ?string
    {
        return $this->routePresenter->arrivalRunway();
    }

    public function departureSid(): ?string
    {
        return $this->routePresenter->departureSid();
    }

    public function arrivalStar(): ?string
    {
        return $this->routePresenter->arrivalStar();
    }

    public function hasPlannedRunways(): bool
    {
        return $this->routePresenter->hasPlannedRunways();
    }

    /**
     * @return list<array{label: string, airports: string, coordinates: string, scenario: string}>
     */
    public function etps(): array
    {
        return $this->etopsPresenter->criticalPoints();
    }

    public function etopsApplicabilityLabel(): string
    {
        return $this->etopsPresenter->applicabilityLabel();
    }

    /** @return list<array{label: string, coordinates: string}> */
    public function etopsBoundaryPoints(): array
    {
        return $this->etopsPresenter->boundaryPoints();
    }

    /** @return list<string> */
    public function etopsAlternates(): array
    {
        return $this->etopsPresenter->alternates();
    }

    /** @return list<array{name: string, equalTimePointLabel: ?string}> */
    public function etopsScenarios(): array
    {
        return $this->etopsPresenter->scenarios();
    }

    /**
     * @param  array{label: string, airports: string, coordinates: string, scenario: string}  $etp
     * @return list<string>
     */
    public function etpAirports(array $etp): array
    {
        return $this->etopsPresenter->airports($etp);
    }

    public function eentCoordinates(): ?string
    {
        return $this->etopsPresenter->entryCoordinates();
    }

    public function eexpCoordinates(): ?string
    {
        return $this->etopsPresenter->exitCoordinates();
    }

    public function hasEtopsData(): bool
    {
        return $this->etopsPresenter->hasData();
    }

    public function duration(): string
    {
        return $this->pageData?->flightPlan->schedule->blockDuration ?? '';
    }

    public function etopsBadgeLabel(): ?string
    {
        return $this->etopsPresenter->badgeLabel();
    }

    public function route(): string
    {
        return $this->routePresenter->route();
    }

    public function availabilityFor(FlightPlanTask $task): FlightPlanTaskAvailability
    {
        return $this->pageData?->availabilityFor($task) ?? FlightPlanTaskAvailability::NotPresent;
    }

    /** @return array<string, FlightPlanTaskAvailability> */
    public function taskAvailability(): array
    {
        return $this->pageData?->taskAvailability() ?? [];
    }

    /**
     * @return list<array{
     *     value: string,
     *     type: RouteTokenType,
     *     class: string
     * }>
     */
    public function routeTokens(): array
    {
        return $this->routePresenter->tokens();
    }
}
