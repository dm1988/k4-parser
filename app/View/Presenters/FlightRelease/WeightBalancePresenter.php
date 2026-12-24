<?php

namespace App\View\Presenters\FlightRelease;

use App\DTOs\WeightBalance\WeightBalanceFieldData;
use App\Enums\WeightBalanceComparisonTone;
use App\View\Models\FlightPlanPageData;
use App\View\Models\FlightRelease\WeightBalanceFieldViewModel;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

final readonly class WeightBalancePresenter
{
    public function __construct(private ?FlightPlanPageData $pageData) {}

    /** @return list<array{label: string, description: string, fields: list<WeightBalanceFieldViewModel>}> */
    public function groups(): array
    {
        $weightBalance = $this->pageData?->weightBalance();
        $release = $this->pageData?->flightPlan->weightBalance;

        if ($weightBalance === null || $release === null) {
            return [];
        }

        return [
            [
                'label' => 'Base & Payload',
                'description' => 'Operating weight plus payload establishes planned zero-fuel weight.',
                'fields' => [
                    $this->field(
                        'Zero-fuel weight',
                        $weightBalance->plannedZeroFuelWeight, $release->plannedZeroFuelWeight,
                        comparesToLimit: true,
                        integratesLimitInProgress: true,
                    ),
                    $this->field('Basic operating weight', $weightBalance->basicOperatingWeight, $release->basicOperatingWeight),
                    $this->field('Payload', $weightBalance->plannedPayload, $release->plannedPayload),
                ],
            ],
            [
                'label' => 'Departure',
                'description' => 'Ramp, fuel, and takeoff values for departure review.',
                'fields' => [
                    $this->field(
                        'Ramp weight',
                        $weightBalance->plannedRampWeight, $release->plannedRampWeight,
                        comparesToLimit: true,
                        integratesLimitInProgress: true,
                    ),
                    $this->field(
                        'Takeoff gross weight',
                        $weightBalance->plannedTakeoffGrossWeight, $release->plannedTakeoffGrossWeight,
                        comparesToLimit: true,
                        integratesLimitInProgress: true,
                    ),
                    $this->field('Takeoff fuel', $weightBalance->plannedTakeoffFuel, $release->plannedTakeoffFuel),
                ],
            ],
            [
                'label' => 'Arrival',
                'description' => 'Estimated landing mass from the release source.',
                'fields' => [
                    $this->field(
                        'Estimated landing weight',
                        $weightBalance->plannedEstimatedLandingWeight, $release->plannedEstimatedLandingWeight,
                        comparesToLimit: true,
                        integratesLimitInProgress: true,
                    ),
                ],
            ],
        ];
    }

    public function operationalAlertCount(): int
    {
        return count(array_filter(
            $this->comparisonTones(),
            static fn (WeightBalanceComparisonTone $tone): bool => $tone->isOperationalAlert(),
        ));
    }

    public function operationalAlertCountLabel(): string
    {
        $count = $this->operationalAlertCount();

        return $count.' operational weight '.($count === 1 ? 'alert' : 'alerts');
    }

    public function operationalAlertCardClasses(): ?string
    {
        return $this->operationalAlertTone()?->overviewCardClasses();
    }

    /**
     * Accounts for every counted alert, most severe first, for example "2 near limit, 2 heavy".
     */
    public function operationalAlertSummary(): ?string
    {
        $summaryParts = [];

        foreach ([
            'over limit' => WeightBalanceComparisonTone::Exceeded,
            'near limit' => WeightBalanceComparisonTone::Caution,
            'heavy' => WeightBalanceComparisonTone::Heavy,
        ] as $condition => $tone) {
            $count = $this->comparisonToneCount($tone);

            if ($count > 0) {
                $summaryParts[] = $count.' '.$condition;
            }
        }

        return $summaryParts === [] ? null : implode(', ', $summaryParts);
    }

    public function operationalAlertTone(): ?WeightBalanceComparisonTone
    {
        $highestTone = null;

        foreach ($this->comparisonTones() as $tone) {
            if (! $tone->isOperationalAlert()) {
                continue;
            }

            if ($highestTone === null || $tone->severity() > $highestTone->severity()) {
                $highestTone = $tone;
            }
        }

        return $highestTone;
    }

    /** @return list<WeightBalanceComparisonTone> */
    private function comparisonTones(): array
    {
        $tones = [];

        foreach ($this->groups() as $group) {
            foreach ($group['fields'] as $field) {
                $tone = $field->comparisonTone();

                if ($tone !== null) {
                    $tones[] = $tone;
                }
            }
        }

        return $tones;
    }

    private function comparisonToneCount(WeightBalanceComparisonTone $comparisonTone): int
    {
        return count(array_filter(
            $this->comparisonTones(),
            static fn (WeightBalanceComparisonTone $tone): bool => $tone === $comparisonTone,
        ));
    }

    private function field(
        string $label,
        WeightBalanceFieldData $field,
        WeightBalanceFieldData $releaseField,
        bool $comparesToLimit = false,
        bool $integratesLimitInProgress = false,
    ): WeightBalanceFieldViewModel {
        return new WeightBalanceFieldViewModel(
            label: $label,
            field: $field,
            comparesToLimit: $comparesToLimit,
            integratesLimitInProgress: $integratesLimitInProgress,
            releaseField: $releaseField,
        );
    }

    /**
     * Explains the adjusted figures when the pilot entered a ramp fuel that differs from the plan.
     */
    public function userRampFuelNote(): ?string
    {
        $difference = $this->pageData?->userRampFuelDifference();
        $userRampFuel = $this->pageData?->userRampFuel;

        if ($difference === null || $difference === 0 || $userRampFuel === null) {
            return null;
        }

        return 'Ramp, takeoff and landing weights include your '.$userRampFuel->format().' ramp fuel ('
            .($difference > 0 ? '+' : '−').Number::format(abs($difference)).' '.Str::upper($userRampFuel->unit)
            .' vs planned). Zero-fuel weight is unchanged, and the extra fuel is assumed to be carried to landing.';
    }
}
