<?php

namespace Tests\Feature;

use App\Actions\CrewBids\BuildCrewBidsPageData;
use App\DTOs\CrewBidBrowseCriteria;
use App\Enums\CrewBidSort;
use App\Livewire\CrewBids;
use App\Models\BidPackage;
use App\Models\BidSubmission;
use App\Models\BidWorkspace;
use App\Models\User;
use App\Services\CrewBids\ResolveSubmittedBidOrder;
use App\View\Models\CrewBidsPageData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BidsBeforeDeadline;
use Tests\TestCase;

class CrewBidSubmittedOrderTest extends TestCase
{
    use BidsBeforeDeadline;
    use RefreshDatabase;

    public function test_submitted_ranks_are_independent_of_draft_ranks_and_sorting_is_read_only(): void
    {
        Http::preventStrayRequests();
        $workspace = $this->workspace();
        $submission = $this->matched($workspace);
        $original = $workspace->fresh()->getAttributes();
        $review = $submission->review;

        $data = $this->page($workspace);

        $this->assertSame(['F10', 'F3', 'F1', 'F20'], array_column($data->lineCards, 'id'));
        $this->assertSame([2, 5, null, null], array_column($data->lineCards, 'submittedRank'));
        $this->assertSame([null, 1, 2, null], array_column($data->lineCards, 'rank'));
        $this->assertSame("1. F3\n2. F1", $data->copyText);
        $this->assertStringContainsString("1 3\n2 1", $data->aiPrompt);
        $this->assertSame('2026-10-13 12:00:00', $data->submittedOrder->checkedAt->utc()->format('Y-m-d H:i:s'));
        $this->assertSame($original, $workspace->fresh()->getAttributes());
        $this->assertSame($review, $submission->fresh()->review);
        $this->assertSame('matched', $submission->fresh()->status);
        $this->assertDatabaseCount('bid_submissions', 1);
        Http::assertNothingSent();
    }

    public function test_filters_and_tabs_keep_rank_gaps_and_exclude_missing_or_ineligible_lines(): void
    {
        $workspace = $this->workspace();
        $this->matched($workspace);

        $filtered = $this->page($workspace, minimumCredit: 70);
        $reserve = $this->page($workspace, tab: 'reserve');
        $selected = $this->page($workspace, selectedOnly: true);

        $this->assertSame(['F3'], array_column($filtered->lineCards, 'id'));
        $this->assertSame(5, $filtered->lineCards[0]->submittedRank);
        $this->assertSame(['R2'], array_column($reserve->lineCards, 'id'));
        $this->assertSame(1, $reserve->lineCards[0]->submittedRank);
        $this->assertSame(['F3', 'F1'], array_column($selected->lineCards, 'id'));
        $this->assertArrayNotHasKey('F4', $reserve->browse->allLines);
        $this->assertArrayNotHasKey('F99', $reserve->browse->allLines);
    }

    public function test_other_sorts_hide_submitted_ranks_and_keep_their_existing_order(): void
    {
        $workspace = $this->workspace();
        $this->matched($workspace);

        $data = $this->page($workspace, sort: CrewBidSort::LineId);

        $this->assertSame(['F1', 'F3', 'F10', 'F20'], array_column($data->lineCards, 'id'));
        $this->assertSame([null, null, null, null], array_column($data->lineCards, 'submittedRank'));
    }

