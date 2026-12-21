<?php

namespace App\Actions\CrewBids;

use App\DTOs\CrewBidBrowseCriteria;
use App\Enums\CrewBidGoal;
use App\Enums\CrewBidSort;
use App\Mappers\BidPackageMapper;
use App\Models\BidPackage;
use App\Models\CrewBidPayProfile;
use App\Models\User;
use App\Services\CrewBids\BidWindowStatus;
use App\Services\CrewBids\BrowseBidLines;
use App\Services\CrewBids\CompareBidPackageRevision;
use App\Services\CrewBids\ResolveSubmittedBidOrder;
use App\ValueObjects\CrewBidLineId;
use App\View\Models\BidWindowViewModel;
use App\View\Models\CrewBidLineViewModel;
use App\View\Models\CrewBidsPageData;
use App\View\Models\CrewBidSubmissionStatusViewModel;
use Carbon\CarbonImmutable;

class BuildCrewBidsPageData
{
    public function __construct(
        private BrowseBidLines $browseBidLines,
        private CompareBidPackageRevision $compareRevision,
        private ResolveSubmittedBidOrder $submittedOrder,
        private BidPackageMapper $packages,
        private BidWindowStatus $windowStatus,
    ) {}

    public function handle(?BidPackage $package, User $user, CrewBidBrowseCriteria $criteria, ?int $draftId = null, ?int $pendingPackageId = null): CrewBidsPageData
    {
        $submittedOrder = $criteria->submittedOrder ?? $this->submittedOrder->resolve($user, $package, $criteria->seat);
        $criteria = $criteria->withSubmittedOrder($submittedOrder);
        $profile = CrewBidPayProfile::query()->where('user_id', $user->id)->first() ?? new CrewBidPayProfile;
        $context = $package === null ? [] : $profile->context($package->id, $criteria->seat, $user);
        $browse = $this->browseBidLines->browse($package, $criteria, $context);
        $month = $package === null ? null : CarbonImmutable::parse($package->period.'-01', 'UTC');
        $target = $pendingPackageId === null ? null : BidPackage::query()->whereNotNull('published_at')->find($pendingPackageId);
        $draft = $draftId === null ? null : BidPackage::query()->where('imported_by', $user->id)->find($draftId);
        $latest = $package === null ? null : BidPackage::query()->whereNotNull('published_at')->whereNull('archived_at')
            ->where('period', $package->period)->where('fleet', $package->fleet)->where('id', '>', $package->id)->latest('id')->first();
        $ranks = array_flip($criteria->selections);
        $goals = $criteria->rankingGoals();
        $showBlocks = in_array(CrewBidGoal::Blocks, $goals, true);
        $filterSummaries = $this->filterSummaries($criteria);
        $activeFilters = array_merge(...array_values($filterSummaries));
        if ($criteria->selectedOnly) {
            $activeFilters[] = 'Selected only';
        }

        return new CrewBidsPageData(
            package: $package === null ? null : $this->packages->summary($package),
            packageCoverage: $package === null ? [] : $this->packages->coverage($package),
            packages: $this->packages->summaries(BidPackage::query()->where('fleet', $package->fleet ?? $user->crew_bid_fleet_preference)->whereNotNull('published_at')
                ->where(fn ($query) => $query->whereNull('archived_at')->orWhereHas('workspaces', fn ($query) => $query->where('user_id', $user->id)->where('seat', $criteria->seat)))
                ->orderByDesc('period')->orderByDesc('id')->get(['id', 'period', 'fleet', 'source_revision', 'archived_at'])),
            browse: $browse,
            lineCards: array_map(static fn (array $line): CrewBidLineViewModel => CrewBidLineViewModel::fromLine(
                line: $line,
                rank: isset($ranks[$line['id']]) ? $ranks[$line['id']] + 1 : null,
                showBlocks: $showBlocks,
                goals: $goals,
                submittedRank: $criteria->sort === CrewBidSort::Submitted && $submittedOrder->available() ? ($submittedOrder->ranks[$line['id']] ?? null) : null,
            ), $browse->lines),
            unselectedMatchCount: count(array_diff(array_column($browse->lines, 'id'), $criteria->selections)),
            filterSummaries: $filterSummaries,
            activeFilterCount: count($activeFilters),
            activeFilterSummary: $activeFilters === [] ? 'No active browsing filters' : implode(' · ', $activeFilters),
            dates: $this->dates($month),
            calendarOffset: $month->dayOfWeek ?? 0,
            monthLabel: $month?->format('F Y'),
            packageStartDate: $month?->format('Y-m-d'),
            packageEndDate: $month?->endOfMonth()->format('Y-m-d'),
            trips: $package->payload['trips'] ?? [],
            draft: $draft === null ? null : $this->packages->draftPreview($draft),
            target: $target === null ? null : $this->packages->summary($target),
            revisionChanges: $this->compareRevision->compare($package, $target, $criteria->seat, $criteria->selections, $criteria->preferences),
            latest: $latest === null ? null : $this->packages->summary($latest),
            copyText: implode("\n", array_map(fn (string $id, int $index): string => ($index + 1).'. '.$id, $criteria->selections, array_keys($criteria->selections))),
            aiPrompt: $this->aiPrompt($criteria->selections, $browse->allLines),
            goalLabels: CrewBidGoal::options(),
            submittedOrder: $submittedOrder,
            submissionStatus: CrewBidSubmissionStatusViewModel::fromOrder($submittedOrder, $criteria->selections),
            bidWindow: $package === null ? null : BidWindowViewModel::fromWindow($this->windowStatus->for($package->period, $package->fleet)),
        );
    }

