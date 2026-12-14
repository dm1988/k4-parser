<?php

namespace Tests\Unit\Services\FlightPlan;

use App\DTOs\FuelPlanData;
use App\Services\FlightPlan\CalculateFmsReserveFuel;
use App\ValueObjects\FuelQuantity;
use PHPUnit\Framework\TestCase;

class CalculateFmsReserveFuelTest extends TestCase
{
    public function test_it_adds_the_aircraft_additive_to_alternate_burn_in_pounds(): void
    {
        $result = (new CalculateFmsReserveFuel)->handle(
            FuelQuantity::pounds(5600),
            FuelQuantity::pounds(8000),
        );

        $this->assertSame(13600.0, $result['quantity']?->amount);
        $this->assertSame('lb', $result['quantity']->unit);
        $this->assertNull($result['unavailableReason']);
    }

    public function test_it_converts_kilograms_before_adding_the_pound_additive(): void
    {
        $result = (new CalculateFmsReserveFuel)->handle(
            FuelQuantity::kilograms(1000),
            FuelQuantity::pounds(8000),
        );

        $this->assertEqualsWithDelta(10204.62262185, $result['quantity']?->amount, 0.00001);
        $this->assertSame('lb', $result['quantity']?->unit);
    }

    public function test_it_preserves_an_explicit_zero_alternate_burn(): void
    {
        $result = (new CalculateFmsReserveFuel)->handle(
            FuelQuantity::pounds(0),
            FuelQuantity::pounds(8000),
        );

        $this->assertSame(8000.0, $result['quantity']?->amount);
        $this->assertNull($result['unavailableReason']);
    }

    public function test_it_reports_missing_required_inputs_without_treating_them_as_zero(): void
    {
        $calculator = new CalculateFmsReserveFuel;

        $missingAlternate = $calculator->handle(null, FuelQuantity::pounds(8000));
        $missingAdditive = $calculator->handle(FuelQuantity::pounds(5600), null);

        $this->assertNull($missingAlternate['quantity']);
        $this->assertSame(FuelPlanData::MISSING_ALTERNATE_BURN, $missingAlternate['unavailableReason']);
        $this->assertNull($missingAdditive['quantity']);
        $this->assertSame(FuelPlanData::MISSING_AIRCRAFT_ADDITIVE, $missingAdditive['unavailableReason']);
    }
}
