<?php

namespace App\View\Models\Extract;

use App\DTOs\DutyEvent;
use App\DTOs\ExtractedEventDTO;
use App\DTOs\ExtractedResultData;
use App\DTOs\Flight;
use App\DTOs\ScheduleValidity\ScheduleValidityData;
use App\Enums\MetadataKey;
use App\Mappers\DutyEventMapper;
use App\Mappers\FlightMapper;
use App\Services\Schedule\Validity\ScheduleEventKey;

readonly class ExtractResultViewModel
{
    /**
     * @param  list<ExtractEventViewModel|Flight|DutyEvent>  $events
     * @param  list<string>  $mergeWarnings
     * @param  list<?string>  $eventKeys  Source key of each event, or null when an earlier event already has it
     */
    public function __construct(
        public ?string $errorMessage,
        public string $sourceLabel,
        public string $tripNumber,
        public int $eventCount,
        public array $events,
        public ?string $parseKey,
        public ?string $exportUrl,
        public string $rawJson,
        public array $mergeWarnings = [],
        public ?ScheduleValidityViewModel $validity = null,
        private array $eventKeys = [],
    ) {}

    public static function fromData(ExtractedResultData $result): self
    {
        $filters = array_values(array_filter(
            $result->filters,
            fn (string $value): bool => $value !== '',
        ));
        $parseKey = $result->parseKey;
        $eventViewModels = [];
        $eventKeys = [];

        foreach (($result->parsed['calendar_events'] ?? []) as $event) {
            if ($parseKey === null) {
                continue;
            }

            if (is_array($event) || $event instanceof ExtractedEventDTO) {
                $eventKey = ScheduleEventKey::for(is_array($event) ? $event : $event->toArray());
                $eventKeys[] = in_array($eventKey, $eventKeys, true) ? null : $eventKey;
            }

            if ($event instanceof Flight) {
                $downloadId = (string) ($event->downloadId ?? '');
                $eventViewModels[] = $downloadId === ''
                    ? $event
                    : $event->withDownloadUrl(route('parse.export.event', ['eventId' => $downloadId, 'parse_key' => $parseKey]));

                continue;
            }

            if ($event instanceof DutyEvent) {
                $downloadId = (string) ($event->downloadId ?? '');
                $eventViewModels[] = $downloadId === ''
                    ? $event
                    : $event->withDownloadUrl(route('parse.export.event', ['eventId' => $downloadId, 'parse_key' => $parseKey]));

                continue;
            }

            if (! is_array($event)) {
                continue;
            }

            $flight = app(FlightMapper::class)->fromCalendarEvent($event, $event[MetadataKey::DownloadId->value] ?? null);

            if ($flight !== null) {
                $downloadId = (string) ($event[MetadataKey::DownloadId->value] ?? '');
                $eventViewModels[] = $downloadId === ''
                    ? $flight
                    : $flight->withDownloadUrl(route('parse.export.event', ['eventId' => $downloadId, 'parse_key' => $parseKey]));

                continue;
            }

            $duty = app(DutyEventMapper::class)->fromCalendarEvent($event, $event[MetadataKey::DownloadId->value] ?? null);

            if ($duty !== null) {
                $downloadId = (string) ($event[MetadataKey::DownloadId->value] ?? '');
                $eventViewModels[] = $downloadId === ''
                    ? $duty
                    : $duty->withDownloadUrl(route('parse.export.event', ['eventId' => $downloadId, 'parse_key' => $parseKey]));

                continue;
            }

            $eventViewModels[] = ExtractEventViewModel::fromArray($event, $parseKey);
        }

        return new self(
            errorMessage: $result->error,
            sourceLabel: ucfirst($result->source),
            tripNumber: (string) ($result->parsed['trip']['trip_number'] ?? 'Pending'),
            eventCount: count($eventViewModels),
            events: $eventViewModels,
            parseKey: $parseKey,
            exportUrl: $eventViewModels === [] || $result->parseKey === null
                ? null
                : route('parse.export', ['event_types' => $filters, 'parse_key' => $result->parseKey]),
            rawJson: json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
            mergeWarnings: self::mergeWarnings($result),
            validity: self::validity($result, array_values(array_filter($eventKeys))),
            eventKeys: $eventKeys,
        );
    }

    /** @param list<string> $visibleEventKeys */
    private static function validity(ExtractedResultData $result, array $visibleEventKeys): ?ScheduleValidityViewModel
    {
        $validity = ScheduleValidityData::fromStored($result->meta['validity'] ?? null);

        if ($validity !== null) {
            return ScheduleValidityViewModel::fromData($validity, $visibleEventKeys);
        }

        return $result->type === 'roster' && $result->error === null ? ScheduleValidityViewModel::unevaluated() : null;
    }

    public function eventKey(int $index): ?string
    {
        return $this->eventKeys[$index] ?? null;
    }

    /** @return list<string> */
    private static function mergeWarnings(ExtractedResultData $result): array
    {
        $warnings = [];

        foreach (($result->parsed['merge_conflicts'] ?? []) as $conflict) {
            $warnings[] = ($conflict['kind'] ?? null) === 'event'
                ? 'Conflicting UTC times or route for '.implode(' / ', $conflict['titles']).'. Both versions are kept; check the source schedules.'
                : (($conflict['scope'] ?? null) === 'result'
                    ? 'Source schedules contain conflicting summary information. Conflicting values are unavailable; check the source schedules.'
                    : 'Source schedules contain conflicting event details. Conflicting values are unavailable; check the source schedules.');
        }

        return array_values(array_unique($warnings));
    }

    public function hasError(): bool
    {
        return $this->errorMessage !== null;
    }
}