    /**
     * @param  list<string>  $selections
     * @param  array<string, array<string, mixed>>  $availableLines
     */
    private function aiPrompt(array $selections, array $availableLines): ?string
    {
        if ($selections === []) {
            return null;
        }

        $values = [];
        $rows = [];
        foreach ($selections as $index => $id) {
            $lineNumber = CrewBidLineId::lineNumberFromId($id);
            if (! isset($availableLines[$id]) || $lineNumber === null || isset($values[$lineNumber])) {
                return null;
            }

            $values[$lineNumber] = true;
            $rows[] = ($index + 1).' '.$lineNumber;
        }

        return 'Fill in the form using the following list where the leading number is the **Rank** (the form field number) and the second number is the **Value** to be entered into that field. The input fields follow the ID pattern `ContentPlaceHolder1_tb_l{Rank}`.'."\n\n".implode("\n", $rows);
    }

    /** @return list<array{date: string, day: int, weekday: string}> */
    private function dates(?CarbonImmutable $month): array
    {
        $dates = [];
        for ($day = 1; $month !== null && $day <= $month->daysInMonth; $day++) {
            $date = $month->addDays($day - 1);
            $dates[] = ['date' => $date->format('Y-m-d'), 'day' => $day, 'weekday' => $date->format('D')];
        }

        return $dates;
    }

    /** @return array{credit: list<string>, work_pattern: list<string>, airports: list<string>} */
    private function filterSummaries(CrewBidBrowseCriteria $criteria): array
    {
        $airports = [];
        if ($criteria->layoverCity !== '') {
            $airports[] = 'Layover '.$criteria->layoverCity;
        }
        if ($criteria->extendedLayoversOnly) {
            $airports[] = '24h+ layover';
        }
        if ($criteria->avoidShortLayovers) {
            $airports[] = 'Avoid under 10h';
        }

        return [
            'credit' => $criteria->minimumCredit === null ? [] : ['Min credit '.$criteria->minimumCredit.'h'],
            'work_pattern' => $criteria->minimumDaysOff === null ? [] : ['Min days off '.$criteria->minimumDaysOff],
            'airports' => $airports,
        ];
    }
}
