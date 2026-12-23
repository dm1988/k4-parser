<?php

namespace Tests\Feature\Livewire\FlightPlanBrief\Lifecycle;

use App\Actions\FlightPlan\BuildFlightPlanData;
use App\Actions\ShouldPromptForCoffee;
use App\Enums\FlightPlanTask;
use App\Exceptions\FlightPlanResultSaveException;
use App\Exceptions\FlightRouteNotFoundException;
use App\Livewire\FlightPlanBrief;
use App\Models\ExtractRequest;
use App\Models\FlightPlanResult;
use App\Models\User;
use App\Services\FlightPlan\Extractor\ExtractFlightPlanData;
use App\Services\Infrastructure\FlightPlanResultStore;
use App\View\Models\FlightReleasePageViewModelFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Livewire\FlightPlanBrief\FlightPlanBriefTestCase;

class SavedResultTest extends FlightPlanBriefTestCase
{
    #[DataProvider('workspaceModes')]
    public function test_task_validation_and_render_share_one_read_and_one_view_model(bool $usesTaskRoutes): void
    {
        $user = User::factory()->admin()->create();
        app(FlightPlanResultStore::class)->save($user, $this->savedFlightPlan());
        $component = Livewire::actingAs($user)->test(FlightPlanBrief::class, [
            'task' => 'overview',
            'usesTaskRoutes' => $usesTaskRoutes,
        ]);

        $this->partialMock(FlightPlanResultStore::class, function (MockInterface $mock): void {
            $this->expectOnce($mock, 'get')->passthru();
        });
        $this->partialMock(FlightReleasePageViewModelFactory::class, function (MockInterface $mock): void {
            $this->expectOnce($mock, 'make')->passthru();
        });

        if ($usesTaskRoutes) {
            $component->call('$refresh')->assertViewHas('isResultsView', true);

            return;
        }

        $component->call('selectTask', FlightPlanTask::Fms->value)
            ->assertSet('activeTask', FlightPlanTask::Fms->value)
            ->assertViewHas('isResultsView', true);
    }

    public function test_task_route_rechecks_the_key_after_another_tab_replaces_the_brief(): void
    {
        $user = User::factory()->admin()->create();
        $store = app(FlightPlanResultStore::class);
        $key = $store->save($user, $this->savedFlightPlan());
        $component = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class, ['task' => 'fms', 'usesTaskRoutes' => true])
            ->assertSet('flightPlanKey', $key);

        $store->save($user, $this->savedFlightPlan());

