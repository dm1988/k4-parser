<?php

namespace Tests\Feature;

use App\Actions\CrewBids\RecordCrewBidUsage;
use App\Enums\CrewBidActivity;
use App\Filament\Widgets\CrewBidUsageMetrics;
use App\Livewire\CrewBids;
use App\Models\BidPackage;
use App\Models\BidSubmission;
use App\Models\BidWorkspace;
use App\Models\CrewBidUsage;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\BidsBeforeDeadline;
use Tests\TestCase;

class CrewBidUsageTest extends TestCase
{
    use BidsBeforeDeadline;
    use RefreshDatabase;

    public function test_opening_and_saving_are_counted_once_per_user_day_and_activity(): void
    {
        $this->travelTo('2026-12-15 23:30:00');
        BidPackage::factory()->create(['period' => '2027-01']);
        $user = User::factory()->crewBidsAccess()->create();

        Livewire::actingAs($user)->test(CrewBids::class)->call('add', 'F1')->set('showList', true);
        Livewire::actingAs($user)->test(CrewBids::class)->call('remove', 'F1')->call('add', 'F1');

        $this->assertDatabaseCount('crew_bid_usages', 2);
        $this->assertDatabaseHas('crew_bid_usages', ['user_id' => $user->id, 'used_on' => '2026-12-15', 'activity' => 'opened', 'uses' => 2]);
        $this->assertDatabaseHas('crew_bid_usages', ['user_id' => $user->id, 'used_on' => '2026-12-15', 'activity' => 'saved', 'uses' => 3]);

        $this->travelTo('2026-12-16 00:30:00');
        Livewire::actingAs($user)->test(CrewBids::class);
        $this->assertDatabaseHas('crew_bid_usages', ['used_on' => '2026-12-16', 'activity' => 'opened', 'uses' => 1]);
    }

    public function test_rejected_and_rolled_back_work_is_not_counted(): void
    {
        BidPackage::factory()->create();
        $user = User::factory()->crewBidsAccess()->create();
        $page = Livewire::actingAs($user)->test(CrewBids::class)->call('add', 'F1');
        BidWorkspace::query()->where('user_id', $user->id)->increment('revision');
        $page->call('add', 'R2')->assertHasErrors('workspace');

        try {
            DB::transaction(function () use ($user): void {
                app(RecordCrewBidUsage::class)->handle($user, CrewBidActivity::Saved);
                throw new RuntimeException('Outer work failed');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(1, CrewBidUsage::query()->where('activity', CrewBidActivity::Saved)->sole()->uses);
    }

    public function test_a_failed_count_is_reported_without_losing_the_bid_list(): void
    {
        Exceptions::fake();
        BidPackage::factory()->create();
        $user = User::factory()->crewBidsAccess()->create();
        Schema::drop('crew_bid_usages');

        $page = Livewire::actingAs($user)->test(CrewBids::class);
        $page->assertOk();
        $page->call('add', 'F1')->assertHasNoErrors()->assertSet('dirty', false);

        $this->assertSame(['F1'], BidWorkspace::query()->where('user_id', $user->id)->sole()->selections);
        Exceptions::assertReportedCount(2);
    }

    public function test_users_without_access_are_not_counted(): void
    {
        $this->actingAs(User::factory()->create())->get(route('crew-bids.index'))->assertForbidden();

        $this->assertDatabaseCount('crew_bid_usages', 0);
    }

    public function test_metrics_summarize_the_last_thirty_days(): void
    {
        $this->travelTo('2026-12-15 12:00:00');
        [$first, $second, $inactive] = User::factory()->count(3)->create();
        CrewBidUsage::factory()->for($first)->create(['used_on' => '2026-12-15', 'uses' => 4]);
        CrewBidUsage::factory()->for($first)->create(['used_on' => '2026-12-15', 'activity' => CrewBidActivity::Saved, 'uses' => 7]);
        CrewBidUsage::factory()->for($second)->create(['used_on' => '2026-11-16', 'uses' => 2]);
        CrewBidUsage::factory()->for($inactive)->create(['used_on' => '2026-11-15', 'uses' => 50]);
        BidSubmission::factory()->create(['status' => 'matched', 'attempted_at' => now()]);
        BidSubmission::factory()->create(['status' => 'unknown', 'attempted_at' => now()]);
        BidSubmission::factory()->create(['status' => 'matched', 'attempted_at' => now()->subDays(30)]);
        BidSubmission::factory()->create();

        $stats = $this->stats();

        $this->assertSame(
            ['Active Users' => 2, 'Workspace Opens' => 6, 'Workspace Saves' => 7, 'K4 Submissions' => 2],
            array_combine(array_map(fn (Stat $stat): string => (string) $stat->getLabel(), $stats), array_map(fn (Stat $stat): mixed => $stat->getValue(), $stats)),
        );
        $this->assertSame('1 confirmed by K4', $stats[3]->getDescription());
    }

    public function test_metrics_show_zero_before_any_usage(): void
    {
        $this->assertSame([0, 0, 0, 0], array_map(fn (Stat $stat): mixed => $stat->getValue(), $this->stats()));
    }

    public function test_admins_see_usage_metrics_on_the_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('filament.admin.pages.dashboard'))
            ->assertOk()
            ->assertSee('wire:name="App\\Filament\\Widgets\\CrewBidUsageMetrics"', escape: false);
    }

    /** @return list<Stat> */
    private function stats(): array
    {
        $widget = new class extends CrewBidUsageMetrics
        {
            /** @return list<Stat> */
            public function stats(): array
            {
                return array_values($this->getStats());
            }
        };

        return $widget->stats();
    }
}
