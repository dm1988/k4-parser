<?php

namespace Tests\Feature;

use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleTrip;
use App\Models\User;
use App\Services\PilotSchedule\DutyLegLinker;
use App\Services\PilotSchedule\ScheduleCompliance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutyLegLinkerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_leg_links_to_the_owners_duty_that_contains_its_departure(): void
    {
        $user = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($user)->create(['kind' => ScheduleActivityKind::FlightDuty, 'starts_at' => '2026-12-03 14:00:00', 'ends_at' => '2026-12-03 22:00:00']);
        $inside = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 15:00:00']);
        $atRelease = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '256', 'scheduled_departure_at' => '2026-12-03 22:00:00']);
        $after = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '257', 'scheduled_departure_at' => '2026-12-03 23:00:00']);
        ScheduleActivity::factory()->allDayReserve('2026-12-03')->for($user)->create();
        ScheduleActivity::factory()->create(['starts_at' => '2026-12-03 22:30:00', 'ends_at' => '2026-12-04 06:00:00']);

        $changed = app(DutyLegLinker::class)->linkAround($user, [$this->span('2026-12-03 00:00', '2026-12-04 00:00')]);

        $this->assertSame(2, $changed);
        $this->assertSame($duty->id, $inside->fresh()->schedule_activity_id);
        $this->assertSame($duty->id, $atRelease->fresh()->schedule_activity_id);
        $this->assertNull($after->fresh()->schedule_activity_id);
        $this->assertSame([$inside->id, $atRelease->id], $duty->legs()->pluck('id')->all());
    }

    public function test_trips_decide_between_overlapping_duties_and_an_ambiguous_leg_stays_unlinked(): void
    {
        $user = User::factory()->create();
        $tripA = ScheduleTrip::factory()->for($user)->create();
        $tripB = ScheduleTrip::factory()->for($user)->create();
        $dutyA = ScheduleActivity::factory()->for($user)->create(['schedule_trip_id' => $tripA->id]);
        ScheduleActivity::factory()->for($user)->create(['schedule_trip_id' => $tripB->id]);
        $onTripA = PilotFlightLeg::factory()->for($user)->create(['schedule_trip_id' => $tripA->id]);
        $withoutTrip = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '256']);
        $otherTrip = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '257', 'schedule_trip_id' => ScheduleTrip::factory()->for($user)->create()->id]);

        app(DutyLegLinker::class)->linkAround($user, [$this->span('2026-12-03 00:00', '2026-12-04 00:00')]);

        $this->assertSame($dutyA->id, $onTripA->fresh()->schedule_activity_id);
        $this->assertNull($withoutTrip->fresh()->schedule_activity_id);
        $this->assertNull($otherTrip->fresh()->schedule_activity_id);

        $findings = app(ScheduleCompliance::class)->evaluate($user, $withoutTrip->fresh(), []);
        $this->assertSame('Insufficient data', collect($findings)->firstWhere('rule', 'FAR / CBA · Duty and rest')['status']);
    }

    public function test_full_leg_containment_resolves_overlapping_departure_windows(): void
    {
        $pilot = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($pilot)->create();
        ScheduleActivity::factory()->for($pilot)->create(['ends_at' => '2026-12-03 16:00']);
        $leg = PilotFlightLeg::factory()->for($pilot)->create();
        app(DutyLegLinker::class)->linkAround($pilot, [DutyLegLinker::interval($leg)]);
        $this->assertSame($duty->id, $leg->fresh()->schedule_activity_id);
    }

    public function test_cancelled_legs_and_cancelled_duties_are_never_linked(): void
    {
        $user = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($user)->create();
        $cancelledLeg = PilotFlightLeg::factory()->for($user)->cancelled()->create(['schedule_activity_id' => $duty->id]);
        $leg = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '256']);
        $duty->update(['disposition' => ScheduleDisposition::Cancelled]);

        app(DutyLegLinker::class)->linkAround($user, [$this->span('2026-12-03 00:00', '2026-12-04 00:00')]);

        $this->assertNull($cancelledLeg->fresh()->schedule_activity_id);
        $this->assertNull($leg->fresh()->schedule_activity_id);
    }

    public function test_a_duty_that_moves_releases_the_legs_it_no_longer_contains(): void
    {
        $user = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($user)->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['schedule_activity_id' => $duty->id]);
        $duty->update(['starts_at' => '2026-12-05 14:00:00', 'ends_at' => '2026-12-05 22:00:00', 'service_date' => '2026-12-05']);

        app(DutyLegLinker::class)->linkAround($user, [$this->span('2026-12-05 14:00', '2026-12-05 22:00')]);

        $this->assertNull($leg->fresh()->schedule_activity_id);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function span(string $from, string $to): array
    {
        return [CarbonImmutable::parse($from, 'UTC'), CarbonImmutable::parse($to, 'UTC')];
    }
}
