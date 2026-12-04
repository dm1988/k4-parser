<?php

namespace App\Services\CrewBids;

use App\DTOs\BidAwardsPageData;
use App\DTOs\ExtractedResultData;
use App\Enums\DutyEventType;
use App\Mappers\DutyEventMapper;
use App\Mappers\FlightMapper;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Models\User;
use App\Services\Schedule\AirportEnrichmentService;
use App\View\Models\Extract\FlightCardViewModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

class AwardedBidSchedule
{
    public function __construct(private FlightMapper $flights, private DutyEventMapper $duties, private AirportEnrichmentService $airports) {}

    public function employee(User $user): ?string
    {
        return session('bid_awards_employee.'.$user->id) ?? $user->crew_bid_employee_number;
    }

    public function forUser(BidAwardReport $report, User $user, bool $enrich = false): BidAwardsPageData
    {
        Gate::forUser($user)->authorize('use-crew-bids');
        $package = $report->package;
        abort_unless($package !== null && $this->packageIsAvailableTo($package, $user), 404);
        abort_unless($report->period === $package->period && $report->fleet === $package->fleet, 404);
        $employee = $this->employee($user);
        $mine = $employee === null ? null : ($report->awards[$employee] ?? null);
        $data = ['employeeRequired' => $employee === null, 'matched' => $mine !== null, 'crew' => [], 'days' => [], 'flights' => [], 'duties' => [],
            'lineLabel' => null, 'warnings' => [], 'result' => new ExtractedResultData(parsed: ['calendar_events' => []])];
        if ($mine === null) {
            return new BidAwardsPageData(...$data);
        }
        foreach ($report->awards as $award) {
            if ($award['line'] === $mine['line']) {
                $data['crew'][] = ['name' => $award['name'], 'seat' => $award['seat'], 'isUser' => $award['crew_id'] === $employee];
            }
        }
        usort($data['crew'], static fn (array $left, array $right): int => [$left['seat'], $left['name']] <=> [$right['seat'], $right['name']]);
        $matches = $this->awardedLines($package, $mine['line']);
        $data['lineLabel'] = 'Line '.$mine['line'];
        if (count($matches) !== 1) {
            $data['warnings'][] = 'The awarded line cannot be uniquely matched to this package. Calendar and exports are unavailable.';

            return new BidAwardsPageData(...$data);
        }
        $line = reset($matches);
        $data['lineLabel'] = $line['id'];
        $month = CarbonImmutable::parse($report->period.'-01', 'UTC');
        $data['calendarOffset'] = (int) $month->format('w');
        $built = $this->lineSchedule($package, $line);
        $events = array_column($built['entries'], 'event');
        $calendar = $built['calendar'];
        $lastDate = $built['last_date'];
        $data['warnings'] = $built['warnings'];
        if ($enrich) {
            $events = $this->airports->enrich(['calendar_events' => $events])['calendar_events'];
        }
        for ($date = $month; $date->format('Y-m-d') <= $lastDate; $date = $date->addDay()) {
            $key = $date->format('Y-m-d');
            $entry = $calendar[$key] ?? ['status' => 'unknown', 'activity' => 'Unknown'];
            $data['days'][] = ['date' => $key, 'day' => $date->format('j'), 'weekday' => $date->format('D'), 'label' => $date->format('M j'),
                'transition' => $date->format('Y-m') !== $report->period, 'status' => $entry['status'], 'activity' => $entry['activity']];
        }
        foreach ($events as $event) {
            $flight = $this->flights->fromCalendarEvent($event, $event['download_id']);
            if ($flight !== null) {
                $url = route('crew-bids.awards.event', ['report' => $report->id, 'eventId' => $event['download_id']]);
                $data['flights'][] = FlightCardViewModel::fromFlight($flight->withDownloadUrl($url), enableDutyDownload: false);
            } else {
                $duty = $this->duties->fromCalendarEvent($event, $event['download_id']);
                if ($duty !== null) {
                    $data['duties'][] = $duty;
                }
            }
        }
        $data['warnings'] = array_values(array_unique($data['warnings']));
        $data['result'] = new ExtractedResultData(type: 'awards', source: $report->source, parsed: ['calendar_events' => $events,
            'trip' => ['calendar_name' => $report->period.' · B'.$report->fleet.' · '.$line['id'].' Awards',
                'calendar_description' => 'Awarded schedule from K4 Bids · UTC', 'filename_prefix' => 'k4-awards-'.$report->period.'-B'.$report->fleet.'-'.$line['id']]]);

        return new BidAwardsPageData(...$data);
    }