        $component->call('$refresh')
            ->assertSet('flightPlanKey', null)
            ->assertRedirect(route('flight-release.index'));
    }

    public function test_result_actions_are_inside_the_header_above_the_route_summary(): void
    {
        $user = User::factory()->admin()->create();
        app(FlightPlanResultStore::class)->save($user, $this->savedFlightPlan());

        $component = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class);

        $component
            ->assertSeeTextInOrder(['Flight Plan Brief', 'Extract another flight plan', 'Clear results', 'PANC', 'KMIA'])
            ->assertSeeHtml('aria-label="Flight plan actions"')
            ->assertDontSeeHtml('wire:key="flight-plan-brief-upload"');

        $html = $component->html();
        $this->assertMatchesRegularExpression('/<header\b[^>]*>.*wire:click="extractAnotherFlightPlan".*wire:click="clearResults".*<\/header>/s', $html);
        $this->assertSame(1, substr_count($html, 'wire:click="extractAnotherFlightPlan"'));
        $this->assertSame(1, substr_count($html, 'wire:click="clearResults"'));
        $this->assertMatchesRegularExpression('/wire:click="clearResults"\s+wire:confirm="Clear these results\? The extracted flight plan will be deleted, and you will need to upload the release again\."/', $html);
    }

    #[DataProvider('workspaceModes')]
    public function test_clear_results_deletes_only_the_owners_result_and_restores_a_clean_upload_state(bool $usesTaskRoutes): void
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
                ->assertDontSeeHtml('wire:click="extractAnotherFlightPlan"')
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
            ->assertDontSeeHtml('wire:click="extractAnotherFlightPlan"');

        Livewire::actingAs($user)
            ->test(FlightPlanBrief::class)
            ->assertSet('flightPlanKey', null)
            ->call('clearResults')
            ->assertHasNoErrors()
            ->assertSeeText('Flight Plan Brief')
            ->assertSeeText('Drop your flight plan here');
    }

    /** @return array<string, array{bool}> */
    public static function workspaceModes(): array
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

    public function test_a_failed_replacement_upload_preserves_the_previous_saved_result(): void
    {
        Storage::fake('user_flight_releases');
        $user = User::factory()->admin()->create();

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock): void {
            $mock->shouldReceive('extractFile')
                ->once()
                ->andReturn($this->parsedFlightPlan());
            $mock->shouldReceive('extractFile')
                ->once()
                ->andThrow(FlightRouteNotFoundException::routeSegmentMissing());
        });
        $this->mock(ShouldPromptForCoffee::class, function (MockInterface $mock): void {
            $this->expectOnce($mock, 'handle')->andReturn(false);
        });

        $component = Livewire::actingAs($user)
            ->test(FlightPlanBrief::class)
            ->set('flightRelease', UploadedFile::fake()->create('first-flight-release.pdf', 120, 'application/pdf'))
            ->assertSeeText('Operational support status');

        $flightPlanKey = $component->get('flightPlanKey');
        $this->assertIsString($flightPlanKey);

        $component
            ->call('extractAnotherFlightPlan')
            ->assertSeeText('Drop your flight plan here')
            ->set('flightRelease', UploadedFile::fake()->create('replacement-flight-release.pdf', 120, 'application/pdf'))
            ->assertSet('flightPlanKey', $flightPlanKey)
            ->assertSet('flightRelease', null)
            ->assertHasErrors(['flightRelease'])
            ->assertSeeText('Operational support status');

        $this->assertSame(1, FlightPlanResult::query()->count());
        $this->assertIsArray(app(FlightPlanResultStore::class)->get($user, $flightPlanKey));
        $this->assertSame([], Storage::disk('user_flight_releases')->allFiles());
    }

    #[DataProvider('deliveryFailures')]
    public function test_a_failed_delivery_restores_the_previous_brief_and_records_successful_processing(string $failure, string $errorCode): void
    {
        Storage::fake('user_flight_releases');
        $log = Log::spy();
        $user = User::factory()->admin()->create();
        $store = app(FlightPlanResultStore::class);
        $previousBrief = $this->savedFlightPlan();
        $previousKey = $store->save($user, $previousBrief);
        $privateDetail = 'Private fragment from the replacement release';

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock): void {
            $this->expectOnce($mock, 'extractFile')
                ->andReturn($this->parsedFlightPlan([...$this->flightPlan(), 'route' => 'DCT NEW']));
        });
        $this->mock(ShouldPromptForCoffee::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('handle');
        });

        if ($failure === 'result write') {
            FlightPlanResult::updated(function () use ($privateDetail): void {
                $this->assertSame('partial', ExtractRequest::query()->sole()->status);

                throw new RuntimeException($privateDetail);
            });
        } elseif ($failure === 'canceled result write') {
            FlightPlanResult::updating(fn (): bool => false);
        } else {
            ExtractRequest::updated(function (ExtractRequest $request) use ($privateDetail): void {
                if ($request->status === 'success') {
                    throw new RuntimeException($privateDetail);
                }
            });
        }

        Livewire::actingAs($user)
            ->test(FlightPlanBrief::class, ['task' => 'overview', 'usesTaskRoutes' => true])
            ->call('extractAnotherFlightPlan')
            ->assertNoRedirect()
            ->assertSet('flightPlanKey', $previousKey)
            ->assertSeeText('Drop your flight plan here')
            ->set('flightRelease', UploadedFile::fake()->create('replacement.pdf', 120, 'application/pdf'))
            ->assertNoRedirect()
            ->assertSet('flightRelease', null)
            ->assertSet('flightPlanKey', $previousKey)
            ->assertSet('extractionJustCompleted', false)
            ->assertHasErrors(['flightRelease'])
            ->assertSeeText('We could not save that flight plan brief. Please try again.')
            ->assertSeeText('Operational support status')
            ->assertDontSeeText($privateDetail)
            ->assertNotDispatched('offline-fuel-release-changed');

        $this->assertSame($previousKey, $store->latest($user)?->result_key);
        $this->assertSame($previousBrief, $store->get($user, $previousKey));
        $this->assertSame([], Storage::disk('user_flight_releases')->allFiles());

        $request = ExtractRequest::query()->sole();
        $this->assertSame('delivery_failed', $request->status);
        $this->assertSame(class_basename($errorCode), $request->error_code);
        $this->assertSame(1, $request->detected_flight_count);
        $this->assertSame(0, $request->failed_file_count);
        $this->assertStringNotContainsString($privateDetail, $request->toJson());
        $this->assertReceivedOnce($log, 'error')->with('K4 extraction delivery failed', [
            'extract_request_id' => $request->id,
            'error_code' => $errorCode,
        ]);
    }

    /** @return array<string, array{string, class-string}> */
    public static function deliveryFailures(): array
    {
        return [
            'result write throws' => ['result write', RuntimeException::class],
            'result write is canceled' => ['canceled result write', FlightPlanResultSaveException::class],
            'completion record throws' => ['completion record', RuntimeException::class],
        ];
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
