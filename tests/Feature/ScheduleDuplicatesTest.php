<?php

namespace Tests\Feature;

use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleCorrectionAction;
use App\Enums\ScheduleDisposition;
use App\Livewire\PilotSchedule;
use App\Livewire\ScheduleImportReview;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\ScheduleObservation;
use App\Models\User;
use App\Services\Infrastructure\EngineResultCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ScheduleDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true, 'features.schedule_extractor.for_all_users' => true]);
    }

    public function test_a_rest_saved_by_two_imports_is_combined_and_restored_to_24_hours_with_its_history(): void
    {
        $user = User::factory()->create();
        [$first, $second] = [$this->rosterImport($user), $this->rosterImport($user)];
        $kept = $this->collapsedRest($user, $first);
        $copy = $this->collapsedRest($user, $second);

        $this->artisan('schedule:repair-duplicates')->expectsOutputToContain('Found 2 repairs')->assertSuccessful();
        $this->assertSame(ScheduleDisposition::Scheduled, $copy->fresh()->disposition);

        $this->artisan('schedule:repair-duplicates', ['--apply' => true])->expectsOutputToContain('Saved 2 repairs')->assertSuccessful();

        $kept->refresh();
        $this->assertSame(ScheduleActivityKind::OneInSeven, $kept->kind);
        $this->assertSame('2026-12-02 22:00', $kept->ends_at->format('Y-m-d H:i'));
        $this->assertSame(ScheduleDisposition::Duplicate, $copy->fresh()->disposition);
        $this->assertSame($copy->id, $second->observations()->sole()->schedule_activity_id);
        $this->assertEqualsCanonicalizing(
            [ScheduleCorrectionAction::DuplicateCombined, ScheduleCorrectionAction::RestEndRepaired],
            $kept->corrections->pluck('action')->all(),
        );
        $this->artisan('schedule:repair-duplicates', ['--apply' => true])->expectsOutputToContain('Saved 0 repairs')->assertSuccessful();
        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertSee('22:00Z–Dec 2 22:00Z')->assertSee('· 24h ·')->assertDontSee('activity-'.$copy->public_id);
    }

    public function test_rests_that_one_import_lists_twice_stay_separate(): void
    {
        $user = User::factory()->create();
        $import = $this->rosterImport($user);
        $rests = [$this->collapsedRest($user, $import), $this->collapsedRest($user, $import)];

        $this->artisan('schedule:repair-duplicates', ['--apply' => true])->assertSuccessful();

        foreach ($rests as $rest) {
            $this->assertSame(ScheduleDisposition::Scheduled, $rest->fresh()->disposition);
        }
    }

    public function test_a_copy_the_pilot_corrected_is_kept_instead_of_the_untouched_one(): void
    {
        $user = User::factory()->create();
        $untouched = $this->collapsedRest($user, $this->rosterImport($user));
        $corrected = $this->collapsedRest($user, $this->rosterImport($user));
        $corrected->update(['corrected_fields' => ['station' => 'ICN']]);

        $this->artisan('schedule:repair-duplicates', ['--apply' => true])->assertSuccessful();

        $this->assertSame(ScheduleDisposition::Duplicate, $untouched->fresh()->disposition);
        $corrected->refresh();
        $this->assertSame(ScheduleDisposition::Scheduled, $corrected->disposition);
        $this->assertSame(['station' => 'ICN'], $corrected->corrected_fields);
    }

    public function test_a_reserve_window_saved_as_a_flight_is_combined_only_when_code_station_and_times_match(): void
    {
        $user = User::factory()->create();
        $first = $this->rosterImport($user);
        $second = $this->rosterImport($user);
        $misread = $this->reserveFlight($user, $first, '2026-12-05 10:15:00', '2026-12-05 23:30:00');
        $different = $this->reserveFlight($user, $first, '2026-12-07 10:45:00', '2026-12-07 14:15:00');
        $reserve = $this->activity($user, $second, ['kind' => ScheduleActivityKind::Reserve, 'station' => 'ANC', 'service_date' => '2026-12-05', 'starts_at' => '2026-12-05 10:15:00', 'ends_at' => '2026-12-05 23:30:00', 'details' => ['title' => 'R1 ANC', 'activity_code' => 'FDR1']]);
        $this->activity($user, $second, ['kind' => ScheduleActivityKind::Reserve, 'station' => 'ANC', 'service_date' => '2026-12-07', 'starts_at' => '2026-12-07 10:45:00', 'ends_at' => '2026-12-07 16:00:00', 'details' => ['title' => 'R1 ANC', 'activity_code' => 'FDR1']]);

        $this->artisan('schedule:repair-duplicates', ['--apply' => true])->expectsOutputToContain('Saved 1 repairs')->assertSuccessful();

        $this->assertSame(ScheduleDisposition::Duplicate, $misread->fresh()->disposition);
        $this->assertSame(ScheduleDisposition::Scheduled, $different->fresh()->disposition);
        $this->assertSame(ScheduleDisposition::Scheduled, $reserve->fresh()->disposition);
    }

    public function test_importing_the_same_rest_again_updates_the_saved_rest_instead_of_adding_one(): void
    {
        $user = User::factory()->create();
        $saved = $this->collapsedRest($user, $this->rosterImport($user));

        $this->importRest($user);

        $saved->refresh();
        $this->assertSame($saved->id, $user->scheduleActivities()->sole()->id);
        $this->assertSame('2026-12-02 22:00', $saved->ends_at->format('Y-m-d H:i'));
        $this->assertSame(ScheduleActivityKind::OneInSeven, $saved->kind);
    }

    private function importRest(User $user): void
    {
        $key = (string) Str::ulid();
        $this->actingAs($user);
        app(EngineResultCache::class)->putEvidence($key, ['events' => [[
            'type' => '1in7', 'title' => '1-in-7 HKG', 'start' => '2026-12-01T22:00:00Z', 'end' => '2026-12-02T22:00:00Z',
            'metadata' => ['station' => 'HKG', 'activity_code' => '1IN7'],
        ]], 'failed_file_count' => 0, 'source' => 'pdf', 'received_at' => now()->toIso8601String()]);
        Livewire::actingAs($user)->test(ScheduleImportReview::class, ['parseKey' => $key])->call('apply')->assertHasNoErrors();
    }

    private function rosterImport(User $user): ScheduleImport
    {
        return ScheduleImport::factory()->for($user)->create();
    }

    private function collapsedRest(User $user, ScheduleImport $import): ScheduleActivity
    {
        return $this->activity($user, $import, [
            'kind' => ScheduleActivityKind::Off, 'station' => 'HKG', 'service_date' => '2026-12-01',
            'starts_at' => '2026-12-01 22:00:00', 'ends_at' => '2026-12-01 22:00:00',
            'details' => ['title' => '1-in-7 HKG', 'activity_code' => '1IN7'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function activity(User $user, ScheduleImport $import, array $attributes): ScheduleActivity
    {
        $activity = ScheduleActivity::factory()->for($user)->create($attributes);
        $observation = ScheduleObservation::factory()->for($import, 'import')->create([
            'subject' => ScheduleObservation::SUBJECT_ACTIVITY,
            'schedule_activity_id' => $activity->id,
            'payload' => ['starts_at' => $activity->starts_at->toIso8601String(), 'ends_at' => $activity->ends_at->toIso8601String(), 'details' => $attributes['details']],
        ]);
        $activity->update(['baseline_observation_id' => $observation->id, 'current_observation_id' => $observation->id]);

        return $activity;
    }

    private function reserveFlight(User $user, ScheduleImport $import, string $start, string $end): PilotFlightLeg
    {
        $leg = PilotFlightLeg::factory()->for($user)->create([
            'flight_designator' => 'FDR 1', 'origin' => 'ANC', 'destination' => 'ANC', 'service_date' => substr($start, 0, 10),
            'scheduled_departure_at' => $start, 'scheduled_arrival_at' => $end,
        ]);
        ScheduleObservation::factory()->for($import, 'import')->create(['pilot_flight_leg_id' => $leg->id]);

        return $leg;
    }
}
