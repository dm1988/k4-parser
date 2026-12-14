<?php

namespace App\Actions\FlightPlan;

use App\Exceptions\FlightRouteNotFoundException;
use App\Models\ExtractRequest;
use App\Models\User;
use App\Services\FlightPlan\AircraftWeightLimitResolver;
use App\Services\FlightPlan\Extractor\ExtractFlightPlanData;
use App\Services\FlightPlan\FlightPlanResultSerializer;
use App\Services\Infrastructure\ExtractRequestLogger;
use Closure;
use Illuminate\Http\UploadedFile;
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
    ) {}

    /**
     * @param  (Closure(string): void)|null  $onProgress
     * @return array<string, mixed>
     */
    public function handle(User $user, UploadedFile $uploadedFile, ?Closure $onProgress = null): array
    {
        $disk = Storage::disk('user_flight_releases');
        $path = $uploadedFile->store('', 'user_flight_releases');

        if (! is_string($path)) {
            throw new RuntimeException('The flight release could not be stored for extraction.');
        }

        $startedAt = null;
        $extractRequest = null;

        try {
            $startedAt = hrtime(true);
            $extractRequest = $this->extractRequestLogger->start(
                $user->getKey(),
                'pdf',
                'flight_plan',
                $uploadedFile,
            );
            $parsedFlightPlan = $this->extractor->extractFile($disk->path($path), $onProgress);
            $onProgress?->__invoke('Building your flight plan brief…');
            $tailNumber = $parsedFlightPlan->identity['tail_number'] ?? null;
            $aircraftConfiguration = $this->aircraftWeightLimitResolver->resolveForFlightPlan(
                is_string($tailNumber) ? $tailNumber : null,
            );
            $flightPlan = $this->serializer->serialize($this->builder->handle(
                $parsedFlightPlan,
                $aircraftConfiguration['weightLimits'],
                $aircraftConfiguration['reserveAdditive'],
            ));

            $this->extractRequestLogger->complete(
                $extractRequest,
                $startedAt,
                detectedEventCount: 1,
                detectedFlightCount: 1,
                detectedHotelCount: 0,
            );

            return $flightPlan;
        } catch (FlightRouteNotFoundException $exception) {
            $this->recordFailure($extractRequest, $startedAt, $exception);

            Log::warning('Flight release route extraction failed', [
                'mime_type' => $uploadedFile->getMimeType(),
                'size' => $uploadedFile->getSize(),
                'error_code' => $exception::class,
            ]);

            throw $exception;
        } catch (Throwable $throwable) {
            $this->recordFailure($extractRequest, $startedAt, $throwable);

            throw $throwable;
        } finally {
            $disk->delete($path);
        }
    }

    private function recordFailure(?ExtractRequest $extractRequest, ?int $startedAt, Throwable $throwable): void
    {
        if ($extractRequest !== null && $startedAt !== null) {
            $this->extractRequestLogger->error($extractRequest, $startedAt, $throwable);
        }
    }
}
