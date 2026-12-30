<?php

namespace Tests\Feature;

use App\Enums\BidWindowState;
use App\Livewire\CrewBids;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Models\BidWorkspace;
use App\Models\User;
use App\Services\CrewBids\BidWindowStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BidWindowTest extends TestCase
{
    use RefreshDatabase;

    /** Bidding for the 2026-11 package closes by 2026-10-16 21:00 UTC. */
    #[DataProvider('windowEvidence')]
    public function test_window_state_combines_the_last_portal_check_with_the_contract_deadline(?string $listed, ?string $checkedAt, string $now, BidWindowState $expected): void
    {
        $status = app(BidWindowStatus::class);
        if ($listed !== null) {
            $this->travelTo($checkedAt);
            $status->record($this->context($listed));
        }
        $this->travelTo($now);

        $window = $status->for('2026-11', '777');

        $this->assertSame($expected, $window->state);
        $this->assertSame('2026-10-16 21:00:00', $window->closesAt->format('Y-m-d H:i:s'));
    }

    /** @return array<string, array{?string, ?string, string, BidWindowState}> */
    public static function windowEvidence(): array
    {
        return [
            'never checked before the deadline' => [null, null, '2026-10-16 20:59:59', BidWindowState::Unconfirmed],
            'never checked after the deadline' => [null, null, '2026-10-16 21:00:01', BidWindowState::Closed],
            'open until the deadline' => ['Open', '2026-10-13 12:00:00', '2026-10-16 20:59:59', BidWindowState::Open],
            'open check does not outlive the deadline' => ['Open', '2026-10-16 20:55:00', '2026-10-16 21:05:00', BidWindowState::Closed],
            'stale open check after the deadline' => ['Open', '2026-10-13 12:00:00', '2026-10-16 21:00:01', BidWindowState::Closed],
            'fresh early close' => ['Closed', '2026-10-16 18:00:00', '2026-10-16 18:15:00', BidWindowState::Closed],
            'old closed check may predate opening' => ['Closed', '2026-10-11 12:00:00', '2026-10-13 12:00:00', BidWindowState::Unconfirmed],
            'closed after the deadline' => ['Closed', '2026-10-17 12:00:00', '2026-10-20 12:00:00', BidWindowState::Closed],
            'fresh extension' => ['Open', '2026-10-17 12:00:00', '2026-10-17 12:10:00', BidWindowState::Open],
            'old extension' => ['Open', '2026-10-17 12:00:00', '2026-10-17 13:00:00', BidWindowState::Unconfirmed],
            'old extension once the bid month starts' => ['Open', '2026-10-17 12:00:00', '2026-11-01 00:00:01', BidWindowState::Closed],
            'unreadable status is not evidence' => ['Unknown', '2026-10-13 12:00:00', '2026-10-13 12:01:00', BidWindowState::Unconfirmed],
        ];
    }

    public function test_status_is_kept_per_fleet_and_ignores_an_unverified_account(): void
    {
        $this->travelTo('2026-10-13 12:00:00');
        $status = app(BidWindowStatus::class);

        $status->record($this->context('Open'));
        $status->record(['account_matches_input' => false] + $this->context('Closed'));

        $this->assertSame(BidWindowState::Open, $status->for('2026-11', '777')->state);
        $this->assertSame(BidWindowState::Unconfirmed, $status->for('2026-11', '747')->state);
    }

    public function test_page_opens_on_the_newest_award_once_the_last_used_month_is_closed(): void
    {
        $this->travelTo('2026-11-20 12:00:00');
        [$user, $workspace] = $this->workspace();
        $november = BidPackage::query()->findOrFail($workspace->bid_package_id);
        Livewire::actingAs($user)->test(CrewBids::class)->assertSet('awardReportId', null)->assertSee('Bid window closed');

        BidAwardReport::factory()->create(['bid_package_id' => BidPackage::factory()->create(['period' => '2026-10']), 'period' => '2026-10']);
        BidAwardReport::factory()->create(['bid_package_id' => BidPackage::factory()->create(['period' => '2026-12', 'fleet' => '747']), 'period' => '2026-12', 'fleet' => '747']);
        Livewire::actingAs($user)->test(CrewBids::class)->assertSet('awardReportId', null)->assertSee('Bid window closed');

        BidAwardReport::factory()->create(['bid_package_id' => $november->id]);
        $december = BidAwardReport::factory()->create(['bid_package_id' => BidPackage::factory()->create(['period' => '2026-12']), 'period' => '2026-12']);
        Livewire::actingAs($user)->test(CrewBids::class)
            ->assertSet('awardReportId', $december->id)->assertSet('contextPackage', 'awards:'.$december->id)->assertDontSee('Bid window closed')
            ->set('contextPackage', (string) $november->id)->call('changeContext')
            ->assertSet('awardReportId', null)->assertSee('Bid window closed');
    }

    public function test_page_opens_on_bids_rather_than_awards_while_a_month_can_still_be_bid(): void
    {
        $this->travelTo('2026-10-13 12:00:00');
        [$user, $workspace] = $this->workspace();
        $november = BidPackage::query()->findOrFail($workspace->bid_package_id);
        BidAwardReport::factory()->create(['bid_package_id' => $november->id]);
        Livewire::actingAs($user)->test(CrewBids::class)->assertSet('awardReportId', null)->assertSet('packageId', $november->id);

        $this->travelTo('2026-11-13 12:00:00');
        $december = BidPackage::factory()->create(['period' => '2026-12']);
        BidPackage::factory()->create(['period' => '2027-01', 'published_at' => null]);
        Livewire::actingAs($user)->test(CrewBids::class)->assertSet('awardReportId', null)->assertSet('packageId', $december->id)
            ->assertDontSee('Bid window closed');
    }

    public function test_closed_window_is_announced_with_a_sandbox_and_an_open_window_offers_none(): void
    {
        $this->travelTo('2026-10-13 12:00:00');
        [$user] = $this->workspace();
        app(BidWindowStatus::class)->record($this->context('Closed'));
        Livewire::actingAs($user)->test(CrewBids::class)->assertSee('Bid window closed')
            ->assertSee('Kalitta listed this window as closed at 2026-10-13 12:00 UTC')->assertSee('Try sandbox mode');

        app(BidWindowStatus::class)->record($this->context('Open'));

        Livewire::actingAs($user)->test(CrewBids::class)->assertSee('Bid window open')->assertDontSee('Try sandbox mode')
            ->call('enterSandbox')->assertSet('sandbox', false);
    }

    public function test_sandbox_edits_and_practice_submission_never_change_the_saved_list(): void
    {
        config(['crew_bids.submission.enabled' => false]);
        $this->travelTo('2026-10-20 12:00:00');
        [$user, $workspace] = $this->workspace();

        $page = Livewire::actingAs($user)->test(CrewBids::class)
            ->call('enterSandbox')->assertSet('sandbox', true)->assertSet('selections', ['F1'])
            ->assertSee('Sandbox · practice only')->assertDontSee('Replace My bid list with K4 order')
            ->call('add', 'R2')->assertSet('selections', ['F1', 'R2'])
            ->call('move', 'R2', 0)->assertSet('selections', ['R2', 'F1'])
            ->set('goals', ['credit'])->assertSet('dirty', false)
            ->set('showReview', true)->assertSee('Practice submitting')->assertDontSee('Continue to submission')
            ->call('submitSandboxBid')->assertSee('Practice submission complete');

        $this->assertSame(['F1'], $workspace->fresh()->selections);
        $this->assertSame([], $workspace->fresh()->preferences['goals']);
        $this->assertSame(1, $workspace->fresh()->revision);
        $this->assertDatabaseCount('bid_submissions', 0);

        $page->call('remove', 'F1')->assertSet('sandboxSubmitted', false)
            ->call('exitSandbox')->assertSet('sandbox', false)->assertSet('selections', ['F1'])->assertSet('goals', [])
            ->assertDontSee('id="bid-list-drawer"', false);
        $this->assertSame(['F1'], $workspace->fresh()->selections);
    }

    public function test_closed_window_hides_lines_and_the_bid_list_until_the_sandbox_starts(): void
    {
        $this->travelTo('2026-10-20 12:00:00');
        [$user] = $this->workspace();
        $controls = ['aria-label="Available lines"', 'id="bid-list-drawer"', 'x-ref="listTrigger"', 'id="bid-preferences"', 'data-bid-control-toolbar'];

        $page = Livewire::actingAs($user)->test(CrewBids::class)->set('showList', true)->assertSet('showList', false)
            ->assertSee('Enter sandbox mode to browse and practice with a copy');
        foreach ($controls as $control) {
            $page->assertDontSee($control, false);
        }

        $page->call('enterSandbox')->assertDontSee('Enter sandbox mode to browse');
        foreach ($controls as $control) {
            $page->assertSee($control, false);
        }
    }

    /** @param list<mixed> $arguments */
    #[DataProvider('bidChanges')]
    public function test_closed_window_rejects_changes_from_a_page_opened_earlier(string $action, array $arguments): void
    {
        $this->travelTo('2026-10-16 20:59:00');
        [$user, $workspace] = $this->workspace();
        $workspace->update(['selections' => ['F1', 'R2']]);
        $page = Livewire::actingAs($user)->test(CrewBids::class)->call('toggleListEditMode')->set('checkedSelections', ['R2']);
        $this->travelTo('2026-10-16 21:00:01');

        $page->call($action, ...$arguments)->assertHasErrors('workspace')->assertSet('selections', ['F1', 'R2'])->assertSet('goals', [])->assertSet('dirty', false);

        $this->assertSame(['F1', 'R2'], $workspace->fresh()->selections);
        $this->assertSame(1, $workspace->fresh()->revision);
    }

    /** @return array<string, array{string, list<mixed>}> */
    public static function bidChanges(): array
    {
        return [
            'remove' => ['remove', ['F1']],
            'move' => ['move', ['R2', 0]],
            'clear' => ['clearList', []],
            'bulk move' => ['moveCheckedToTop', []],
            'bulk remove' => ['removeChecked', []],
            'preferences' => ['toggleDate', ['2026-11-05']],
        ];
    }

    public function test_an_extension_confirmed_by_kalitta_unlocks_the_bid_list(): void
    {
        $this->travelTo('2026-10-16 21:30:00');
        [$user, $workspace] = $this->workspace();
        $page = Livewire::actingAs($user)->test(CrewBids::class)->assertDontSee('id="bid-list-drawer"', false);

        app(BidWindowStatus::class)->record($this->context('Open'));

        $page->call('add', 'R2')->assertHasNoErrors()->assertSee('id="bid-list-drawer"', false);
        $this->assertSame(['F1', 'R2'], $workspace->fresh()->selections);
    }

    public function test_closed_window_opens_the_chosen_revision_without_carrying_choices_into_it(): void
    {
        $this->travelTo('2026-10-20 12:00:00');
        [$user, $workspace] = $this->workspace();
        $newer = BidPackage::factory()->create();

        Livewire::actingAs($user)->test(CrewBids::class)->assertSet('packageId', $workspace->bid_package_id)->assertDontSee('Review changes')
            ->set('contextPackage', (string) $newer->id)->call('changeContext')
            ->assertSet('packageId', $newer->id)->assertSet('pendingPackageId', null);

        $this->assertDatabaseCount('bid_workspaces', 1);
    }

    public function test_sandbox_actions_are_rejected_when_they_do_not_apply(): void
    {
        $this->travelTo('2026-10-20 12:00:00');
        [$user] = $this->workspace();
        $page = Livewire::actingAs($user)->test(CrewBids::class);

        $page->call('submitSandboxBid')->assertStatus(422);
        Livewire::actingAs($user)->test(CrewBids::class)->call('enterSandbox')->call('confirmRevision')->assertStatus(422);
    }

    /** @return array{User, BidWorkspace} */
    private function workspace(): array
    {
        $user = User::factory()->crewBidsAccess()->create();
        $package = BidPackage::factory()->create();

        return [$user, BidWorkspace::factory()->create([
            'user_id' => $user->id, 'bid_package_id' => $package->id, 'seat' => 'FO', 'selections' => ['F1'], 'revision' => 1,
            'preferences' => ['goals' => [], 'days_off' => [], 'start_city' => '', 'initialized' => true],
        ])];
    }

    /** @return array{account_matches_input: bool, period: string, fleet: string, window_status: string} */
    private function context(string $listed): array
    {
        return ['account_matches_input' => true, 'period' => '2026-11', 'fleet' => '777', 'window_status' => $listed];
    }
}