    public function test_my_bid_list_sort_uses_manual_order_then_unselected_line_ids_independently_of_submitted_order(): void
    {
        Http::preventStrayRequests();
        $workspace = $this->workspace();
        $submission = $this->matched($workspace);
        $original = $workspace->fresh()->getAttributes();

        $data = $this->page($workspace, sort: CrewBidSort::MyBidList);

        $this->assertSame(['F3', 'F1', 'F10', 'F20'], array_column($data->lineCards, 'id'));
        $this->assertSame([1, 2, null, null], array_column($data->lineCards, 'rank'));
        $this->assertSame([null, null, null, null], array_column($data->lineCards, 'submittedRank'));
        $this->assertSame("1. F3\n2. F1", $data->copyText);
        $this->assertSame($original, $workspace->fresh()->getAttributes());
        $this->assertSame('matched', $submission->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_my_bid_list_sort_respects_filters_tabs_and_selected_only_without_renumbering_choices(): void
    {
        $workspace = $this->workspace();
        $workspace->update(['selections' => ['R2', 'F10', 'F3', 'F1', 'F99', 'F4']]);

        $filtered = $this->page($workspace, minimumCredit: 70, sort: CrewBidSort::MyBidList);
        $reserve = $this->page($workspace, tab: 'reserve', sort: CrewBidSort::MyBidList);
        $selected = $this->page($workspace, selectedOnly: true, sort: CrewBidSort::MyBidList);

        $this->assertSame(['F3'], array_column($filtered->lineCards, 'id'));
        $this->assertSame(3, $filtered->lineCards[0]->rank);
        $this->assertSame(['R2'], array_column($reserve->lineCards, 'id'));
        $this->assertSame(1, $reserve->lineCards[0]->rank);
        $this->assertSame(['F10', 'F3', 'F1'], array_column($selected->lineCards, 'id'));
        $this->assertSame([2, 3, 4], array_column($selected->lineCards, 'rank'));
        $this->assertSame(['R2', 'F10', 'F3', 'F1', 'F99', 'F4'], array_column($selected->browse->selected, 'id'));
    }

    public function test_livewire_my_bid_list_option_precedes_submitted_order_and_follows_manual_reordering(): void
    {
        $workspace = $this->workspace();
        $component = Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class);
        $component->assertSeeInOrder(['My Bid List', 'Submitted bid order']);
        $component->set('sort', 'my_bid_list')->assertHasNoErrors()->assertSet('sort', 'my_bid_list');

        $this->assertSame(['F3', 'F1', 'F10', 'F20'], array_column($component->viewData('lineCards'), 'id'));
        $this->assertSame(7, $workspace->fresh()->revision);
        $component->call('move', 'F1', 0)->assertHasNoErrors()->assertSet('sort', 'my_bid_list');
        $this->assertSame(['F1', 'F3', 'F10', 'F20'], array_column($component->viewData('lineCards'), 'id'));
        $this->assertSame(['F1', 'F3'], $workspace->fresh()->selections);
        $component->call('clearList')->assertHasNoErrors()->assertSet('sort', 'my_bid_list');
        $this->assertSame(['F1', 'F3', 'F10', 'F20'], array_column($component->viewData('lineCards'), 'id'));
        $this->assertSame([], $workspace->fresh()->selections);
        $this->assertDatabaseCount('bid_submissions', 0);
    }

    public function test_my_bid_list_sort_uses_the_active_package_workspace_after_context_changes(): void
    {
        $workspace = $this->workspace();
        $package = BidPackage::factory()->create(['period' => '2026-12']);
        $payload = $package->payload;
        $payload['lines']['F3'] = array_replace($payload['lines']['F1'], ['id' => 'F3']);
        $package->update(['payload' => $payload]);
        BidWorkspace::factory()->create(['user_id' => $workspace->user_id, 'bid_package_id' => $package->id, 'selections' => ['F1', 'F3'], 'updated_at' => now()->subDay()]);

        $component = Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class)->set('sort', 'my_bid_list')
            ->set('contextPackage', (string) $package->id)->call('changeContext')->assertHasNoErrors()->assertSet('sort', 'my_bid_list');

        $this->assertSame(['F1', 'F3'], array_column($component->viewData('lineCards'), 'id'));
        $this->assertSame(['F3', 'F1'], $workspace->fresh()->selections);
        $this->assertSame(7, $workspace->fresh()->revision);
    }

