<?php

namespace Tests\Feature;

use App\Actions\CrewBids\BuildCrewBidsPageData;
use App\DTOs\CrewBidBrowseCriteria;
use App\Enums\CrewBidSort;
use App\Models\BidPackage;
use App\Models\BidWorkspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BuildCrewBidsPageDataTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<string> $expectedIds */
    #[DataProvider('sortModes')]
    public function test_typed_sort_modes_preserve_their_browsing_order(CrewBidSort $sort, array $expectedIds): void
    {
        $package = BidPackage::factory()->create();
        $payload = $package->payload;
        $payload['lines']['F1']['block'] = 100;
        $payload['lines']['F3'] = array_replace($payload['lines']['F1'], ['id' => 'F3', 'credit' => 6000, 'block' => 50]);
        $payload['lines']['F3']['calendar']['2026-11-16'] = ['status' => 'occupied', 'activity' => 'Trip / occupied'];
        $package->update(['payload' => $payload]);
        $user = User::factory()->admin()->create();
        $criteria = new CrewBidBrowseCriteria(seat: 'FO', preferences: ['goals' => ['credit'], 'days_off' => [], 'start_city' => '', 'initialized' => false], sort: $sort);

        $data = app(BuildCrewBidsPageData::class)->handle($package, $user, $criteria);

        $this->assertSame($expectedIds, array_column($data->browse->lines, 'id'));
    }

    /** @return array<string, array{CrewBidSort, list<string>}> */
    public static function sortModes(): array
    {
        return [
            'best match' => [CrewBidSort::BestMatch, ['F3', 'F1']],
            'credit' => [CrewBidSort::Credit, ['F3', 'F1']],
            'block' => [CrewBidSort::Block, ['F1', 'F3']],
            'days off' => [CrewBidSort::DaysOff, ['F1', 'F3']],
            'unavailable pay' => [CrewBidSort::Pay, ['F1', 'F3']],
            'line ID' => [CrewBidSort::LineId, ['F1', 'F3']],
            'empty bid list' => [CrewBidSort::MyBidList, ['F1', 'F3']],
        ];
    }

    public function test_no_package_produces_empty_browsing_and_calendar_data(): void
    {
        $user = User::factory()->admin()->create();
        $criteria = new CrewBidBrowseCriteria(
            seat: 'FO',
            preferences: ['goals' => [], 'days_off' => [], 'start_city' => '', 'initialized' => false],
        );

        $data = app(BuildCrewBidsPageData::class)->handle(null, $user, $criteria);
        $viewData = $data->toViewData();

        $this->assertNull($data->package);
        $this->assertSame([], $viewData['lines']);
        $this->assertSame([], $viewData['allLines']);
        $this->assertSame([], $viewData['selected']);
        $this->assertSame([], $viewData['cities']);
        $this->assertSame([], $viewData['layoverCities']);
        $this->assertSame([], $viewData['lineCards']);
        $this->assertSame([], $data->dates);
        $this->assertNull($data->monthLabel);
        $this->assertNull($data->packageStartDate);
        $this->assertNull($data->packageEndDate);
        $this->assertNull($data->latest);
        $this->assertNull($data->target);
        $this->assertSame([], $data->revisionChanges);
        $this->assertSame(0, $viewData['total']);
        $this->assertSame(0, $data->activeFilterCount);
        $this->assertSame('No active browsing filters', $data->activeFilterSummary);
        $this->assertNull($data->aiPrompt);
    }

    public function test_filtered_page_retains_manual_ranks_and_unavailable_selected_choices(): void
    {
        $package = BidPackage::factory()->create();
        $payload = $package->payload;
        $payload['lines']['F3'] = array_replace($payload['lines']['F1'], ['id' => 'F3', 'credit' => 4200]);
        $package->update(['payload' => $payload]);
        $user = User::factory()->admin()->create();
        $criteria = new CrewBidBrowseCriteria(
            seat: 'FO',
            preferences: ['goals' => [], 'days_off' => [], 'start_city' => '', 'initialized' => true],
            selections: ['missing', 'R2', 'F3'],
            minimumCredit: 70,
        );

        $data = app(BuildCrewBidsPageData::class)->handle($package, $user, $criteria);
        $viewData = $data->toViewData();

        $this->assertSame(['F3'], array_column($viewData['lines'], 'id'));
        $this->assertSame(['F1', 'R2', 'F3'], array_keys($viewData['allLines']));
        $this->assertSame(['missing', 'R2', 'F3'], array_column($viewData['selected'], 'id'));
        $this->assertSame([
            'id' => 'missing', 'credit_label' => 'Not available', 'block_label' => 'Not available',
            'days_off' => null, 'warnings' => ['Unavailable in this revision'],
        ], $viewData['selected'][0]);
        $this->assertSame('F3', $data->lineCards[0]->id);
        $this->assertSame(3, $data->lineCards[0]->rank);
        $this->assertSame(2, $viewData['total']);
        $this->assertSame(['ANC'], $viewData['cities']);
        $this->assertSame("1. missing\n2. R2\n3. F3", $data->copyText);
        $this->assertNull($data->aiPrompt);
        $this->assertSame(1, $data->activeFilterCount);
        $this->assertSame('Min credit 70h', $data->activeFilterSummary);
        $this->assertSame($payload, $package->fresh()->payload);
    }

    public function test_ai_form_prompt_rejects_repeated_portal_numbers(): void
    {
        $package = BidPackage::factory()->create();
        $payload = $package->payload;
        $payload['lines']['Q1'] = array_replace($payload['lines']['R2'], ['id' => 'Q1']);
        $package->update(['payload' => $payload]);
        $user = User::factory()->admin()->create();
        $criteria = new CrewBidBrowseCriteria(
            seat: 'FO',
            preferences: ['goals' => [], 'days_off' => [], 'start_city' => '', 'initialized' => true],
            selections: ['F1', 'Q1'],
        );

        $data = app(BuildCrewBidsPageData::class)->handle($package, $user, $criteria);

        $this->assertNull($data->aiPrompt);
    }

    public function test_package_queries_use_the_supplied_users_seat_and_draft_ownership(): void
    {
        $user = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();
        $this->actingAs($other);
        $package = BidPackage::factory()->create();
        $ownedArchive = BidPackage::factory()->create(['archived_at' => now()]);
        $otherSeatArchive = BidPackage::factory()->create(['archived_at' => now()]);
        $otherUserArchive = BidPackage::factory()->create(['archived_at' => now()]);
        BidWorkspace::factory()->create(['user_id' => $user->id, 'bid_package_id' => $ownedArchive->id, 'seat' => 'FO']);
        BidWorkspace::factory()->create(['user_id' => $user->id, 'bid_package_id' => $otherSeatArchive->id, 'seat' => 'CA']);
        BidWorkspace::factory()->create(['user_id' => $other->id, 'bid_package_id' => $otherUserArchive->id, 'seat' => 'FO']);
        $revision = BidPackage::factory()->create();
        BidPackage::factory()->create(['archived_at' => now()]);
        $foreignDraft = BidPackage::factory()->create(['imported_by' => $other->id, 'published_at' => null]);
        $criteria = new CrewBidBrowseCriteria(
            seat: 'FO',
            preferences: ['goals' => [], 'days_off' => [], 'start_city' => '', 'initialized' => true],
        );

        $data = app(BuildCrewBidsPageData::class)->handle($package, $user, $criteria, $foreignDraft->id, $revision->id);

        $this->assertSame([$revision->id, $ownedArchive->id, $package->id], array_column($data->packages, 'id'));
        $this->assertSame($revision->id, $data->latest?->id);
        $this->assertSame($revision->id, $data->target?->id);
        $this->assertNull($data->draft);
        $this->assertSame([], $data->revisionChanges);
    }

    public function test_owned_draft_and_current_package_are_summarized_for_the_page(): void
    {
        $user = User::factory()->admin()->create();
        $package = BidPackage::factory()->create(['archived_at' => now()]);
        $draft = BidPackage::factory()->create(['imported_by' => $user->id, 'published_at' => null, 'period' => '2026-12', 'source_revision' => 'LINES_5']);
        $criteria = new CrewBidBrowseCriteria(
            seat: 'FO',
            preferences: ['goals' => [], 'days_off' => [], 'start_city' => '', 'initialized' => true],
        );

        $data = app(BuildCrewBidsPageData::class)->handle($package, $user, $criteria, $draft->id);
        $summary = $data->package;
        $preview = $data->draft;

        $this->assertNotNull($summary);
        $this->assertNotNull($preview);
        $this->assertSame($package->id, $summary->id);
        $this->assertSame('2026-11', $summary->period);
        $this->assertSame('777', $summary->fleet);
        $this->assertSame('LINES_4 / 94.PUBLISH', $summary->sourceRevision);
        $this->assertTrue($summary->isArchived);
        $this->assertSame(['overview' => true, 'lines' => true, 'trips' => false], $data->packageCoverage);

        $this->assertSame($draft->id, $preview->package->id);
        $this->assertSame('2026-12', $preview->package->period);
        $this->assertSame('LINES_5', $preview->package->sourceRevision);
        $this->assertFalse($preview->package->isArchived);
        $this->assertSame(2, $preview->lineCount);
        $this->assertSame(0, $preview->tripCount);
        $this->assertSame(['overview' => true, 'lines' => true, 'trips' => false], $preview->coverage);
    }
}
