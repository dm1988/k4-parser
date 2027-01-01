<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AirportLookupRequest;
use App\Http\Resources\Api\V1\AirportResource;
use App\Services\Airports\AirportDirectory;
use Illuminate\Http\JsonResponse;

class AirportLookupController extends Controller
{
    public function __invoke(AirportLookupRequest $request, AirportDirectory $airports): AirportResource|JsonResponse
    {
        $airport = $request->validated('icao') !== null
            ? $airports->findByIcao($request->validated('icao'))
            : $airports->findByIata($request->validated('iata'));

        return $airport === null
            ? response()->json(['message' => 'Airport not found.'], 404)
            : AirportResource::make($airport);
    }
}
