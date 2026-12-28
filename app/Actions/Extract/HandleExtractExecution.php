<?php

namespace App\Actions\Extract;

use App\DTOs\ExtractedEventDTO;
use App\DTOs\ExtractedResultData;
use App\Enums\ScheduleEventType;
use App\Exceptions\ExtractSourceResolutionException;
use App\Services\Infrastructure\ExtractRequestLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Context;
use Throwable;

class HandleExtractExecution
{
    public function __construct(
        private readonly ExtractRequestLogger $extractRequestLogger,
    ) {}

    /**
     * @param  callable(): array{
     *     parsed: array<string, mixed>,
     *     result: ExtractedResultData,
     *     parser_type?: ?string,
     *     page_count?: ?int,
     *     failed_files?: list<array{filename: string, error: string}>
     * }  $operation
     * @return array{
     *     extract_request_id: int,
     *     parsed: array<string, mixed>,
     *     result: ExtractedResultData,
     *     parser_type?: ?string,
     *     page_count?: ?int,
     *     failed_files?: list<array{filename: string, error: string}>
     * }
     */
    public function handle(
        ?int $userId,
        string $sourceType,
        string $parserType,
        array|UploadedFile|null $file,
        callable $operation,
    ): array {
        $startedAt = hrtime(true);
        $extractRequest = $this->extractRequestLogger->start($userId, $sourceType, $parserType, $file);

        try {
            $payload = Context::scope($operation, ['extract_request_id' => $extractRequest->id]);

            $counts = $this->eventCounts($payload['parsed']['calendar_events'] ?? []);

            $this->extractRequestLogger->complete(
                $extractRequest,
                $startedAt,
                $counts['detected_event_count'],
                $counts['detected_flight_count'],
                $counts['detected_hotel_count'],
                $payload['parser_type'] ?? null,
                $payload['page_count'] ?? null,
                failedFileCount: count($payload['failed_files'] ?? []),
            );

            return [...$payload, 'extract_request_id' => $extractRequest->id];
        } catch (Throwable $throwable) {
            $loggedThrowable = $throwable instanceof ExtractSourceResolutionException && $throwable->getPrevious() instanceof Throwable
                ? $throwable->getPrevious()
                : $throwable;

            $this->extractRequestLogger->error(
                $extractRequest,
                $startedAt,
                $loggedThrowable,
                $throwable instanceof ExtractSourceResolutionException ? $throwable->failedFileCount : null,
            );

            throw $throwable;
        }
    }

    /**
     * @param  iterable<mixed>  $events
     * @return array{detected_event_count: int, detected_flight_count: int, detected_hotel_count: int}
     */
    private function eventCounts(iterable $events): array
    {
        $eventCount = 0;
        $flightCount = 0;
        $hotelCount = 0;

        foreach ($events as $event) {
            $eventCount++;
            $eventData = $event instanceof ExtractedEventDTO ? $event->toArray() : (is_array($event) ? $event : []);
            $type = ScheduleEventType::fromEvent($eventData);

            if (ScheduleEventType::isFlightEvent($eventData)) {
                $flightCount++;
            }

            if ($type === ScheduleEventType::Layover) {
                $hotelCount++;
            }
        }

        return [
            'detected_event_count' => $eventCount,
            'detected_flight_count' => $flightCount,
            'detected_hotel_count' => $hotelCount,
        ];
    }
}
