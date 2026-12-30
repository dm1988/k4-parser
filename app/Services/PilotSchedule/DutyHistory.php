<?php

namespace App\Services\PilotSchedule;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind as Kind;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleObservation;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Half-open UTC intervals. Unknown time never supplies evidence of relief. */
final class DutyHistory
{
    /** @var list<array{int,int}> */
    public array $busy = [];

    /** @var list<array{int,int}> */
    public array $flying = [];

    /** @var list<array{int,int,string}> */
    private array $uncertain = [];

    /** @var array<int,array{start:int,end:int,legs:list<PilotFlightLeg>,kind:Kind}> */
    public array $duties = [];

    /** @var list<array{int,int}> */
    public array $markers = [];

    /** @param array<string,mixed> $manual */
    public function __construct(User $user, CarbonImmutable $day, ?int $selectedId, ?int $travel, array $manual = [])
    {
        $from = $day->startOfDay()->subDays(8);
        $until = $day->startOfDay()->addDays(9);
        $activities = $user->scheduleActivities()->active()->with('currentObservation')
            ->where(fn ($q) => $q->whereBetween('service_date', [$from, $until])
                ->orWhere(fn ($q) => $q->where('starts_at', '<', $until)->where('ends_at', '>', $from)))
            ->orderBy('starts_at')->orderBy('id')->get()->keyBy('id');
        $legs = $user->pilotFlightLegs()->active()->with('currentObservation')
            ->where(fn ($q) => $q->whereBetween('scheduled_departure_at', [$from, $until])
                ->orWhereIn('schedule_activity_id', $activities->modelKeys()))
            ->orderBy('scheduled_departure_at')->orderBy('id')->get();
        $linked = $legs->groupBy('schedule_activity_id');

        foreach ($activities as $activity) {
            $start = ($activity->starts_at ?? $activity->service_date)->timestamp;
            $end = ($activity->ends_at ?? $activity->service_date->addDay())->timestamp;
            $this->inspect($activity, $start, $end);
            if ($activity->disposition !== ScheduleDisposition::Scheduled) {
                continue;
            }
            if ($activity->kind === Kind::OneInSeven) {
                $this->markers[] = [$start, $end];
            }
            if (in_array($activity->kind, [Kind::Off, Kind::OneInSeven, Kind::Layover], true)) {
                continue;
            }
            if ($activity->all_day || ! $activity->starts_at || ! $activity->ends_at || $end <= $start) {
                $this->uncertain[] = [$start, max($end, $start + 86400), 'Missing duty times'];

                continue;
            }
            if ($activity->id === $selectedId && $travel !== null) {
                if ($travel > $start || $travel < $start - 86400) {
                    $this->uncertain[] = [$start, $end, 'Verify travel start within 24 hours before report'];
                } else {
                    $start = $travel;
                }
            }
            $members = $linked->get($activity->id, collect())->where('disposition', ScheduleDisposition::Scheduled)->values()->all();
            $last = last($members);
            foreach ($members as $member) {
                if (! $member->scheduled_arrival_at || $member->scheduled_arrival_at->timestamp > $end || $member->scheduled_departure_at->timestamp < $start) {
                    $this->uncertain[] = [$start, $end, 'Leg outside reported duty or missing arrival'];
                }
            }
            if ($last && $last->participation === FlightParticipation::Operating && $last->scheduled_arrival_at) {
                $end = max($end, $last->scheduled_arrival_at->timestamp + 1800);
            }
            if ($activity->kind === Kind::Reserve && ($activity->details['activity_code'] ?? null) !== 'R1') {
                $this->uncertain[] = [$start, $end, 'Verify reserve obligations'];

                continue;
            }
            if ($activity->kind === Kind::Reserve && ($activity->details['activity_code'] ?? null) === 'R1') {
                $this->uncertain[] = [$start, $end, 'Check R-1 combined duty and any subsequent assignment'];
            }
            $this->duties[$activity->id] = ['start' => $start, 'end' => $end, 'legs' => $members, 'kind' => $activity->kind];
            $this->busy[] = [$start, $end];
        }
        foreach ($legs as $leg) {
            $start = $leg->scheduled_departure_at->timestamp;
            $end = $leg->scheduled_arrival_at?->timestamp;
            $this->inspect($leg, $start, $end ?? $start + 86400);
            if ($leg->disposition !== ScheduleDisposition::Scheduled) {
                continue;
            }
            $duty = $this->duties[$leg->schedule_activity_id] ?? null;
            $release = $activities->get($leg->schedule_activity_id)?->ends_at;
            if (! $leg->schedule_activity_id && $end) {
                $saved = $leg->compliance_overrides;
                $bounds = $selectedId === -$leg->id ? $manual
                    : ($saved && $saved['version'] === ScheduleEvidence::version($leg) ? $saved['facts'] : []);
                if (isset($bounds['report'], $bounds['release'])) {
                    $report = CarbonImmutable::parse($bounds['report'], 'UTC')->timestamp;
                    $release = CarbonImmutable::parse($bounds['release'], 'UTC');
                    if ($report <= $start && $release->timestamp >= $end) {
                        $travelStart = $selectedId === -$leg->id ? $travel
                            : (isset($bounds['travel']) ? CarbonImmutable::parse($bounds['travel'], 'UTC')->timestamp : null);
                        if ($travelStart !== null) {
                            if ($travelStart > $report || $travelStart < $report - 86400) {
                                $this->uncertain[] = [$report, $end, 'Verify travel start within 24 hours before report'];
                            } else {
                                $report = $travelStart;
                            }
                        }
                        $finish = max($release->timestamp, $end + ($leg->participation === FlightParticipation::Operating ? 1800 : 0));
                        foreach ($this->duties as $other) {
                            if ($other['start'] < $finish && $other['end'] > $report) {
                                $this->uncertain[] = [$report, $finish, 'Overlapping duty periods require review'];
                            }
                        }
                        $duty = ['start' => $report, 'end' => $finish, 'legs' => [$leg], 'kind' => Kind::FlightDuty];
                        $this->duties[-$leg->id] = $duty;
                        $this->busy[] = [$report, $finish];
                    }
                }
            }
            if (! $duty || ! $end || $end <= $start || $start < $duty['start'] || ! $release || $end > $release->timestamp) {
                $this->uncertain[] = [$start, max($start + 1, $end ?? $start + 86400), 'Missing, ambiguous or incomplete duty link'];
            }
            if ($end && $end > $start) {
                $this->busy[] = [$start, $end];
                if ($leg->participation === FlightParticipation::Operating) {
                    $this->flying[] = [$start, $end];
                }
            }
        }
        foreach (ScheduleObservation::query()->ownedBy($user)->pendingReview()->get() as $item) {
            $date = CarbonImmutable::parse($item->payload['service_date'], 'UTC')->startOfDay()->timestamp;
            $this->uncertain[] = [$date, $date + 172800, 'Unresolved schedule change'];
        }
        $this->busy = self::merge($this->busy);
        $this->flying = self::merge($this->flying);
    }

