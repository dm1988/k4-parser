<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchFlightsRequest;
use App\Models\User;
use App\Services\PilotSchedule\SearchPilotFlights;
use App\View\Models\FlightSearchResultViewModel;
use Illuminate\View\View;

class FlightSearchController extends Controller
{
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
            'rows' => $results === null ? [] : FlightSearchResultViewModel::collection($user, $results->getCollection()),
            'matchedOn' => FlightSearchResultViewModel::matchedOn($criteria),
        ]);
    }
}
