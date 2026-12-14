<?php

namespace App\Actions\FlightPlan;

use App\Exceptions\FlightPlanResultSaveException;
use App\Exceptions\FlightRouteNotFoundException;
use App\Models\ExtractRequest;
use App\Models\User;
use App\Services\FlightPlan\AircraftWeightLimitResolver;
use App\Services\FlightPlan\Extractor\ExtractFlightPlanData;
use App\Services\FlightPlan\FlightPlanResultSerializer;
use App\Services\Infrastructure\ExtractRequestLogger;
use App\Services\Infrastructure\FlightPlanResultStore;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class HandleFlightPlanExtraction
{
    public function __construct(
        private readonly ExtractFlightPlanData $extractor,
        private readonly BuildFlightPlanData $builder,
        private readonly FlightPlanResultSerializer $serializer,
        private readonly AircraftWeightLimitResolver $aircraftWeightLimitResolver,
        private readonly ExtractRequestLogger $extractRequestLogger,
        private readonly FlightPlanResultStore $flightPlanResultStore,
    ) {}

    /**
     * @param  (Closure(string): void)|null  $onProgress
     */
    public function handle(User $user, UploadedFile $uploadedFile, ?Closure $onProgress = null): string
    {
        $startedAt = hrtime(true);
        $extractRequest = $this->extractRequestLogger->start(
            $user->getKey(),
            'pdf',
            'flight_plan',
            $uploadedFile,
        );

        try {
            $flightPlan = $this->buildBrief($uploadedFile, $onProgress);
        } catch (Throwable $throwable) {
            $this->extractRequestLogger->error($extractRequest, $startedAt, $throwable);

            if ($throwable instanceof FlightRouteNotFoundException) {
                Log::warning('Flight release route extraction failed', [
                    'mime_type' => $uploadedFile->getMimeType(),
                    'size' => $uploadedFile->getSize(),
                    'error_code' => $throwable::class,
                ]);
            }

            throw $throwable;
        }

        try {
            $onProgress?->__invoke('Saving your brief…');

            return DB::transaction(function () use ($user, $flightPlan, $extractRequest, $startedAt): string {
                $resultKey = $this->flightPlanResultStore->save($user, $flightPlan);
                $this->recordProcessedBrief($extractRequest, $startedAt);

                return $resultKey;
            });
        } catch (Throwable $throwable) {
            $this->recordProcessedBrief($extractRequest->refresh(), $startedAt, $throwable);

            throw new FlightPlanResultSaveException($throwable);
        }
    }

    /**
     * @param  (Closure(string): void)|null  $onProgress
     * @return array<string, mixed>
     */
    private function buildBrief(UploadedFile $uploadedFile, ?Closure $onProgress): array
    {
        $disk = Storage::disk('user_flight_releases');
        $path = $uploadedFile->store('', 'user_flight_releases');

        if (! is_string($path)) {
            throw new RuntimeException('The flight release could not be stored for extraction.');
        }

        try {
            $parsedFlightPlan = $this->extractor->extractFile($disk->path($path), $onProgress);
            $onProgress?->__invoke('Building your flight plan brief…');
            $tailNumber = $parsedFlightPlan->identity['tail_number'] ?? null;
            $aircraftConfiguration = $this->aircraftWeightLimitResolver->resolveForFlightPlan(
                is_string($tailNumber) ? $tailNumber : null,
            );

            return $this->serializer->serialize($this->builder->handle(
                $parsedFlightPlan,
                $aircraftConfiguration['weightLimits'],
                $aircraftConfiguration['reserveAdditive'],
            ));
        } finally {
            $disk->delete($path);
        }
    }

    private function recordProcessedBrief(ExtractRequest $extractRequest, int $startedAt, ?Throwable $deliveryFailure = null): void
    {
        $this->extractRequestLogger->complete(
            $extractRequest,
            $startedAt,
            detectedEventCount: 1,
            detectedFlightCount: 1,
            detectedHotelCount: 0,
            deliveryFailure: $deliveryFailure,
        );
    }
}