    public function packageIsAvailableTo(BidPackage $package, User $user): bool
    {
        return $package->published_at !== null && ($package->archived_at === null
            || $package->workspaces()->where('user_id', $user->id)->exists());
    }

    /**
     * Lines in the package whose number matches an awarded line number.
     *
     * @return array<string, array<string, mixed>>
     */
    public function awardedLines(BidPackage $package, string $awardedLine): array
    {
        return array_filter($package->payload['lines'] ?? [], static fn (array $line): bool => preg_match('/\A[FQR]([1-9]\d*)\z/', $line['id'], $match) === 1 && $match[1] === $awardedLine);
    }

    /**
     * Build the calendar events of one package line. Each entry pairs the event with the
     * occurrence it came from, so durable imports can identify trips and legs. Event UIDs
     * derive from the package period, fleet, line, trip, and leg or duty ordinal, never times.
     *
     * @param  array<string, mixed>  $line
     * @return array{
     *     entries: list<array{event: array<string, mixed>, occurrence: array{kind: string, trip: ?string, index: ?int, date: ?string}}>,
     *     warnings: list<string>,
     *     calendar: array<string, array{status: string, activity: string}>,
     *     last_date: string
     * }
     */
    public function lineSchedule(BidPackage $package, array $line): array
    {
        $payload = $package->payload;
        $month = CarbonImmutable::parse($package->period.'-01', 'UTC');
        $calendar = $line['calendar'] ?? [];
        $lastDate = $month->endOfMonth()->format('Y-m-d');
        $entries = [];
        $warnings = [];
        $seen = [];
        if ($line['type'] === 'reserve') {
            foreach ($calendar as $date => $day) {
                if ($day['status'] === 'occupied' && $this->date($date) && str_starts_with($date, $package->period.'-')) {
                    $start = CarbonImmutable::parse($date, 'UTC');
                    $entries[] = $this->entry($package, $line['id'], 'reserve:'.$date, 'duty', 'Reserve day · '.$line['id'], $start, $start->addDay(),
                        ['duty_type' => DutyEventType::GeneralDuty->value, 'all_day' => true, 'coverage' => 'Published reserve day; duty hours unavailable'],
                        ['kind' => 'reserve', 'trip' => null, 'index' => null, 'date' => $date]);
                }
            }
        }
        foreach ($line['pairings'] ?? [] as $pairing) {
            $tripId = $pairing['id'];
            if (isset($seen[$tripId])) {
                continue;
            }
            $seen[$tripId] = true;
            $trip = $payload['trips'][$tripId] ?? null;
            if ($trip === null || ! $this->date($trip['start_date'] ?? null) || ! $this->date($trip['end_date'] ?? null)
                || $trip['end_date'] < $trip['start_date'] || $trip['start_date'] > $month->endOfMonth()->format('Y-m-d')) {
                $warnings[] = 'Some linked trip dates are unavailable. Continuation coverage is incomplete.';

                continue;
            }
            $lastDate = max($lastDate, $trip['end_date']);
            for ($date = CarbonImmutable::parse($trip['start_date'], 'UTC'); $date->format('Y-m-d') <= $trip['end_date']; $date = $date->addDay()) {
                $calendar[$date->format('Y-m-d')] = ['status' => 'occupied', 'activity' => 'Trip '.$tripId.' · includes layover/rest'];
            }
            foreach ($trip['legs'] ?? [] as $index => $leg) {
                if (! $this->date($leg['date'] ?? null) || ! $this->clock($leg['departure'] ?? null) || ! $this->clock($leg['arrival'] ?? null)) {
                    $warnings[] = 'Some flights have incomplete times and are excluded from ICS exports.';

                    continue;
                }
                $departure = CarbonImmutable::parse($leg['date'].' '.$leg['departure'], 'UTC');
                $arrival = CarbonImmutable::parse($leg['date'].' '.$leg['arrival'], 'UTC');
                if ($arrival < $departure) {
                    $arrival = $arrival->addDay();
                }
                if ($arrival <= $departure) {
                    $warnings[] = 'Some flights have invalid time ranges and are excluded from ICS exports.';

                    continue;
                }
                $ground = str_starts_with($leg['flight'] ?? '', 'GT ');
                $deadhead = (bool) ($leg['deadhead'] ?? false);
                $metadata = ['origin' => $leg['origin'], 'destination' => $leg['destination'], 'trip_id' => (string) $tripId,
                    'flight_number' => $ground ? null : $leg['flight'], 'block_time' => $leg['block'] ?? null];
                if ($ground || $deadhead) {
                    $metadata['duty_type'] = $deadhead && ! $ground ? DutyEventType::Deadhead->value : DutyEventType::GeneralDuty->value;
                }
                $entries[] = $this->entry($package, $line['id'], $tripId.':leg:'.$index,
                    $ground || $deadhead ? 'duty' : 'flight', ($ground ? 'Ground transfer' : $leg['flight']).' '.$leg['origin'].'–'.$leg['destination'],
                    $departure, $arrival, $metadata, ['kind' => 'leg', 'trip' => (string) $tripId, 'index' => $index, 'date' => $leg['date']]);
            }
            $duties = $trip['duties'] ?? [];
            if ($duties === []) {
                $warnings[] = 'Duty times are incomplete. Reimport the original Trips PDF for complete duty exports.';
            }
            foreach ($duties as $index => $duty) {
                $start = $duty['report_at'] ?? null;
                $end = $duty['release_at'] ?? null;
                if (! is_string($start) || ! is_string($end) || $end <= $start) {
                    $warnings[] = 'Duty times are incomplete. Reimport the original Trips PDF for complete duty exports.';

                    continue;
                }
                $entries[] = $this->entry($package, $line['id'], $tripId.':duty:'.$index, 'duty', 'Flight duty · Trip '.$tripId,
                    CarbonImmutable::parse($start, 'UTC'), CarbonImmutable::parse($end, 'UTC'), ['duty_type' => DutyEventType::FlightDuty->value, 'trip_id' => (string) $tripId],
                    ['kind' => 'duty', 'trip' => (string) $tripId, 'index' => $index, 'date' => substr($start, 0, 10)]);
                for ($date = CarbonImmutable::parse($start, 'UTC')->startOfDay(); $date->format('Y-m-d') <= substr($end, 0, 10); $date = $date->addDay()) {
                    $calendar[$date->format('Y-m-d')] = ['status' => 'duty', 'activity' => 'Duty · Trip '.$tripId];
                }
            }
        }
        if (($line['pairings'] ?? []) === [] && $line['type'] !== 'reserve') {
            $warnings[] = 'No supported flight or duty details are linked to this line. Day-level calendar information is shown where available.';
        }
        usort($entries, static fn (array $left, array $right): int => [$left['event']['start'], $left['event']['download_id']] <=> [$right['event']['start'], $right['event']['download_id']]);

        return ['entries' => $entries, 'warnings' => array_values(array_unique($warnings)), 'calendar' => $calendar, 'last_date' => $lastDate];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array{kind: string, trip: ?string, index: ?int, date: ?string}  $occurrence
     * @return array{event: array<string, mixed>, occurrence: array{kind: string, trip: ?string, index: ?int, date: ?string}}
     */
    private function entry(BidPackage $package, string $line, string $identity, string $type, string $title, CarbonImmutable $start, CarbonImmutable $end, array $metadata, array $occurrence): array
    {
        $id = hash('sha256', $package->period.':'.$package->fleet.':'.$line.':'.$identity);

        $event = ['type' => $type, 'title' => $title, 'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(),
            'timezone' => 'UTC', 'download_id' => $id, 'metadata' => $metadata + ['event_uid' => $id, 'awarded_line' => $line]];
        if (($metadata['all_day'] ?? false) === true) {
            $event['schedule_label'] = $start->format('Y-m-d').' · All day (UTC)';
            $event['duration_label'] = 'Day-level assignment; duty hours unavailable';
        }

        return ['event' => $event, 'occurrence' => $occurrence];
    }

    private function date(mixed $value): bool
    {
        return is_string($value) && CarbonImmutable::hasFormat($value, 'Y-m-d');
    }

    private function clock(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $value) === 1;
    }
}
