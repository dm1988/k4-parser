<?php

namespace App\Services\Schedule;

use App\Actions\Schedule\BuildScheduleResult;
use App\DTOs\ExtractedResultData;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\Schedule\Extractor\TripInformationParser;
use Illuminate\Http\UploadedFile;

class JcaScheduleProcessor
{
    public function __construct(
        private readonly BuildScheduleResult $buildScheduleResult,
        private readonly EngineResultCache $engineResultCache,
        private readonly TripInformationParser $tripInformationParser,
        private readonly ScheduleExtractionWorkflow $scheduleExtractionWorkflow,
    ) {}

    /**
     * @return array{
     *     parsed: array<string, mixed>,
     *     result: ExtractedResultData
     * }
     */
    public function extractFlight(string $text): array
    {
        $parsed = [
            'trip' => [],
            'calendar_events' => $this->tripInformationParser->extractFlightsDto($text),
        ];

        $result = $this->buildScheduleResult->handle(
            type: 'flight',
            source: 'text',
            documentType: null,
            parsed: $parsed,
        );

        $this->engineResultCache->put($result);

        return [
            'parsed' => $parsed,
            'result' => $result,
        ];
    }

    /**
     * @return array{
     *     parsed: array<string, mixed>,
     *     result: ExtractedResultData
     * }
     */
    public function parseHotel(string $text): array
    {
        $parsed = [
            'trip' => [],
            'calendar_events' => $this->tripInformationParser->extractHotels($text),
        ];

        $result = $this->buildScheduleResult->handle(
            type: 'hotel',
            source: 'text',
            documentType: null,
            parsed: $parsed,
        );

        $this->engineResultCache->put($result);

        return [
            'parsed' => $parsed,
            'result' => $result,
        ];
    }

    /**
     * @param  list<UploadedFile>|UploadedFile|null  $file
     * @param  list<string>  $eventTypes
     * @return array{
     *     parsed: array<string, mixed>,
     *     result: ExtractedResultData,
     *     parser_type: string,
     *     page_count: ?int,
     *     failed_files: list<array{filename: string, error: string}>,
     *     failed_positions: list<int>,
     *     unreadable_positions: list<int>
     * }
     */
    public function extractRoster(array|UploadedFile|null $file, ?string $text, array $eventTypes = []): array
    {
        $files = $file instanceof UploadedFile ? [$file] : (is_array($file) ? $file : []);
        $payload = $this->scheduleExtractionWorkflow->extract($files, $text, $eventTypes);

        if (($payload['result']->parsed['calendar_events'] ?? []) !== []) {
            $this->engineResultCache->put($payload['result']);
        }

        return $payload;
    }
}
