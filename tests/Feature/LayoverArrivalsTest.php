<?php

namespace Tests\Feature;

use App\Actions\PilotSchedule\CorrectScheduleAssignment;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleCorrectionAction;
use App\Livewire\PilotSchedule;
use App\Livewire\ScheduleImportReview;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\PilotSchedule\SavedEventCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class LayoverArrivalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true, 'features.schedule_extractor.for_all_users' => true]);
    }

    public function test_a_layover_follows_a_later_arrival_from_a_newer_import(): void
    {
        $user = User::factory()->create();
        $this->importEvents($user, [$this->flight('2026-12-29T20:33:00Z'), $this->layover()]);

        $this->importEvents($user, [$this->flight('2026-12-29T20:50:00Z')]);

        $layover = $this->savedLayover($user);
        $this->assertSame('2026-12-29 20:50', $layover->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 20:30', $layover->ends_at->format('Y-m-d H:i'));
        $this->assertSame(2, $layover->revision);
        $this->assertNull($layover->corrected_fields);
        $this->assertSame(ScheduleCorrectionAction::LayoverStartMoved, $layover->corrections()->sole()->action);

        $details = app(SavedEventCard::class)->forAssignment($user, $layover)['details'];
        $this->assertSame('23:40h', $details['duration']);
        $this->assertArrayNotHasKey('layover_duration', $details);
        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertSee('20:50Z–Dec 30 20:30Z')->assertSee('23h 40m')
            ->assertSee('Moved to begin when the flight arrives: Start Dec 29 20:33Z → Dec 29 20:50Z');
    }

    public function test_a_layover_moves_to_the_next_day_when_the_arrival_passes_midnight(): void
    {
        $user = User::factory()->create();
        $this->importEvents($user, [$this->flight('2026-12-29T20:33:00Z'), $this->layover()]);

        $this->importEvents($user, [$this->flight('2026-12-30T00:15:00Z')]);

        $this->assertSame('2026-12-30', $this->savedLayover($user)->service_date->toDateString());
    }

    public function test_correcting_an_arrival_moves_the_layover_but_not_one_the_pilot_corrected(): void
    {
        $user = User::factory()->create();
        $this->importEvents($user, [$this->flight('2026-12-29T20:33:00Z'), $this->layover()]);

        $this->correctArrival($user, '2026-12-29T20:50');
        $layover = $this->savedLayover($user);
        $this->assertSame('20:50', $layover->starts_at->format('H:i'));

        app(CorrectScheduleAssignment::class)->handle($user, $layover, $layover->revision, ['starts_at' => '2026-12-29T20:55', 'ends_at' => '2026-12-30T20:30', 'station' => 'HKG']);
        $this->correctArrival($user, '2026-12-29T21:10');
        $this->assertSame('20:55', $this->savedLayover($user)->starts_at->format('H:i'));
    }

    public function test_a_layover_at_another_station_stays_where_it_is(): void
    {
        $user = User::factory()->create();
        $layover = $this->layover();
        $layover['metadata']['station'] = 'ICN';
        $this->importEvents($user, [$this->flight('2026-12-29T20:33:00Z'), $layover]);

        $this->importEvents($user, [$this->flight('2026-12-29T20:50:00Z')]);

        $this->assertSame('20:33', $this->savedLayover($user)->starts_at->format('H:i'));
    }

    private function correctArrival(User $user, string $arrival): void
    {
        $leg = $user->pilotFlightLegs()->sole();
        app(CorrectScheduleAssignment::class)->handle($user, $leg, $leg->revision, [
            'flight_designator' => $leg->flight_designator, 'origin' => $leg->origin, 'destination' => $leg->destination,
            'scheduled_departure_at' => $leg->scheduled_departure_at->format('Y-m-d\TH:i'), 'scheduled_arrival_at' => $arrival,
            'tail_number' => $leg->tail_number, 'participation' => $leg->participation->value,
        ]);
    }

    private function savedLayover(User $user): ScheduleActivity
    {
        return $user->scheduleActivities()->where('kind', ScheduleActivityKind::Layover)->sole();
    }

    /**
     * @return array<string, mixed>
     */
    private function flight(string $arrival): array
    {
        return ['type' => 'flight', 'title' => 'CKS 242 ICN-HKG', 'start' => '2026-12-29T16:50:00Z', 'end' => $arrival,
            'metadata' => ['flight_number' => 'CKS 242', 'origin' => 'ICN', 'destination' => 'HKG']];
    }

    /**
     * @return array<string, mixed>
     */
    private function layover(): array
    {
        return ['type' => 'layover', 'title' => 'Layover HKG', 'start' => '2026-12-29T20:33:00Z', 'end' => '2026-12-30T20:30:00Z',
            'metadata' => ['station' => 'HKG', 'layover_duration' => '23:57']];
    }

    /**
     * @param  list<array<string, mixed>>  $events
     */
    private function importEvents(User $user, array $events): void
    {
        $key = (string) Str::ulid();
        $this->actingAs($user);
        app(EngineResultCache::class)->putEvidence($key, ['events' => $events, 'failed_file_count' => 0, 'source' => 'pdf', 'received_at' => now()->toIso8601String()]);
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $key])->call('apply')->assertHasNoErrors();
    }
}
