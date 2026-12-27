<?php

namespace Tests\Unit;

use App\DTOs\Flight;
use App\Services\Calendar\IcsGenerator;
use App\Services\Calendar\ScheduleEventSerializer;
use Tests\TestCase;

class ScheduleEventSerializerTest extends TestCase
{
    public function test_a_flight_has_utc_times_its_route_and_a_tracker_link(): void
    {
        [$event] = app(ScheduleEventSerializer::class)->serialize([Flight::fromArray($this->flight())]);

        $this->assertStringContainsString('Flight: CKS 240', $event['notes']);
        unset($event['notes']);
        $this->assertSame([
            'id' => sha1('CKS 240 LAX-AUS2026-10-10T02:00:00-07:002026-10-10T06:00:00-05:00'),
            'type' => 'flight',
            'title' => 'CKS 240 LAX-AUS',
            'starts_at' => '2026-10-10T09:00:00Z',
            'ends_at' => '2026-10-10T11:00:00Z',
            'all_day' => false,
            'url' => 'https://www.flightaware.com/live/flight/CKS240',
            'flight' => ['number' => 'CKS 240', 'origin' => 'LAX', 'destination' => 'AUS'],
        ], $event);
    }

    public function test_a_deadhead_is_a_duty_with_a_flight_and_other_duties_have_none(): void
    {
        [$deadhead, $reserve] = app(ScheduleEventSerializer::class)->serialize([
            [...$this->flight(), 'type' => 'duty', 'metadata' => ['duty_type' => 'deadhead', 'origin' => 'LAX', 'destination' => 'AUS']],
            ['type' => 'duty', 'title' => 'R1 LAX', 'start' => '2026-10-13T01:00:00Z', 'end' => '2026-10-13T09:00:00Z', 'metadata' => ['duty_type' => 'R1']],
        ]);

        $this->assertSame('duty', $deadhead['type']);
        $this->assertSame(['number' => null, 'origin' => 'LAX', 'destination' => 'AUS'], $deadhead['flight']);
        $this->assertNull($reserve['flight']);
        $this->assertNull($reserve['url']);
    }

    public function test_identifiers_links_and_notes_match_the_website_calendar(): void
    {
        $events = [
            Flight::fromArray($this->flight()),
            ['type' => 'duty', 'title' => 'R1 LAX', 'start' => '2026-10-13T01:00:00Z', 'end' => '2026-10-13T09:00:00Z', 'metadata' => ['duty_type' => 'R1', 'station' => 'LAX']],
        ];

        $serialized = app(ScheduleEventSerializer::class)->serialize($events);
        $calendar = str_replace(["\r\n ", "\r\n\t"], '', app(IcsGenerator::class)->serialize($events));

        $this->assertCount(2, $serialized);

        foreach ($serialized as $event) {
            $this->assertStringContainsString("UID:{$event['id']}@crew-compass", $calendar);
            $this->assertStringContainsString('DESCRIPTION:'.addcslashes(str_replace("\n", '\n', addcslashes($event['notes'], '\\')), ',;'), $calendar);
        }

        $this->assertStringContainsString("URL:{$serialized[0]['url']}", $calendar);
    }

    /** @return array<string, mixed> */
    private function flight(): array
    {
        return [
            'type' => 'flight', 'title' => 'CKS 240 LAX-AUS', 'start' => '2026-10-10T02:00:00-07:00', 'end' => '2026-10-10T06:00:00-05:00',
            'metadata' => ['flight_number' => 'CKS 240', 'origin' => 'LAX', 'destination' => 'AUS'],
        ];
    }
}
