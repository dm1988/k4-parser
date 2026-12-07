<?php

namespace Tests\Feature\Livewire\FlightPlanBrief\Lifecycle;

use App\Actions\FlightPlan\BuildFlightPlanData;
use App\Actions\ShouldPromptForCoffee;
use App\Enums\FlightPlanTask;
use App\Exceptions\FlightRouteNotFoundException;
use App\Livewire\FlightPlanBrief;
use App\Models\FlightPlanResult;
use App\Models\User;
use App\Services\FlightPlan\Extractor\ExtractFlightPlanData;
use App\Services\Infrastructure\FlightPlanResultStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Livewire\FlightPlanBrief\FlightPlanBriefTestCase;

class SavedResultTest extends FlightPlanBriefTestCase
{
    public function test_result_actions_are_inside_the_header_above_the_route_summary(): void
    {
        $user = User::factory()->admin()->create();
        app(FlightPlanResultStore::class)->save($user, $this->savedFlightPlan());

        $component = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class);

        $component
            ->assertSeeTextInOrder(['Flight Plan Brief', 'Upload new release', 'Clear results', 'PANC', 'KMIA'])
            ->assertSeeHtml('aria-label="Flight plan actions"')
            ->assertSeeHtml('wire:stream.replace="flight-plan-progress"')
            ->assertDontSeeHtml('wire:key="flight-plan-brief-upload"');

