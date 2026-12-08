<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchFlightsRequest;
use App\Models\User;
use App\Services\PilotSchedule\SearchPilotFlights;
use App\View\Models\FlightSearchResultViewModel;
use Illuminate\Http\JsonResponse;

/**
 * The header search field's short result list. It searches exactly what the results page
 * would for the same term, under the same authorization, and links to the full list.
 */
class FlightSearchSuggestionController extends Controller
{
    private const LIMIT = 5;

    public function __invoke(SearchFlightsRequest $request, SearchPilotFlights $search): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        /** @var array<string, ?string> $criteria */
        $criteria = $request->safe()->only(['q']);

        if (! $search->hasCriteria($criteria)) {
            return response()->json(['total' => 0, 'results' => [], 'href' => route('flights.search')]);
        }

        $results = $search->handle($user, $criteria, perPage: self::LIMIT);
        $rows = FlightSearchResultViewModel::collection($user, $results->getCollection(), fn ($record): array => $search->matchedOn($record, $criteria));

        return response()->json([
            'total' => $results->total(),
            'href' => route('flights.search', $criteria),
            'results' => array_map(static fn (FlightSearchResultViewModel $row): array => [
                'id' => $row->id,
                'designator' => $row->designator,
                'route' => $row->route,
                'date' => $row->matches[0]['date'],
                'source' => $row->matches[0]['label'],
                'matchedOn' => $row->matches[0]['matchedOn'],
                'href' => $row->matches[0]['href'] ?? $row->links[0]['href'] ?? route('flights.search', $criteria),
            ], $rows),
        ]);
    }
}
