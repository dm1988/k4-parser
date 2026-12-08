<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchFlightsRequest;
use App\Models\User;
use App\Services\PilotSchedule\SearchPilotFlights;
use App\View\Models\FlightSearchResultViewModel;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class FlightSearchController extends Controller
{
    /**
     * Criteria entered only through the advanced search panel. The panel opens when any is in
     * use, when nothing has been searched yet (including after rejected criteria, which
     * return here without them), and when a search finds nothing to refine.
     */
    private const ADVANCED_FIELDS = ['flight', 'from', 'to', 'tail', 'date_from', 'date_to', 'source'];

    public function __invoke(SearchFlightsRequest $request, SearchPilotFlights $search): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        /** @var array<string, ?string> $criteria */
        $criteria = $request->safe()->only(SearchPilotFlights::FILTERS);
        $sources = $search->sources($user);
        $source = in_array($request->validated('source'), $sources, true) ? (string) $request->validated('source') : null;
        $results = $search->hasCriteria($criteria) ? $search->handle($user, $criteria, $source) : null;

        return view('schedule.search', [
            'criteria' => $criteria,
            'source' => $source,
            'sources' => $sources,
            'results' => $results,
            'rows' => $results === null ? [] : FlightSearchResultViewModel::collection($user, $results->getCollection(), fn ($record): array => $search->matchedOn($record, $criteria)),
            'activeFilters' => FlightSearchResultViewModel::activeFilters($criteria, $source),
            'advancedOpen' => $results === null
                || $results->total() === 0
                || array_filter(Arr::only([...$criteria, 'source' => $source], self::ADVANCED_FIELDS), filled(...)) !== [],
        ]);
    }
}