    /** @param array<string, mixed> $attributes
     * @param  array<string, mixed>  $reviewOverrides
     */
    #[DataProvider('unusableEvidence')]
    public function test_unusable_evidence_does_not_establish_submitted_order(array $attributes, array $reviewOverrides): void
    {
        $workspace = $this->workspace();
        $submission = $this->matched($workspace, $attributes);
        $review = $submission->review;
        foreach ($reviewOverrides as $key => $value) {
            Arr::set($review, $key, $value);
        }
        $submission->update(['review' => $review]);

        $order = app(ResolveSubmittedBidOrder::class)->resolve(User::findOrFail($workspace->user_id), BidPackage::findOrFail($workspace->bid_package_id), 'FO');

        $this->assertFalse($order->available());
        $this->assertSame([], $order->ranks);
        $this->assertNull($order->checkedAt);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function unusableEvidence(): array
    {
        return [
            'review only' => [['status' => 'reviewed', 'attempted_at' => null], []],
            'stale review' => [['status' => 'stale', 'attempted_at' => null], []],
            'unknown attempt' => [['status' => 'unknown'], []],
            'nonmatching report' => [['status' => 'not_matched'], []],
            'unchecked report' => [['reconciled_at' => null], []],
            'no attempt' => [['attempted_at' => null], []],
            'check predates attempt' => [['reconciled_at' => '2026-10-13 11:00:00'], []],
            'period mismatch' => [[], ['context.period' => '2026-12']],
            'fleet mismatch' => [[], ['context.fleet' => '747']],
            'seat mismatch' => [[], ['context.seat' => 'CA']],
            'unbound account' => [[], ['context.account_matches_input' => false]],
            'missing package context' => [[], ['context.package_id' => null]],
            'missing portal revision' => [[], ['context.package_revision' => null]],
            'local revision changed' => [[], ['local_revision' => 'Different release']],
            'fingerprint changed' => [[], ['local_package_fingerprint' => 'Different package']],
            'payload changed' => [[], ['local_payload_hash' => 'Different payload']],
            'duplicate IDs' => [[], ['selections' => ['F1', 'F1'], 'numbers' => [1, 1]]],
            'duplicate portal numbers' => [[], ['selections' => ['F1', 'R1'], 'numbers' => [1, 1]]],
            'unmapped ID' => [[], ['selections' => ['X1'], 'numbers' => [1]]],
            'mismatched report numbers' => [[], ['numbers' => [1, 2, 3]]],
            'empty order' => [[], ['selections' => [], 'numbers' => []]],
            'non-list order' => [[], ['selections' => [1 => 'F1']]],
        ];
    }

    #[DataProvider('blockingAttempts')]
    public function test_newer_attempts_prevent_reusing_an_older_match(string $status): void
    {
        $workspace = $this->workspace();
        $old = $this->matched($workspace);
        $this->matched($workspace, ['status' => $status, 'attempted_at' => now()->addMinute(), 'reconciled_at' => null]);
        $old->update(['reconciled_at' => now()->addMinutes(2)]);

        $order = app(ResolveSubmittedBidOrder::class)->resolve(User::findOrFail($workspace->user_id), BidPackage::findOrFail($workspace->bid_package_id), 'FO');

        $this->assertFalse($order->available());
    }

    /** @return array<string, array{string}> */
    public static function blockingAttempts(): array
    {
        return ['unknown' => ['unknown'], 'nonmatching' => ['not_matched'], 'stale attempted review' => ['stale']];
    }

    public function test_newest_match_wins_while_unattempted_reviews_do_not_replace_it(): void
    {
        $workspace = $this->workspace();
        $this->matched($workspace, ['attempted_at' => now()->subHour()]);
        $new = $this->matched($workspace);
        $review = $new->review;
        $review['selections'] = ['F3', 'F10'];
        $review['numbers'] = [3, 10];
        $new->update(['review' => $review]);
        $this->matched($workspace, ['status' => 'reviewed', 'attempted_at' => null, 'created_at' => now()->addMinute()]);

        $order = app(ResolveSubmittedBidOrder::class)->resolve(User::findOrFail($workspace->user_id), BidPackage::findOrFail($workspace->bid_package_id), 'FO');

        $this->assertSame(['F3' => 1, 'F10' => 2], $order->ranks);
    }

    public function test_existing_matched_reviews_remain_usable_without_new_package_metadata(): void
    {
        $workspace = $this->workspace();
        $submission = $this->matched($workspace);
        $review = $submission->review;
        unset($review['local_package_fingerprint'], $review['local_payload_hash']);
        $submission->update(['review' => $review]);

        $order = app(ResolveSubmittedBidOrder::class)->resolve(User::findOrFail($workspace->user_id), BidPackage::findOrFail($workspace->bid_package_id), 'FO');

        $this->assertSame(['R2' => 1, 'F10' => 2, 'F99' => 3, 'F4' => 4, 'F3' => 5], $order->ranks);
    }

    public function test_unreadable_encrypted_evidence_makes_the_source_unavailable(): void
    {
        $workspace = $this->workspace();
        $submission = $this->matched($workspace);
        DB::table('bid_submissions')->where('id', $submission->id)->update(['review' => 'Unreadable ciphertext']);

        $order = app(ResolveSubmittedBidOrder::class)->resolve(User::findOrFail($workspace->user_id), BidPackage::findOrFail($workspace->bid_package_id), 'FO');

        $this->assertFalse($order->available());
    }

    public function test_sources_are_isolated_by_user_package_seat_and_record_owner(): void
    {
        $workspace = $this->workspace();
        $submission = $this->matched($workspace);
        $user = User::findOrFail($workspace->user_id);
        $other = User::factory()->admin()->create();
        $package = BidPackage::findOrFail($workspace->bid_package_id);
        $resolver = app(ResolveSubmittedBidOrder::class);

        $this->assertFalse($resolver->resolve($other, $package, 'FO')->available());
        $this->assertFalse($resolver->resolve($user, BidPackage::factory()->create(), 'FO')->available());
        $this->assertFalse($resolver->resolve($user, $package, 'CA')->available());
        $submission->update(['user_id' => $other->id]);
        $this->assertFalse($resolver->resolve($user, $package, 'FO')->available());
    }

    public function test_livewire_shows_source_and_separate_ranks_without_saving_or_contacting_the_portal(): void
    {
        Http::preventStrayRequests();
        $workspace = $this->workspace();
        $this->matched($workspace);

        $component = Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class)
            ->set('sort', 'submitted')->assertHasNoErrors()
            ->assertSee('Submitted #2')->assertSee('Selected #1')
            ->assertSee('2026-10-13 12:00:00 UTC')->assertSet('selections', ['F3', 'F1']);

        $this->assertSame(['F10', 'F3', 'F1', 'F20'], array_column($component->viewData('lineCards'), 'id'));
        $this->assertSame(7, $workspace->fresh()->revision);
        $this->assertSame(['F3', 'F1'], $workspace->fresh()->selections);
        Http::assertNothingSent();
    }

