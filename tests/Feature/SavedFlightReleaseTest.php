<?php

namespace Tests\Feature;

use App\Actions\FlightPlan\SaveReleaseToTimeline;
use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Enums\ReleaseLinkStatus;
use App\Livewire\FlightPlanBrief;
use App\Livewire\SavedFlightReleases;
use App\Models\Airline;
use App\Models\FlightDelay;
use App\Models\FlightPlanResult;
use App\Models\FlightReleaseRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\FlightPlan\SavedReleaseFields;
use App\Services\Infrastructure\AirportCodeCache;
use App\Services\Infrastructure\FlightPlanResultStore;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Facade;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class SavedFlightReleaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Airline::query()->create(['name' => 'Kalitta Air', 'iata_code' => 'K4', 'icao_code' => 'CKS', 'active' => true]);
        $cache = app(AirportCodeCache::class);
        $cache->put(AirportResolution::found('PANC', new AirportData(icao: 'PANC', iata: 'ANC', name: 'Ted Stevens Anchorage', city: 'Anchorage', state: 'AK', country: 'US')));
        $cache->put(AirportResolution::found('CYHM', new AirportData(icao: 'CYHM', iata: 'YHM', name: 'Hamilton', city: 'Hamilton', state: 'ON', country: 'CA')));
    }

    public function test_saving_the_brief_links_the_matching_leg_and_survives_clearing_the_brief(): void
    {
        $user = User::factory()->admin()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();
        PilotFlightLeg::factory()->for($user)->create(['flight_number' => '256', 'flight_designator' => 'K4 256', 'origin' => 'YHM', 'destination' => 'ANC']);
        $this->brief($user);

        $component = Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->assertSee('Save to timeline')
            ->call('saveToTimeline')
            ->assertHasNoErrors()
            ->assertSee('Linked to K4 255 ANC–YHM on Dec 3 as the selected release.');

        $release = $user->flightReleaseRevisions()->sole();
        $this->assertTrue($release->leg->is($leg));
        $this->assertSame(ReleaseLinkStatus::Linked, $release->link_status);
        $this->assertTrue($release->isSelected());
        $this->assertSame('CKS 255', $release->flight_designator);
        $this->assertSame('2026-12-03 15:10', $release->estimated_departure_at->format('Y-m-d H:i'));
        $this->assertStringNotContainsString('CKS255', $release->getRawOriginal('payload'));

        $component->call('clearResults');

        $this->assertDatabaseCount('flight_plan_results', 0);
        $this->assertSame('CKS255', $release->fresh()->payload['flight_plan_data']['identity']['flightNumber']);
        $this->actingAs($user)->get(route('flight-release.saved.index'))->assertOk()
            ->assertSee('data-saved-release="'.$release->public_id.'"', false)
            ->assertSee('Selected release');
    }

    public function test_saving_the_same_release_again_returns_the_existing_copy(): void
    {
        $user = User::factory()->admin()->create();
        PilotFlightLeg::factory()->for($user)->create();
        $brief = $this->brief($user);
        $action = app(SaveReleaseToTimeline::class);

        $first = $action->handle($user, $brief->result_key);
        $replacement = $this->brief($user);
        $second = $action->handle($user, $replacement->result_key);

        $this->assertFalse($first->replayed);
        $this->assertTrue($second->replayed);
        $this->assertTrue($first->release->is($second->release));
        $this->assertSame(1, $user->flightReleaseRevisions()->count());
        $this->assertStringStartsWith('This release is already saved to your timeline.', $second->message());
    }

    public function test_a_release_saved_before_an_app_key_rotation_is_found_and_takes_the_new_fingerprint(): void
    {
        $user = User::factory()->admin()->create();
        $first = app(SaveReleaseToTimeline::class)->handle($user, $this->brief($user)->result_key)->release;
        $previousFingerprint = $first->fingerprint;
        config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->app->forgetInstance('encrypter');
        Facade::clearResolvedInstance('encrypter');

        $second = app(SaveReleaseToTimeline::class)->handle($user, $this->brief($user)->result_key);

        $this->assertTrue($second->replayed);
        $this->assertTrue($first->is($second->release));
        $this->assertSame(1, $user->flightReleaseRevisions()->count());
        $this->assertNotSame($previousFingerprint, $first->fresh()->fingerprint);
        $this->assertSame(SavedReleaseFields::fingerprints($first->fresh()->payload)[0], $first->fresh()->fingerprint);
    }

    public function test_the_database_rejects_a_second_copy_of_the_same_release_for_one_pilot(): void
    {
        $user = User::factory()->admin()->create();
        $winner = app(SaveReleaseToTimeline::class)->handle($user, $this->brief($user)->result_key)->release;
        FlightReleaseRevision::factory()->create(['fingerprint' => $winner->fingerprint]);

        $this->expectException(UniqueConstraintViolationException::class);
        FlightReleaseRevision::factory()->for($user)->create(['fingerprint' => $winner->fingerprint]);
    }

    public function test_ambiguous_and_shifted_releases_wait_for_the_pilot_to_choose_a_flight(): void
    {
        $user = User::factory()->admin()->create();
        $morning = PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 13:00:00']);
        PilotFlightLeg::factory()->for($user)->create(['scheduled_departure_at' => '2026-12-03 17:00:00']);
        $brief = $this->brief($user);

        $outcome = app(SaveReleaseToTimeline::class)->handle($user, $brief->result_key);

        $this->assertSame(ReleaseLinkStatus::NeedsReview, $outcome->release->link_status);
        $this->assertNull($outcome->release->pilot_flight_leg_id);

        Livewire::actingAs($user)->test(SavedFlightReleases::class)
            ->assertSee('Link to a flight')
            ->call('link', $outcome->release->public_id, $morning->public_id)
            ->assertHasNoErrors();

        $release = $outcome->release->fresh();
        $this->assertSame(ReleaseLinkStatus::Linked, $release->link_status);
        $this->assertSame($morning->id, $release->selected_for_leg_id);

        $shiftedUser = User::factory()->admin()->create();
        PilotFlightLeg::factory()->for($shiftedUser)->create(['scheduled_departure_at' => '2026-12-03 02:00:00']);
        $shifted = app(SaveReleaseToTimeline::class)->handle($shiftedUser, $this->brief($shiftedUser)->result_key);

        $this->assertSame(ReleaseLinkStatus::NeedsReview, $shifted->release->link_status);
    }

    public function test_an_unmatched_release_is_kept_without_a_link(): void
    {
        $user = User::factory()->admin()->create();
        PilotFlightLeg::factory()->for($user)->create(['flight_number' => '901', 'flight_designator' => 'K4 901', 'origin' => 'ORD', 'destination' => 'LAX']);

        $outcome = app(SaveReleaseToTimeline::class)->handle($user, $this->brief($user)->result_key);

        $this->assertSame(ReleaseLinkStatus::Unmatched, $outcome->release->link_status);
        $this->assertStringContainsString('No flight in your schedule matches yet.', $outcome->message());
    }

    public function test_an_older_recall_does_not_replace_the_selected_release_and_a_later_one_does(): void
    {
        $user = User::factory()->admin()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();
        $action = app(SaveReleaseToTimeline::class);

        $second = $action->handle($user, $this->brief($user, recall: '00002')->result_key)->release;
        $first = $action->handle($user, $this->brief($user, recall: '00001')->result_key)->release;

        $this->assertSame($leg->id, $first->pilot_flight_leg_id);
        $this->assertSame($leg->id, $second->fresh()->selected_for_leg_id);
        $this->assertNull($first->selected_for_leg_id);

        $third = $action->handle($user, $this->brief($user, recall: '00003', status: 'preliminary')->result_key)->release;
        $final = $action->handle($user, $this->brief($user, recall: '00003')->result_key)->release;

        $this->assertNull($third->fresh()->selected_for_leg_id);
        $this->assertSame($leg->id, $final->fresh()->selected_for_leg_id);
        $this->assertSame(1, FlightReleaseRevision::query()->where('selected_for_leg_id', $leg->id)->count());

        Livewire::actingAs($user)->test(SavedFlightReleases::class)
            ->call('select', $first->public_id)
            ->assertHasNoErrors();

        $this->assertSame($leg->id, $first->fresh()->selected_for_leg_id);
        $this->assertNull($final->fresh()->selected_for_leg_id);
    }

    public function test_deleting_a_saved_copy_keeps_the_brief_and_reopening_reattaches_its_delay_report(): void
    {
        $user = User::factory()->admin()->create();
        $brief = $this->brief($user);
        $release = app(SaveReleaseToTimeline::class)->handle($user, $brief->result_key)->release;
        $delay = FlightDelay::factory()->for($user)->create(['flight_plan_key' => $brief->result_key]);

        $this->actingAs($user)->get(route('flight-release.saved.index'))->assertOk()
            ->assertSee(route('flight-delays.show', $delay), false);

        $this->brief($user, recall: '00009');
        Livewire::actingAs($user)->test(SavedFlightReleases::class)
            ->call('reopen', $release->public_id)
            ->assertRedirect(route('flight-release.index'));

        $active = FlightPlanResult::query()->whereBelongsTo($user)->sole();
        $this->assertSame($brief->result_key, $active->result_key);
        $this->assertSame('00001', $active->payload['flight_plan_data']['identity']['recallNumber']);

        Livewire::actingAs($user)->test(SavedFlightReleases::class)->call('delete', $release->public_id);

        $this->assertModelMissing($release);
        $this->assertModelExists($active);
        $this->assertModelExists($delay);
    }

    public function test_a_failed_save_leaves_the_brief_usable(): void
    {
        Exceptions::fake();
        $user = User::factory()->admin()->create();
        $brief = $this->brief($user);
        $this->mock(SaveReleaseToTimeline::class)->shouldReceive('handle')->andThrow(new RuntimeException('database unavailable'));

        Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->call('saveToTimeline')
            ->assertHasErrors(['saveToTimeline'])
            ->assertSee('We could not save this release. Your brief is unchanged.')
            ->assertSet('flightPlanKey', $brief->result_key)
            ->assertSee('Save to timeline');

        Exceptions::assertReported(RuntimeException::class);
        $this->assertModelExists($brief);
    }

    public function test_pilots_cannot_act_on_another_pilots_releases_or_link_to_their_legs(): void
    {
        $owner = User::factory()->admin()->create();
        $intruder = User::factory()->admin()->create();
        $release = FlightReleaseRevision::factory()->for($owner)->create();
        $intruderLeg = PilotFlightLeg::factory()->for($intruder)->create();
        $ownRelease = FlightReleaseRevision::factory()->for($intruder)->create(['flight_number' => '999']);
        $ownerLeg = PilotFlightLeg::factory()->for($owner)->create(['flight_number' => '999']);

        foreach (['select', 'unlink', 'delete', 'reopen'] as $action) {
            Livewire::actingAs($intruder)->test(SavedFlightReleases::class)->call($action, $release->public_id)->assertNotFound();
        }

        Livewire::actingAs($intruder)->test(SavedFlightReleases::class)
            ->assertDontSee($release->public_id)
            ->call('link', $ownRelease->public_id, $ownerLeg->public_id)
            ->assertHasErrors(['releases']);

        $this->assertModelExists($release);
        $this->assertNull($ownRelease->fresh()->pilot_flight_leg_id);
        $this->assertNotNull($intruderLeg);
    }

    public function test_saving_requires_the_pilot_schedule_cohort(): void
    {
        config(['features.flight_release.for_all_users' => true, 'features.pilot_schedule.for_all_users' => false]);
        $user = User::factory()->create();
        $this->brief($user);

        Livewire::actingAs($user)->test(FlightPlanBrief::class)
            ->assertDontSee('Save to timeline')
            ->call('saveToTimeline')
            ->assertForbidden();

        $this->actingAs($user)->get(route('flight-release.saved.index'))->assertForbidden();
        $this->assertDatabaseCount('flight_release_revisions', 0);
    }

    private function brief(User $user, string $recall = '00001', string $status = 'not_marked_preliminary'): FlightPlanResult
    {
        $key = app(FlightPlanResultStore::class)->save($user, ['flight_plan_data' => [
            'identity' => ['flightNumber' => 'CKS255', 'tripNumber' => '4321', 'recallNumber' => $recall, 'tailNumber' => 'N773CK', 'aircraftType' => 'B744', 'flightDate' => '2026-12-03'],
            'schedule' => ['etdUtc' => '2026-12-03T15:10:00+00:00', 'etaUtc' => '2026-12-03T21:40:00+00:00'],
            'route' => ['departure' => 'PANC', 'destination' => 'CYHM'],
            'releaseStatus' => ['status' => $status, 'sourceWarning' => $status === 'preliminary' ? 'Payload estimated' : null],
        ]]);

        return FlightPlanResult::query()->where('result_key', $key)->sole();
    }
}
