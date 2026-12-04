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
        $results = $search->hasCriteria($criteria) ? $search->handle($user, $criteria) : null;

        return view('schedule.search', [
            'criteria' => $criteria,
            'results' => $results,
            'rows' => $results === null ? [] : FlightSearchResultViewModel::collection($results->getCollection()),
            'matchedOn' => FlightSearchResultViewModel::matchedOn($criteria),
        ]);
    }
}
