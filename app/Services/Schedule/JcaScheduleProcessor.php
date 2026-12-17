<?php

namespace App\Services\Schedule;

use App\Actions\Schedule\BuildScheduleResult;
use App\DTOs\ExtractedEventDTO;
use App\DTOs\ExtractedResultData;
use App\DTOs\ScheduleValidity\ScheduleValidityData;
use App\Enums\ScheduleDocumentType;
use App\Enums\ScheduleEventType;
use App\Exceptions\ExtractSourceResolutionException;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\Schedule\Extractor\ScheduleFormatParser;
use App\Services\Schedule\Extractor\TripInformationParser;
use App\Services\Schedule\Validity\ScheduleValidityEvaluator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Context;
use Throwable;

class JcaScheduleProcessor
{
    public function __construct(
        private readonly BuildScheduleResult $buildScheduleResult,
        private readonly EngineResultCache $engineResultCache,
        private readonly ScheduleFormatParser $scheduleFormatParser,
        private readonly TripInformationParser $tripInformationParser,
        private readonly ScheduleInputResolver $scheduleInputResolver,
        private readonly AirportEnrichmentService $airportEnrichmentService,
        private readonly ScheduleResultMerger $scheduleResultMerger,
        private readonly ScheduleValidityEvaluator $scheduleValidityEvaluator,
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
     * @param  list<string>  $eventTypes
     * @return array{
     *     parsed: array<string, mixed>,
     *     result: ExtractedResultData,
     *     parser_type: string,
     *     page_count: ?int,
     *     failed_files: list<array{filename: string, error: string}>
     * }
     */
    public function extractRoster(array|UploadedFile|null $file, ?string $text, array $eventTypes = []): array
    {
        $files = $file instanceof UploadedFile ? [$file] : (is_array($file) ? $file : []);
        $processedSources = $this->processSources($files, $text);
        $sources = $processedSources['sources'];
        $parsed = $this->scheduleResultMerger->merge($processedSources['parsed_results'], $sources);
        $validity = $this->evaluateValidity($parsed, count($processedSources['failed_files']));
        $filteredParsed = $parsed;

        if ($eventTypes !== []) {
            $filteredParsed['calendar_events'] = array_values(array_filter(
                $filteredParsed['calendar_events'] ?? [],
                fn (mixed $event): bool => in_array($this->eventType($event), $eventTypes, true),
            ));
        }

        $filteredParsed = $this->airportEnrichmentService->enrich($filteredParsed);

        $result = $this->buildScheduleResult->handle(
            type: 'roster',
            source: $sources[0]['source'],
            documentType: $sources[0]['document_type'] ?? null,
            parsed: $filteredParsed,
            filters: $eventTypes,
            file: $sources[0]['file'],
            mime: $sources[0]['mime'],
            meta: [...$this->sourceMeta($sources), ...($validity === null ? [] : ['validity' => $validity->toArray()])],
        );

        if (($result->parsed['calendar_events'] ?? []) !== []) {
            $this->engineResultCache->put($result);
        }

        return [
            'parsed' => $parsed,
            'result' => $result,
            'parser_type' => $this->parserType($sources[0]['source'], $sources[0]['document_type'] ?? null),
            'page_count' => $this->pageCount($sources),
            'failed_files' => $processedSources['failed_files'],
        ];
    }

    /**
     * Validity is advisory, so a failed check must not block the extracted schedule or its downloads.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function evaluateValidity(array $parsed, int $failedFileCount): ?ScheduleValidityData
    {
        try {
            return $this->scheduleValidityEvaluator->evaluate($parsed, $failedFileCount);
        } catch (Throwable $throwable) {
            report($throwable);

            return null;
        }
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return array{
     *     sources: list<array<string, mixed>>,
     *     parsed_results: list<array<string, mixed>>,
     *     failed_files: list<array{filename: string, error: string}>
     * }
     */
    private function processSources(array $files, ?string $text): array
    {
        if ($files === []) {
            return $this->processTextSource($text);
        }

        $multipleFiles = count($files) > 1;
        $sources = [];
        $parsedResults = [];
        $failedFiles = [];
        $firstFailure = null;

        foreach ($files as $fileIndex => $file) {
            $filename = $file->getClientOriginalName();
            $position = $fileIndex + 1;

            try {
                [$source, $parsedResult] = Context::scope(
                    fn (): array => $this->parseFile($file),
                    ['file_position' => $position],
                );
            } catch (ExtractSourceResolutionException $exception) {
                $firstFailure ??= $exception;
                $failedFiles[] = ['filename' => $filename, 'error' => $exception->getMessage()];

                continue;
            }

            if ($multipleFiles && ($parsedResult['calendar_events'] ?? []) === []) {
                $failedFiles[] = [
                    'filename' => $filename,
                    'error' => 'No calendar events were found in this image.',
                ];
            }

            $source['filename'] = $filename;
            $source['position'] = $position;
            $sources[] = $source;
            $parsedResults[] = $parsedResult;
        }

        if ($parsedResults === [] && $firstFailure !== null) {
            throw new ExtractSourceResolutionException(
                $firstFailure->getMessage(),
                $firstFailure->errors(),
                $firstFailure->getPrevious(),
                failedFileCount: count($failedFiles),
            );
        }

        return [
            'sources' => $sources,
            'parsed_results' => $parsedResults,
            'failed_files' => $failedFiles,
        ];
    }

    /** @return array{array<string, mixed>, array<string, mixed>} */
    private function parseFile(UploadedFile $file): array
    {
        try {
            $source = $this->scheduleInputResolver->resolve($file, null);
            $parsed = $this->scheduleFormatParser->parse((string) $source['raw_text'], $source['document_type'] ?? null);

            return [$source, $parsed];
        } catch (Throwable $throwable) {
            $failure = $throwable instanceof ExtractSourceResolutionException
                ? $throwable
                : ExtractSourceResolutionException::fromThrowable($throwable, true);

            if (($diagnostic = $failure->getPrevious()) !== null) {
                report($diagnostic);
            }

            throw $failure;
        }
    }

    /** @return array{sources: list<array<string, mixed>>, parsed_results: list<array<string, mixed>>, failed_files: list<array{filename: string, error: string}>} */
    private function processTextSource(?string $text): array
    {
        try {
            $source = $this->scheduleInputResolver->resolve(null, $text);
        } catch (Throwable $throwable) {
            report($throwable);

            throw ExtractSourceResolutionException::fromThrowable($throwable, false);
        }

        return [
            'sources' => [$source],
            'parsed_results' => [$this->scheduleFormatParser->parse(
                (string) $source['raw_text'],
                $source['document_type'] ?? null,
            )],
            'failed_files' => [],
        ];
    }

    /** @param list<array<string, mixed>> $sources */
    private function sourceMeta(array $sources): array
    {
        $meta = is_array($sources[0]['meta'] ?? null) ? $sources[0]['meta'] : [];

        if (count($sources) > 1) {
            $meta['image_count'] = count($sources);
        }

        return $meta;
    }

    /** @param list<array<string, mixed>> $sources */
    private function pageCount(array $sources): ?int
    {
        $pageCounts = array_filter(array_map(
            static fn (array $source): ?int => data_get($source, 'meta.page_count'),
            $sources,
        ), static fn (?int $pageCount): bool => $pageCount !== null);

        return $pageCounts === [] ? null : array_sum($pageCounts);
    }

    private function eventType(mixed $event): string
    {
        if ($event instanceof ExtractedEventDTO) {
            $event = $event->toArray();
        }

        return is_array($event) ? ScheduleEventType::fromEvent($event)->value : '';
    }

    private function parserType(string $source, ?string $documentType): string
    {
        // Place logic in enum
        if ($source === 'image') {
            return 'screenshot';
        }

        return ScheduleDocumentType::tryFrom((string) $documentType)?->parserType() ?? 'unknown';
    }
}
