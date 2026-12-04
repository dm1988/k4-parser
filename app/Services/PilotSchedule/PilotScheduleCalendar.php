<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ExtractedResultData;
use App\Enums\DutyEventType;
use App\Enums\FlightParticipation;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleEventType;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;

/**
 * Projects the owner's saved schedule onto the existing calendar event shape on the planned
 * time basis. Each event keeps the record's calendar UID across corrections, carries its
 * revision as the iCalendar sequence, and a cancellation is exported as cancelled rather
 * than silently dropped.
 */
class PilotScheduleCalendar
{
    public function forUser(User $user): ExtractedResultData
    {
        $legs = $user->pilotFlightLegs()->with('trip')->orderBy('scheduled_departure_at')->orderBy('id')->get();
        $activities = $user->scheduleActivities()->with('trip')->orderBy('service_date')->orderBy('id')->get();

        $events = [
            ...$legs->map(fn (PilotFlightLeg $leg): ?array => $this->legEvent($leg))->filter()->all(),
            ...$activities->map(fn (ScheduleActivity $activity): array => $this->activityEvent($activity))->all(),
        ];
        usort($events, static fn (array $left, array $right): int => [$left['start'], $left['download_id']] <=> [$right['start'], $right['download_id']]);

        return new ExtractedResultData(type: 'pilot_schedule', source: 'timeline', parsed: [
            'calendar_events' => $events,
            'trip' => [
                'calendar_name' => 'My schedule · UTC',
                'calendar_description' => 'Saved schedule from K4 Parser · planned times in UTC',
                'filename_prefix' => 'k4-schedule',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function legEvent(PilotFlightLeg $leg): ?array
    {
        if ($leg->scheduled_arrival_at === null) {
            return null;
        }

        $cancelled = $leg->disposition === ScheduleDisposition::Cancelled;
        $operating = $leg->participation === FlightParticipation::Operating;
        $metadata = array_filter([
            'origin' => $leg->origin,
            'destination' => $leg->destination,
            'flight_number' => $leg->flight_designator,
            'tail_number' => $leg->tail_number,
            'trip_id' => $leg->trip?->pairing_code,
            'block_time' => $leg->block_minutes === null ? null : intdiv($leg->block_minutes, 60).':'.str_pad((string) ($leg->block_minutes % 60), 2, '0', STR_PAD_LEFT),
            'duty_type' => match ($leg->participation) {
                FlightParticipation::Deadhead => DutyEventType::Deadhead->value,
                FlightParticipation::GroundTransfer => DutyEventType::GeneralDuty->value,
                FlightParticipation::Operating => null,
            },
        ], static fn (mixed $value): bool => $value !== null);

        return [
            'type' => $operating ? ScheduleEventType::Flight->value : ScheduleEventType::Duty->value,
            'title' => ($cancelled ? 'Cancelled · ' : '').$leg->displayDesignator().' '.$leg->routeLabel().($leg->participation === FlightParticipation::Deadhead ? ' (DH)' : ''),
            'start' => $leg->scheduled_departure_at->utc()->toIso8601String(),
            'end' => $leg->scheduled_arrival_at->utc()->toIso8601String(),
            'timezone' => 'UTC',
            'download_id' => $leg->public_id,
            'metadata' => $metadata + [
                'event_uid' => $leg->calendar_uid,
                'sequence' => $leg->revision - 1,
                'cancelled' => $cancelled,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activityEvent(ScheduleActivity $activity): array
    {
        $cancelled = $activity->disposition === ScheduleDisposition::Cancelled;
        $start = $activity->all_day || $activity->starts_at === null ? $activity->service_date->startOfDay() : $activity->starts_at;
        $end = $activity->all_day || $activity->ends_at === null ? $start->addDay() : $activity->ends_at;
        $title = (string) ($activity->details['title'] ?? $activity->kind->label());
        $metadata = array_filter([
            'duty_type' => $activity->kind->dutyType(),
            'station' => $activity->station,
            'trip_id' => $activity->trip?->pairing_code,
            'hotel' => $activity->details['hotel'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);

        $event = [
            'type' => $activity->kind->calendarType(),
            'title' => ($cancelled ? 'Cancelled · ' : '').$title,
            'start' => $start->utc()->toIso8601String(),
            'end' => $end->utc()->toIso8601String(),
            'timezone' => 'UTC',
            'download_id' => $activity->public_id,
            'metadata' => $metadata + [
                'event_uid' => $activity->calendar_uid,
                'sequence' => $activity->revision - 1,
                'cancelled' => $cancelled,
                'all_day' => $activity->all_day,
            ],
        ];

        if ($activity->all_day) {
            $event['schedule_label'] = $activity->service_date->format('Y-m-d').' · All day (UTC)';
            $event['duration_label'] = 'Day-level assignment; duty hours unavailable';
        }

        return $event;
    }
}
