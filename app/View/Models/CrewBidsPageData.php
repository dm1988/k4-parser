<?php

namespace App\View\Models;

use App\DTOs\BidPackageDraftPreview;
use App\DTOs\BidPackageSummary;
use App\DTOs\CrewBidBrowseResult;
use App\DTOs\SubmittedBidOrder;

final readonly class CrewBidsPageData
{
    /**
     * @param  array<string, bool>  $packageCoverage
     * @param  list<BidPackageSummary>  $packages
     * @param  list<CrewBidLineViewModel>  $lineCards
     * @param  array{credit: list<string>, work_pattern: list<string>, airports: list<string>}  $filterSummaries
     * @param  list<array{date: string, day: int, weekday: string}>  $dates
     * @param  array<string, array<string, mixed>>  $trips
     * @param  list<array{id: string, status: string, details: list<string>}>  $revisionChanges
     * @param  array<string, string>  $goalLabels
     */
    public function __construct(
        public ?BidPackageSummary $package,
        public array $packageCoverage,
        public array $packages,
        public CrewBidBrowseResult $browse,
        public array $lineCards,
        public int $unselectedMatchCount,
        public array $filterSummaries,
        public int $activeFilterCount,
        public string $activeFilterSummary,
        public array $dates,
        public int $calendarOffset,
        public ?string $monthLabel,
        public ?string $packageStartDate,
        public ?string $packageEndDate,
        public array $trips,
        public ?BidPackageDraftPreview $draft,
        public ?BidPackageSummary $target,
        public array $revisionChanges,
        public ?BidPackageSummary $latest,
        public string $copyText,
        public ?string $aiPrompt,
        public array $goalLabels,
        public SubmittedBidOrder $submittedOrder,
        public CrewBidSubmissionStatusViewModel $submissionStatus,
        public ?BidWindowViewModel $bidWindow,
    ) {}

    /**
     * @return array{
     *     package: ?BidPackageSummary,
     *     packageCoverage: array<string, bool>,
     *     packages: list<BidPackageSummary>,
     *     lines: list<array<string, mixed>>,
     *     lineCards: list<CrewBidLineViewModel>,
     *     unselectedMatchCount: int,
     *     allLines: array<string, array<string, mixed>>,
     *     selected: list<array<string, mixed>>,
     *     cities: list<string>,
     *     layoverCities: list<string>,
     *     filterSummaries: array{credit: list<string>, work_pattern: list<string>, airports: list<string>},
     *     activeFilterCount: int,
     *     activeFilterSummary: string,
     *     dates: list<array{date: string, day: int, weekday: string}>,
     *     calendarOffset: int,
     *     monthLabel: ?string,
     *     packageStartDate: ?string,
     *     packageEndDate: ?string,
     *     trips: array<string, array<string, mixed>>,
     *     total: int,
     *     draft: ?BidPackageDraftPreview,
     *     target: ?BidPackageSummary,
     *     revisionChanges: list<array{id: string, status: string, details: list<string>}>,
     *     latest: ?BidPackageSummary,
     *     copyText: string,
     *     aiPrompt: ?string,
     *     goalLabels: array<string, string>,
     *     submittedOrder: SubmittedBidOrder,
     *     submissionStatus: CrewBidSubmissionStatusViewModel,
     *     bidWindow: ?BidWindowViewModel
     * }
     */
    public function toViewData(): array
    {
        return [
            'package' => $this->package,
            'packageCoverage' => $this->packageCoverage,
            'packages' => $this->packages,
            'lines' => $this->browse->lines,
            'lineCards' => $this->lineCards,
            'unselectedMatchCount' => $this->unselectedMatchCount,
            'allLines' => $this->browse->allLines,
            'selected' => $this->browse->selected,
            'cities' => $this->browse->cities,
            'layoverCities' => $this->browse->layoverCities,
            'filterSummaries' => $this->filterSummaries,
            'activeFilterCount' => $this->activeFilterCount,
            'activeFilterSummary' => $this->activeFilterSummary,
            'dates' => $this->dates,
            'calendarOffset' => $this->calendarOffset,
            'monthLabel' => $this->monthLabel,
            'packageStartDate' => $this->packageStartDate,
            'packageEndDate' => $this->packageEndDate,
            'trips' => $this->trips,
            'total' => $this->browse->total,
            'draft' => $this->draft,
            'target' => $this->target,
            'revisionChanges' => $this->revisionChanges,
            'latest' => $this->latest,
            'copyText' => $this->copyText,
            'aiPrompt' => $this->aiPrompt,
            'goalLabels' => $this->goalLabels,
            'submittedOrder' => $this->submittedOrder,
            'submissionStatus' => $this->submissionStatus,
            'bidWindow' => $this->bidWindow,
        ];
    }
}