    private function inspect(PilotFlightLeg|ScheduleActivity $record, int $start, int $end): void
    {
        if ($record->disposition === ScheduleDisposition::Proposed) {
            $this->uncertain[] = [$start, $end, 'Proposed assignment'];
        }
        if (! empty($record->currentObservation?->payload['details']['source_conflicts'])) {
            $this->uncertain[] = [$start, $end, 'Conflicting source observations'];
        }
    }

    public function missing(int $from, int $until): ?string
    {
        foreach ($this->uncertain as [$start,$end,$reason]) {
            if ($start < $until && $end > $from) {
                return $reason;
            }
        }

        return null;
    }

    /** @param list<array{int,int}> $intervals
     * @return list<array{int,int}>
     */
    private static function merge(array $intervals): array
    {
        sort($intervals);
        $merged = [];
        foreach ($intervals as [$start,$end]) {
            $i = array_key_last($merged);
            if ($i !== null && $merged[$i][1] >= $start) {
                $merged[$i][1] = max($merged[$i][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /** @return array{int,int} Longest gap within the window. */
    public function gap(int $from, int $until): array
    {
        $cursor = $from;
        $best = [$from, $from];
        foreach ($this->busy as [$start,$end]) {
            if ($start >= $until) {
                break;
            }
            if ($start - $cursor > $best[1] - $best[0]) {
                $best = [$cursor, $start];
            }
            $cursor = max($cursor, $end);
        }

        return $until - $cursor > $best[1] - $best[0] ? [$cursor, $until] : $best;
    }

    /** Sliding totals change slope only at a boundary or its 24-hour offset.
     * @param  list<array{int,int}>  $intervals
     * @return array{int,int} Peak seconds and window end.
     */
    public static function peak(array $intervals, int $start, int $end): array
    {
        $points = [$start, $end];
        foreach ($intervals as [$a,$b]) {
            array_push($points, $a, $b, $a + 86400, $b + 86400);
        }
        $peak = [0, $end];
        foreach ($points as $point) {
            if ($point < $start || $point > $end) {
                continue;
            }
            $total = 0;
            foreach ($intervals as [$a,$b]) {
                $total += max(0, min($point, $b) - max($point - 86400, $a));
            }
            if ($total > $peak[0]) {
                $peak = [$total, $point];
            }
        }

        return $peak;
    }
}
