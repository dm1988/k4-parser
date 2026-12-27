<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Schedule\SubmitScheduleExtraction;
use App\Enums\ScheduleExtractionStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreScheduleExtractionRequest;
use App\Http\Resources\Api\V1\ScheduleExtractionResource;
use App\Models\ScheduleExtraction;
use App\Services\Schedule\ScheduleExtractionFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleExtractionController extends Controller
{
    public function store(StoreScheduleExtractionRequest $request, SubmitScheduleExtraction $submitScheduleExtraction): JsonResponse
    {
        $extraction = $submitScheduleExtraction->handle(
            $request->user(),
            $request->idempotencyKey(),
            $request->uploads(),
            $request->eventTypes(),
        );

        return ScheduleExtractionResource::make($extraction)
            ->response()
            ->setStatusCode($extraction->wasRecentlyCreated ? 202 : 200);
    }

    public function show(Request $request, string $uuid): ScheduleExtractionResource
    {
        return ScheduleExtractionResource::make($this->owned($request, $uuid));
    }

    public function events(Request $request, string $uuid, ScheduleExtractionFiles $files): JsonResponse
    {
        $extraction = $this->owned($request, $uuid);

        if ($extraction->status !== ScheduleExtractionStatus::Completed) {
            throw new ApiException(409, 'events_not_available', 'This extraction has no completed events.');
        }

        return response()->json(['data' => $files->disk()->json($extraction->events_path, JSON_THROW_ON_ERROR)]);
    }

    /** Unknown, expired and other users' extractions are indistinguishable. */
    private function owned(Request $request, string $uuid): ScheduleExtraction
    {
        return $request->user()->scheduleExtractions()->unexpired()->where('uuid', strtolower($uuid))->firstOrFail();
    }
}
