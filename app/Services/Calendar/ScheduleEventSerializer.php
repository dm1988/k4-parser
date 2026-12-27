<?php

namespace App\Services\Calendar;

use App\DTOs\ExtractedEventDTO;
use App\DTOs\Flight;
use App\Enums\MetadataKey;
use App\Enums\ScheduleEventType;
use App\Mappers\FlightMapper;
use App\Services\Schedule\FlightTrackerUrlGenerator;
use Illuminate\Support\Carbon;

/**
 * Describes schedule events for API clients. Identifiers, UTC times, notes and links match the
 * calendars that IcsGenerator writes for the website.
 */
class ScheduleEventSerializer
{
    public function __construct(
        private readonly FlightMapper $flightMapper,
        private readonly IcsDescriptionFormatter $descriptionFormatter,
        private readonly FlightTrackerUrlGenerator $flightTrackerUrlGenerator,
    ) {}

    /**
     * @param  array<int, mixed>  $events
     * @return list<array{id: string, type: string, title: string, starts_at: string, ends_at: string, all_day: bool, notes: string, url: string|null, flight: array{number: string|null, origin: string|null, destination: string|null}|null}>
     */
    public function serialize(array $events): array
    {
        return array_values(array_map(
            $this->serializeEvent(...),
            array_filter(array_map($this->normalizeEvent(...), $events)),
        ));
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array{id: string, type: string, title: string, starts_at: string, ends_at: string, all_day: bool, notes: string, url: string|null, flight: array{number: string|null, origin: string|null, destination: string|null}|null}
     */
    private function serializeEvent(array $event): array
    {
        $start = Carbon::parse($event['start'])->setTimezone('UTC');
        $end = Carbon::parse($event['end'])->setTimezone('UTC');
        $isAllDay = ($event['metadata']['all_day'] ?? false) === true;

        if (! $isAllDay) {
            $event['metadata'][MetadataKey::UtcStart->value] = $start->format('m-d H:i').' Z';
            $event['metadata'][MetadataKey::UtcEnd->value] = $end->format('m-d H:i').' Z';
        }

        return [
            'id' => $event['metadata']['event_uid'] ?? sha1($event['title'].$event['start'].$event['end']),
            'type' => ScheduleEventType::fromEvent($event)->value,
            'title' => $event['title'],
            'starts_at' => $start->toIso8601ZuluString(),
            'ends_at' => $end->toIso8601ZuluString(),
            'all_day' => $isAllDay,
            'notes' => $this->descriptionFormatter->format($event),
            'url' => $this->flightTrackerUrlGenerator->forEvent($event),
            'flight' => ScheduleEventType::isFlightEvent($event) ? [
                'number' => $event['metadata'][MetadataKey::FlightNumber->value] ?? null,
                'origin' => $event['metadata'][MetadataKey::Origin->value] ?? null,
                'destination' => $event['metadata'][MetadataKey::Destination->value] ?? null,
            ] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function normalizeEvent(mixed $event): ?array
    {
        if ($event instanceof Flight) {
            return $this->flightMapper->toCalendarEvent($event);
        }

        if ($event instanceof ExtractedEventDTO) {
            return $event->toArray();
        }

        return is_array($event) ? $event : null;
    }
}