    public function test_a_local_save_is_distinct_from_an_unconfirmed_kalitta_submission(): void
    {
        config(['crew_bids.submission.enabled' => true]);
        $workspace = $this->workspace();

        Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class)
            ->assertSee('Saved')->assertSee('Not checked')
            ->assertSee('Saving locally does not submit your bid.')
            ->assertSee('Retry local save')->assertSee('Choose Review bid, then Continue to submission')
            ->assertDontSee('Matches last K4 check');

        $this->assertSame(7, $workspace->fresh()->revision);
    }

    public function test_split_list_control_exposes_report_details_without_opening_the_drawer_or_saving(): void
    {
        $workspace = $this->workspace();
        $submission = $this->matched($workspace, ['reconciled_at' => '2026-10-13 18:59:16']);

        $component = Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class)
            ->assertSee('x-ref="listTrigger"', false)->assertSee('x-ref="statusTrigger"', false)
            ->assertSee('aria-controls="bid-status-popover"', false)
            ->assertSee('aria-labelledby="bid-status-title"', false)
            ->assertSee('Differs from last K4 check')->assertDontSee('Matches last K4 check')
            ->assertSee('Last local save:')->assertSee('2026-10-13 18:59:16 UTC')
            ->assertSet('showList', false);

        $html = $component->html();
        $statusPanel = substr($html, strpos($html, 'id="bid-status-popover"'));
        $statusPanel = substr($statusPanel, 0, strpos($statusPanel, '</section>'));
        $this->assertStringContainsString('2026-10-13 18:59:16 UTC', $statusPanel);
        $this->assertSame(7, $workspace->fresh()->revision);
        $this->assertSame('matched', $submission->fresh()->status);
    }

    public function test_submission_status_follows_report_matches_draft_changes_and_uncertain_attempts(): void
    {
        $workspace = $this->workspace();
        $submission = $this->matched($workspace);
        $review = $submission->review;
        $review['selections'] = ['F3', 'F1'];
        $review['numbers'] = [3, 1];
        $submission->update(['review' => $review]);
        $component = Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class);

        $component->assertSee('Saved')->assertSee('Matches last K4 check')
            ->assertSee('This list matches the Kalitta report checked 2026-10-13 12:00:00 UTC.');
        $component->call('move', 'F1', 0)->assertHasNoErrors()
            ->assertSee('Saved')->assertSee('Differs from last K4 check')->assertDontSee('Matches last K4 check')
            ->assertSee('Review your current order before submitting it to Kalitta.');
        $this->matched($workspace, ['status' => 'unknown', 'attempted_at' => now()->addMinute(), 'reconciled_at' => null]);
        $component->call('$refresh')->assertSee('Not checked')->assertDontSee('Matches last K4 check');

        $this->assertSame(['F1', 'F3'], $workspace->fresh()->selections);
        $this->assertSame('matched', $submission->fresh()->status);
    }

    public function test_add_matching_appends_in_submitted_display_order_and_preserves_existing_ranks(): void
    {
        $workspace = $this->workspace();
        $this->matched($workspace);

        Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class)
            ->set('sort', 'submitted')->call('addMatching')->assertHasNoErrors()
            ->assertSet('selections', ['F3', 'F1', 'F10', 'F20']);

        $this->assertSame(['F3', 'F1', 'F10', 'F20'], $workspace->fresh()->selections);
    }

    public function test_missing_source_disables_option_and_resets_a_client_selected_submitted_sort(): void
    {
        $workspace = $this->workspace();

        Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class)
            ->assertSee('<option value="submitted" disabled>Submitted bid order</option>', false)
            ->set('sort', 'submitted')->assertSet('sort', 'best')
            ->assertSee('No confirmed submitted order available. Switched to Best match.');

        $this->assertSame(7, $workspace->fresh()->revision);
    }

    public function test_context_switch_and_new_uncertain_attempt_reset_sort_with_a_notice(): void
    {
        $workspace = $this->workspace();
        $this->matched($workspace);
        $otherPackage = BidPackage::factory()->create(['period' => '2026-12']);
        $component = Livewire::actingAs(User::findOrFail($workspace->user_id))->test(CrewBids::class)->set('sort', 'submitted');

        $component->set('contextPackage', (string) $otherPackage->id)->call('changeContext')
            ->assertSet('packageId', $otherPackage->id)->assertSet('sort', 'best')
            ->assertSee('No confirmed submitted order available. Switched to Best match.');
        $component->set('contextPackage', (string) $workspace->bid_package_id)->call('changeContext')->set('sort', 'submitted');
        $this->matched($workspace, ['status' => 'unknown', 'attempted_at' => now()->addMinute(), 'reconciled_at' => null]);
        $component->call('$refresh')->assertSet('sort', 'best')
            ->assertSee('No confirmed submitted order available. Switched to Best match.');
    }

    private function workspace(): BidWorkspace
    {
        $this->travelTo('2026-10-13 12:00:00');
        $package = BidPackage::factory()->create();
        $payload = $package->payload;
        foreach (['F3', 'F4', 'F10', 'F20'] as $id) {
            $payload['lines'][$id] = array_replace($payload['lines']['F1'], ['id' => $id]);
        }
        $payload['lines']['F3']['credit'] = 4500;
        $payload['lines']['F4']['first_officers'] = 0;
        $package->update(['payload' => $payload]);

        return BidWorkspace::factory()->create(['user_id' => User::factory()->admin(), 'bid_package_id' => $package->id,
            'revision' => 7, 'selections' => ['F3', 'F1']]);
    }

    /** @param array<string, mixed> $attributes */
    private function matched(BidWorkspace $workspace, array $attributes = []): BidSubmission
    {
        $package = BidPackage::findOrFail($workspace->bid_package_id);

        return BidSubmission::factory()->create(array_replace([
            'user_id' => $workspace->user_id, 'bid_workspace_id' => $workspace->id, 'status' => 'matched',
            'attempted_at' => now()->subMinute(), 'reconciled_at' => now(),
            'review' => ['context' => ['account_matches_input' => true, 'period' => $package->period, 'fleet' => $package->fleet,
                'seat' => $workspace->seat, 'package_id' => 4000, 'package_revision' => 1],
                'local_revision' => $package->source_revision, 'local_package_fingerprint' => $package->fingerprint,
                'local_payload_hash' => hash('sha256', json_encode($package->payload, JSON_THROW_ON_ERROR)),
                'selections' => ['R2', 'F10', 'F99', 'F4', 'F3'], 'numbers' => [2, 10, 99, 4, 3]],
        ], $attributes));
    }

    private function page(BidWorkspace $workspace, string $tab = 'flying', ?int $minimumCredit = null, bool $selectedOnly = false, CrewBidSort $sort = CrewBidSort::Submitted): CrewBidsPageData
    {
        return app(BuildCrewBidsPageData::class)->handle(BidPackage::findOrFail($workspace->bid_package_id), User::findOrFail($workspace->user_id), new CrewBidBrowseCriteria(
            seat: $workspace->seat, preferences: $workspace->preferences, selections: $workspace->selections,
            tab: $tab, sort: $sort, minimumCredit: $minimumCredit, selectedOnly: $selectedOnly,
        ));
    }
}