        $html = $component->html();
        $this->assertMatchesRegularExpression('/<header\b[^>]*>.*<input[^>]+wire:model="flightRelease"[^>]+data-replace-flight-release.*wire:click="clearResults".*<\/header>/s', $html);
        $this->assertSame(1, substr_count($html, 'wire:model="flightRelease"'));
        $this->assertSame(1, substr_count($html, 'wire:click="clearResults"'));
    }

    #[DataProvider('briefContexts')]
    public function test_clear_results_clears_only_the_owners_result_and_restores_a_clean_upload_state(bool $usesTaskRoutes): void
    {
        $user = User::factory()->admin()->create();
        $otherUser = User::factory()->admin()->create();
        $store = app(FlightPlanResultStore::class);
        $key = $store->save($user, $this->savedFlightPlan());
        $otherKey = $store->save($otherUser, $this->savedFlightPlan());

        $component = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class, ['task' => 'fms', 'usesTaskRoutes' => $usesTaskRoutes])
            ->assertSet('activeTask', FlightPlanTask::Fms->value)
            ->call('extractFlightPlan')
            ->assertHasErrors(['flightRelease' => 'required'])
            ->call('clearResults')
            ->assertHasNoErrors()
            ->assertSet('flightRelease', null)
            ->assertSet('flightPlanKey', null)
            ->assertDispatched('offline-fuel-release-changed', ownerId: (string) $user->getKey(), flightPlanKey: null)
            ->assertSet('activeTask', FlightPlanTask::Overview->value)
            ->assertSet('extractionJustCompleted', false);

        if ($usesTaskRoutes) {
            $component->assertRedirect(route('flight-release.index'));
        } else {
            $component
                ->assertNoRedirect()
                ->assertSeeText('Flight Plan Brief')
                ->assertSeeText('Drop your flight plan here')
                ->assertDontSeeHtml('wire:click="clearResults"')
                ->assertDontSeeHtml('data-replace-flight-release')
                ->assertDontSeeHtml('id="release-summary"');

            $this->assertFalse($component->viewData('isResultsView'));
        }

        $this->assertNull($store->get($user, $key));
        $this->assertNotNull($store->get($otherUser, $otherKey));

        $this->actingAs($user)
            ->get(route('flight-release.index'))
            ->assertOk()
            ->assertSeeText('Flight Plan Brief')
            ->assertSeeText('Drop your flight plan here')
            ->assertDontSeeHtml('wire:click="clearResults"')
            ->assertDontSeeHtml('data-replace-flight-release');

        Livewire::actingAs($user)
            ->test(FlightPlanBrief::class)
            ->assertSet('flightPlanKey', null)
            ->call('clearResults')
            ->assertHasNoErrors()
            ->assertSeeText('Flight Plan Brief')
            ->assertSeeText('Drop your flight plan here');
    }

    /** @return array<string, array{bool}> */
    public static function briefContexts(): array
    {
        return [
            'embedded workspace' => [false],
            'task route' => [true],
        ];
    }

    /** @return array<string, mixed> */
    private function savedFlightPlan(): array
    {
        return [
            'flight_plan_data' => app(BuildFlightPlanData::class)->handle($this->parsedFlightPlan())->toArray(),
        ];
    }

    public function test_a_fresh_mount_restores_the_saved_result_beyond_the_former_cache_ttl_without_reparsing(): void
    {
        Storage::fake('user_flight_releases');
        Config::set('cache.extracted_results_ttl', 1);
        $user = User::factory()->admin()->create();

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock): void {
            $this->expectOnce($mock, 'extractFile')
                ->andReturn($this->parsedFlightPlan());
        });
        $this->mock(ShouldPromptForCoffee::class, function (MockInterface $mock): void {
            $this->expectOnce($mock, 'handle')->andReturn(false);
        });

        $firstComponent = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class)
            ->set('flightRelease', UploadedFile::fake()->create('flight-release.pdf', 120, 'application/pdf'))
            ->assertSeeText('Operational support status');

        $flightPlanKey = $firstComponent->get('flightPlanKey');
        $this->assertIsString($flightPlanKey);

        $this->travel(61)->minutes();
        Cache::flush();

        Livewire::actingAs($user)
            ->test(FlightPlanBrief::class)
            ->assertSet('flightPlanKey', $flightPlanKey)
            ->assertSet('activeTask', FlightPlanTask::Overview->value)
            ->assertSeeText('Operational support status')
            ->assertSeeText('PANC');
    }

    #[DataProvider('briefContexts')]
    public function test_a_failed_replacement_upload_shows_the_error_and_keeps_the_open_brief(bool $usesTaskRoutes): void
    {
        Storage::fake('user_flight_releases');
        $user = User::factory()->admin()->create();
        config()->set('mail.admin_address', 'bugs@example.test');
        $store = app(FlightPlanResultStore::class);
        $flightPlanKey = $store->save($user, $this->savedFlightPlan());

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock): void {
            $mock->shouldReceive('extractFile')
                ->once()
                ->andThrow(FlightRouteNotFoundException::routeSegmentMissing());
        });

        Livewire::actingAs($user)
            ->test(FlightPlanBrief::class, ['task' => 'fms', 'usesTaskRoutes' => $usesTaskRoutes])
            ->set('flightRelease', UploadedFile::fake()->create('replacement-flight-release.pdf', 120, 'application/pdf'))
            ->assertNoRedirect()
            ->assertSet('flightPlanKey', $flightPlanKey)
            ->assertSet('flightRelease', null)
            ->assertSet('activeTask', FlightPlanTask::Fms->value)
            ->assertHasErrors(['flightRelease'])
            ->assertSeeText('A flight plan block was found, but the route segment could not be identified')
            ->assertSeeText('bugs@example.test')
            ->assertSeeText('FMS route setup')
            ->assertSeeText('Upload new release');

        $this->assertSame(1, FlightPlanResult::query()->count());
        $this->assertSame($flightPlanKey, $store->latest($user)?->result_key);
        $this->assertSame([], Storage::disk('user_flight_releases')->allFiles());
    }

    public function test_a_successful_replacement_from_a_task_opens_the_new_brief_overview(): void
    {
        Storage::fake('user_flight_releases');
        $user = User::factory()->admin()->create();
        $store = app(FlightPlanResultStore::class);
        $oldKey = $store->save($user, $this->savedFlightPlan());
        $route = $this->flightPlan();
        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock) use ($store, $user, $oldKey, $route): void {
            $this->expectOnce($mock, 'extractFile')->andReturnUsing(function () use ($store, $user, $oldKey, $route) {
                $this->assertSame($oldKey, $store->latest($user)?->result_key);

                return $this->parsedFlightPlan([...$route,
                    'departure' => 'KMIA', 'destination' => 'PANC',
                    'departure_airport' => $route['destination_airport'], 'destination_airport' => $route['departure_airport'],
                ]);
            });
        });

        $component = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class, ['task' => 'fms', 'usesTaskRoutes' => true])
            ->set('flightRelease', UploadedFile::fake()->create('new-release.pdf', 120, 'application/pdf'))
            ->assertHasNoErrors()
            ->assertRedirect(route('flight-release.task', ['task' => 'overview']));

        $newKey = $component->get('flightPlanKey');
        $this->assertNotSame($oldKey, $newKey);
        $this->assertSame($newKey, $store->latest($user)?->result_key);
        $this->assertSame('KMIA', $store->get($user, $newKey)['flight_plan_data']['route']['departure']);
        $this->assertNull($store->get($user, $oldKey));
    }

    public function test_a_missing_stored_result_derives_the_upload_view_without_mutating_component_state(): void
    {
        Storage::fake('user_flight_releases');
        $user = User::factory()->admin()->create();

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock): void {
            $this->expectOnce($mock, 'extractFile')
                ->andReturn($this->parsedFlightPlan());
        });
        $this->mock(ShouldPromptForCoffee::class, function (MockInterface $mock) use ($user): void {
            $this->expectOnce($mock, 'handle')
                ->withArgs(fn (User $candidate): bool => $candidate->is($user))
                ->andReturn(false);
        });

        $component = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class)
            ->set('flightRelease', UploadedFile::fake()->create('flight-release.pdf', 120, 'application/pdf'))
            ->assertSeeText('Operational support status');

        $flightPlanKey = $component->get('flightPlanKey');
        $this->assertIsString($flightPlanKey);

        app(FlightPlanResultStore::class)->delete($user, $flightPlanKey);

        $component
            ->call('$refresh')
            ->assertSet('flightPlanKey', $flightPlanKey)
            ->assertSeeText('Drop your flight plan here')
            ->assertDontSeeText('Extracted flight plan');

        $this->assertFalse($component->viewData('isResultsView'));
    }
}
