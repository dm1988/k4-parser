<?php

namespace App\Services\PilotSchedule;

use App\DTOs\Flight;
use App\Enums\ObservationDecision;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Mappers\FlightMapper;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleObservation;
use App\Models\User;
use App\Services\Calendar\FlightDutyEvent;
use App\Services\Schedule\AirportEnrichmentService;
use Illuminate\Support\Arr;

final readonly class SavedEventCard
{
    private const LOCAL_TIMES = ['leg_local_start', 'leg_local_end', 'duty_local_start', 'duty_local_end'];

    private const CREW = ['crew', 'crew_count', 'operating_crew_count', 'deadheading_crew_count'];

    public function __construct(
        private PilotScheduleCalendar $calendar,
        private FlightMapper $flights,
        private FlightDutyEvent $duties,
        private AirportEnrichmentService $airports,
    ) {}

    /**
     * Keep display evidence in the encrypted observation. Never persist OCR text,
     * employee identifiers, signed links or extraction session tokens here.
     *
     * @param  array<string,mixed>  $metadata
     * @return array<string,mixed>
     */
    public static function capture(array $metadata): array
    {
        $keys = [...self::LOCAL_TIMES, 'aircraft', 'position', 'duty_station', 'airline_name',
            'layover_duration', 'duty_utc_start', 'duty_utc_end', 'local_start', 'local_end'];
        foreach (['origin', 'destination'] as $side) {
            foreach (['icao', 'name', 'city', 'state', 'country', 'country_code', 'airport_status'] as $suffix) {
                $keys[] = $side.'_'.$suffix;
            }
        }
        $details = array_filter(Arr::only($metadata, $keys), static fn (mixed $value): bool => is_string($value) && trim($value) !== '');
        foreach (['slot_times_utc', 'slot_times_local'] as $key) {
            if (! empty($metadata[$key]) && is_array($metadata[$key])) {
                $details[$key] = array_values(array_filter($metadata[$key], 'is_string'));
            }
        }
        foreach (is_array($metadata['crew'] ?? null) ? $metadata['crew'] : [] as $member) {
            if (is_array($member)) {
                $details['crew'][] = array_filter(Arr::only($member, ['name', 'role', 'deadheading']), 'is_scalar');
            }
        }

        return $details;
    }

    /** @return array{flight:?Flight,details:array<string,mixed>,dutyHref:?string} */
    public function forAssignment(User $user, PilotFlightLeg|ScheduleActivity $record): array
    {
        abort_unless($record->user_id === $user->id, 404);
        $details = $this->details($user, $record);
        $flight = null;
        $dutyHref = null;
        if ($record instanceof PilotFlightLeg && ($event = $this->calendar->legEvent($record))) {
            $event['metadata'] += $details;
            if ($record->isCorrected('scheduled_departure_at') || $record->isCorrected('scheduled_arrival_at')) {
                unset($event['metadata']['block_time']);
            }
            if (! isset($details['origin_name'], $details['destination_name'])) {
                $event = $this->airports->enrich(['calendar_events' => [$event]], allowRemote: false)['calendar_events'][0];
            }
            $dto = $this->flights->fromCalendarEvent($event, $record->public_id);
            if ($dto) {
                $flight = $dto->withDownloadUrl(route('schedule.calendar.event', $record->public_id));
                if ($user->canExportScheduleExtractorDuty() && $this->duty($user, $record, $details)) {
                    $dutyHref = route('schedule.calendar.duty', $record->public_id);
                }
            }
        }

        return compact('flight', 'details', 'dutyHref');
    }

    /**
     * Prefer an actual linked period. Only derive one from local offsets if the
     * original route and UTC times still describe the saved leg.
     *
     * @param  array<string,mixed>|null  $details
     * @return array<string,mixed>|null
     */
    public function duty(User $user, PilotFlightLeg $leg, ?array $details = null): ?array
    {
        abort_unless($leg->user_id === $user->id, 404);
        if ($leg->disposition !== ScheduleDisposition::Scheduled || ! $leg->scheduled_arrival_at) {
            return null;
        }
        if ($leg->schedule_activity_id !== null) {
            $duty = $leg->duty;
            if (! $duty || $duty->user_id !== $user->id || $duty->disposition !== ScheduleDisposition::Scheduled
                || ! in_array($duty->kind, [ScheduleActivityKind::FlightDuty, ScheduleActivityKind::Duty], true)
                || $duty->all_day || ! $duty->starts_at || ! $duty->ends_at
                || $duty->starts_at->gt($leg->scheduled_departure_at) || $duty->ends_at->lt($leg->scheduled_arrival_at)) {
                return null;
            }

            return $this->calendar->activityEvent($duty);
        }

        $details ??= $this->details($user, $leg);
        if (! empty($details['source_conflicts'])) {
            return null;
        }
        $event = $this->calendar->legEvent($leg);
        if (! $event) {
            return null;
        }
        $event['metadata'] += $details;
        $duty = $this->duties->buildFromFlight($event);
        if (! $duty) {
            return null;
        }
        $duty['download_id'] = $leg->public_id;
        $duty['metadata']['event_uid'] = 'duty-'.$leg->calendar_uid;
        $duty['metadata']['sequence'] = $leg->revision - 1;

        return $duty;
    }

    /** @return array<string,mixed> */
    private function details(User $user, PilotFlightLeg|ScheduleActivity $record): array
    {
        $payload = $record->currentObservation->payload ?? [];
        $details = $payload['details'] ?? [];
        if ($record instanceof ScheduleActivity) {
            $activity = $record->details ?? [];
            if (Arr::only($details, self::CREW)) {
                $activity = Arr::except($activity, self::CREW);
            }

            $details += $activity;
            if ($record->isCorrected('starts_at') || $record->isCorrected('ends_at') || $record->isCorrected('service_date')) {
                $details = Arr::except($details, [...self::LOCAL_TIMES, 'local_start', 'local_end', 'duty_utc_start', 'duty_utc_end', 'layover_duration']);
            }
            if ($record->kind === ScheduleActivityKind::Layover && ($payload['starts_at'] ?? null) !== $record->starts_at?->utc()->toIso8601String()) {
                unset($details['layover_duration']);
            }
            if (! $record->all_day && $record->starts_at && $record->ends_at && $record->ends_at->gt($record->starts_at)) {
                $minutes = (int) $record->starts_at->diffInMinutes($record->ends_at);
                $details['duration'] = sprintf('%d:%02dh', intdiv($minutes, 60), $minutes % 60);
            }

            return $details;
        }
        $sameRoute = ($payload['origin'] ?? null) === $record->origin && ($payload['destination'] ?? null) === $record->destination;
        $sameTimes = ($payload['starts_at'] ?? null) === $record->scheduled_departure_at->utc()->toIso8601String()
            && ($payload['ends_at'] ?? null) === $record->scheduled_arrival_at?->utc()->toIso8601String();
        if (! $sameRoute || ! $sameTimes) {
            $details = Arr::except($details, [...self::LOCAL_TIMES, 'duty_utc_start', 'duty_utc_end', 'slot_times_local', 'slot_times_utc']);
            if (! $sameRoute) {
                $details = Arr::where($details, static fn (mixed $value, string $key): bool => ! str_starts_with($key, 'origin_') && ! str_starts_with($key, 'destination_'));
            }

            return $details;
        }

        if ($record->current_observation_id === $record->baseline_observation_id || $record->authority !== ScheduleSourceKind::Roster) {
            return $details;
        }

        // A later sparse screenshot may omit sections from the same flight.
        $previous = ScheduleObservation::query()->ownedBy($user)->where('pilot_flight_leg_id', $record->id)
            ->whereHas('import', fn ($query) => $query->where('source_kind', ScheduleSourceKind::Roster))
            ->whereIn('decision', [ObservationDecision::Created, ObservationDecision::Updated, ObservationDecision::Unchanged])
            ->where('id', '<', $record->current_observation_id)->latest('id')->get();
        foreach ($previous as $observation) {
            $prior = $observation->payload;
            $identity = ['origin', 'destination', 'flight', 'starts_at', 'ends_at', 'participation'];
            if (Arr::only($prior, $identity) !== Arr::only($payload, $identity) || ! empty($prior['details']['source_conflicts'])) {
                continue;
            }
            $extra = $prior['details'] ?? [];
            foreach ([self::LOCAL_TIMES, self::CREW] as $group) {
                if (Arr::only($details, $group)) {
                    $extra = Arr::except($extra, $group);
                }
            }
            if (isset($payload['tail_number'], $prior['tail_number']) && $payload['tail_number'] !== $prior['tail_number']) {
                unset($extra['aircraft']);
            }
            $details += $extra;
        }

        return $details;
    }
}
