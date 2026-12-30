<?php

namespace App\Services\PilotSchedule;

use App\Enums\FlightParticipation as Role;
use App\Enums\ScheduleActivityKind as Kind;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Carbon\CarbonImmutable;

/** @phpstan-type Finding array{rule:string,status:string,detail:string} */
final class ScheduleCompliance
{
    public const string UNKNOWN = 'Insufficient data';

    private const PASS = 'Meets checked rule';

    private const RISK = 'Potential conflict';

    private const NA = 'Not applicable';

    private const UNSUPPORTED = 'Unsupported';

    /** @var list<Finding> */
    private array $rows = [];

    private ?int $limiting = null;

    private int $remaining = PHP_INT_MAX;

    /** @param array<string,mixed> $facts
     * @return list<Finding>
     */
    public function evaluate(User $user, PilotFlightLeg|ScheduleActivity $event, array $facts): array
    {
        abort_unless($event->user_id === $user->id, 404);
        $this->rows = [];
        $this->limiting = null;
        $this->remaining = PHP_INT_MAX;
        if ($event->disposition !== ScheduleDisposition::Scheduled) {
            $this->add('FAR / CBA · Schedule', $event->disposition->isOffSchedule() ? self::NA : self::UNKNOWN, $event->disposition->label().' assignment');

            return $this->rows;
        }
        $id = $event instanceof PilotFlightLeg ? $event->schedule_activity_id : $event->id;
        $travel = empty($facts['travel']) ? null : self::instant($facts['travel']);
        $manual = $event instanceof PilotFlightLeg && ! $id && isset($facts['report'], $facts['release']);
        if ($event instanceof PilotFlightLeg && ! $id) {
            $id = -$event->id;
        }
        $history = new DutyHistory($user, $event->service_date, $id, $travel, $manual ? $facts : []);
        $duty = $history->duties[$id] ?? null;
        $day = $event->service_date->startOfDay()->timestamp;
        $authority = $facts['authority'] ?? '';
        $policy = ScheduleEvidence::policy($user, $event->service_date->toDateString());
        $election = ScheduleEvidence::election($policy, $facts['cargo'] ?? null);
        $crew = (int) ($facts['crew'] ?? 0);
        $far = null;
        if (! $authority || ($authority === 'flag' && ! $crew) || ! is_bool($election) || $day < strtotime('2023-09-28 UTC')) {
            $far = self::UNKNOWN;
            $this->add('FAR §121.500 / §121.513', $far, 'Verify dated operating authority, cargo category, Part 117 policy and §121.513 election.');
        } elseif ($election || ! in_array($authority, ['standard', 'domestic', 'flag'], true) || ($authority === 'flag' && $crew !== 2)) {
            $far = self::UNSUPPORTED;
            $this->add('FAR applicability', $far, $election ? 'Part 117 election applies.' : 'Alternate rules, other flag crew complements and deviations require separate review.');
        }
        $cba = ! empty($facts['agreement']) && $day >= strtotime('2021-03-01 UTC') ? null : self::UNKNOWN;
        if ($cba) {
            $this->add('CBA §28 · LOA 1', $cba, 'Confirm the 2021 Part I terms and any amendments in effect on this date.');
        }
        $complete = ! empty($facts['complete']);
        $this->weekly($history, $day, $complete, $far, $cba, $authority, $event, $facts);
        if (! $duty) {
            $off = $event instanceof ScheduleActivity && in_array($event->kind, [Kind::Layover, Kind::Off, Kind::OneInSeven], true);
            $this->add('FAR / CBA · Duty and rest', $off ? self::NA : self::UNKNOWN, $off ? 'Check relief against the surrounding duties.' : 'Need a unique timed duty, report, release and reserve obligations.');

            return $this->rows;
        }
        ['start' => $start,'end' => $end,'legs' => $legs] = $duty;
        $missing = $history->missing($start, $end) ?? ($complete ? null : 'Confirm all assignments, required travel and release.');
        $duration = $end - $start;
        $interval = self::span($start, $end).' · '.self::hours($duration).' duty';
        if ($travel !== null && $travel === $start) {
            $interval .= ' including nonlocal travel';
        }
        $this->add('Scheduled duty · CBA §18.B', $missing ? self::UNKNOWN : 'Scheduled estimate', $interval.'. Includes the 30-minute floor after terminating operating block-in.'.($missing ? ' '.$missing : ''));
        $coverage = $history->missing($start - 86400, $end) ?? ($complete ? null : 'Confirm all duty, including travel and other flying.');
        if (! $far && $authority !== 'domestic') {
            $section = [2 => 505, 3 => 507, 4 => 509][$crew] ?? null;
            if ($authority === 'flag') {
                $this->add('FAR §121.481 · Duty', self::NA, 'No standalone report-to-release cap.');
            } elseif ($section !== null) {
                [$seconds,$until] = DutyHistory::peak($history->busy, $start, $end);
                $this->measure("FAR §121.$section(b) · $crew pilots", $seconds, [2 => 16, 3 => 18, 4 => 20][$crew] * 3600, false, self::span($until - 86400, $until), $coverage, dutyMaximum: true);
            } else {
                $this->add('FAR §§121.505–509 · Duty', $crew ? self::UNSUPPORTED : self::UNKNOWN, 'Verify two, three or four pilots throughout the duty.');
            }
            [$flight,$until] = DutyHistory::peak($history->flying, $start, $end);
            $this->add($authority === 'flag' ? 'FAR §121.481(a) · Scheduled block' : 'FAR §121.503(a) · Scheduled block', $coverage ? self::UNKNOWN : 'Scheduled estimate',
                self::span($until - 86400, $until).' · '.self::hours($flight).' operating block. '.($coverage ?? 'Verify flight time, intervening rest above 8 h, flight deck and aloft limits.'));
            if ($crew === 2 && $flight > 28800) {
                $rule = $authority === 'flag' ? 'FAR §121.481(b)' : 'FAR §121.505(a)';
                if (isset($facts['beforeBreak'],$facts['breakAfter'],$facts['breakLength'])) {
                    $this->measure($rule.' · Relief begins', $facts['breakAfter'] * 60, 28800, false, 'Scheduled flight duty before relief', $coverage);
                    $this->measure($rule.' · Intervening rest', $facts['breakLength'] * 60, max(28800, $facts['beforeBreak'] * 120), true, 'Twice flying since previous rest, at least 8 h', $coverage);
                } else {
                    $this->add($rule, self::UNKNOWN, 'Verify intervening relief, hours flown and scheduled flight duty before relief.');
                }
            }
            if ($authority === 'standard' && in_array($crew, [3, 4], true)) {
                foreach (['deck' => 8, 'aloft' => $crew === 3 ? 12 : 16] as $field => $limit) {
                    $rule = 'FAR §121.'.$section.'(a) · '.$field;
                    if (isset($facts[$field])) {
                        $this->measure($rule, $facts[$field] * 60, $limit * 3600, false, 'Confirmed scheduled peak in 24 h', null);
                    } else {
                        $this->add($rule, self::UNKNOWN, 'Confirm scheduled '.$field.' time in 24 h. Maximum '.$limit.' h.');
                    }
                }
            }
        } elseif (! $far) {
            $this->add('FAR §121.471 · Duty', self::NA, 'No standalone report-to-release cap.');
            $this->domestic($history, $legs, $coverage);
        }
        if (! $cba) {
            $this->contractDuty($legs, $duty['kind'], $start, $end, $crew, $missing, $facts);
        }
        $this->rest($history, $start, $far, $cba, $authority, $facts);
        $this->limitingRule();

        return $this->rows;
    }

    /** @param list<PilotFlightLeg> $legs
     * @param  array<string,mixed>  $facts
     */
    private function contractDuty(array $legs, Kind $kind, int $start, int $end, int $crew, ?string $missing, array $facts): void
    {
        $operating = array_filter($legs, fn ($leg) => $leg->participation === Role::Operating);
        $last = array_key_last($operating);
        $duration = $end - $start;
        if (! $legs && $kind !== Kind::Deadhead) {
            $this->add('CBA §18.C', self::UNKNOWN, 'Verify operating legs, deadheads and any combined reserve assignment.');

            return;
        }
        if (! $operating) {
            $exception = ($facts['offBase'] ?? '') === 'yes';
            $this->measure('CBA §§18.C.4, 19.D.2', $duration, $exception ? 79200 : 72000, false,
                $exception ? 'Confirmed off-base release into days off under §18.C.4.' : 'Deadhead only. Verify any exception or extension separately.', $missing, dutyMaximum: true);

            return;
        }
        if (! $crew) {
            $this->add('CBA §18.C', self::UNKNOWN, 'Confirm operating pilots before departure. A roster headcount may include other roles.');

            return;
        }
        $trailing = $last < count($legs) - 1;
        if ($crew >= 4) {
            if ($duration > 86400) {
                $this->add('CBA §18.C.3.b · Extension', $duration > 93600 ? self::RISK : self::UNKNOWN, '26 h ceiling. Verify the specified reason, when it became known and crew concurrence.');
            }
            $this->measure('CBA §18.C.3', $duration, 86400, false, 'Augmented crew. Extensions up to 26 h require separate evidence.', $missing, dutyMaximum: true);
            if ($duration > 72000 || count($operating) > 2) {
                $this->add('CBA §18.C.3.b · Captains', match ($facts['captains'] ?? '') {
                    'two' => self::PASS,'one' => self::RISK,default => self::UNKNOWN
                }, 'Two captains required above 20 h or more than two operating legs.');
            }

            return;
        }
        if (count($operating) !== $last - array_key_first($operating) + 1 || ($trailing && array_key_first($operating) > 0)) {
            $this->add('CBA §18.C', self::UNSUPPORTED, 'Mixed deadhead sequence requires individual review.');

            return;
        }
        $base = $crew === 2 ? 14 : 17;
        $limit = $trailing ? $base + ($crew === 2 ? 4 : 3) : $base;
        $rule = $crew === 2 ? 'CBA §18.C.1' : 'CBA §18.C.2';
        if (! $trailing && $duration > $base * 3600) {
            $this->add($rule.' · Extension', $duration > ($base + 2) * 3600 || ($facts['concurrence'] ?? '') === 'no' ? self::RISK : (empty($facts['concurrence']) ? self::UNKNOWN : self::PASS),
                'After scheduling only · '.($base + 2).' h maximum with concurrence. Requested additional rest '.(int) ceil(($duration - $base * 3600) / 3600).' h.');
        }
        $this->measure($rule.' · Scheduled duty', $duration, $limit * 3600, false, $trailing ? 'Operating then deadhead.' : 'Scheduled maximum. Verify concurrence and requested extra rest for any extension.', $missing, dutyMaximum: true);
        if ($trailing && $legs[$last]->scheduled_arrival_at) {
            $this->measure($rule.' · Operating portion', $legs[$last]->scheduled_arrival_at->timestamp + 1800 - $start, $base * 3600, false, 'Through final operating block-in plus 30 min. Verify operating release.', $missing, dutyMaximum: true);
        }
    }

    /** @param array<string,mixed> $facts */
    private function weekly(DutyHistory $history, int $day, bool $complete, ?string $far, ?string $cba, string $authority, PilotFlightLeg|ScheduleActivity $event, array $facts): void
    {
        $worst = null;
        $unknown = null;
        for ($offset = 0; $offset < 7; $offset++) {
            $until = $day + ($offset + 1) * 86400;
            $from = $until - 7 * 86400;
            [$a,$b] = $history->gap($from, $until);
            $reason = $history->missing($from, $until) ?? ($complete ? null : 'Confirm full seven-day coverage and all relief.');
            $window = [$b - $a, self::span($from, $until).' · Longest gap '.self::span($a, $b), $reason];
            if ($reason) {
                if (! $unknown || $window[0] < $unknown[0]) {
                    $unknown = $window;
                }
            } elseif (! $worst || $window[0] < $worst[0]) {
                $worst = $window;
            }
        }
        foreach (array_filter([$worst, $unknown]) as [$duration,$label,$missing]) {
            if (! $far) {
                $this->measure(match ($authority) {
                    'domestic' => 'FAR §121.471(d)','flag' => 'FAR §121.481(d)',default => 'FAR §121.503(c)'
                }, $duration, 86400, true, $label, empty($facts['utc']) ? 'Verify the FAR day uses UTC.' : $missing);
            }
            if (! $cba) {
                $this->measure('CBA §§2, 18.G.3 · 1-in-7', $duration, 86400, true, $label, $missing);
            }
        }
        foreach ($history->markers as [$start,$end]) {
            if ($start >= $day + 7 * 86400 || $end <= $day - 6 * 86400) {
                continue;
            }
            [$left,$right] = $history->gap($start, $end);
            if ($right - $left < min(86400, $end - $start)) {
                $this->add('Roster · 1-in-7', self::RISK, self::span($start, $end).' overlaps scheduled duty.');
            }
        }
        if (! $cba && $event instanceof ScheduleActivity && $event->kind === Kind::OneInSeven) {
            $this->add('CBA §18.G.3 · Notice', match ($facts['notice'] ?? '') {
                'valid' => self::PASS,'late' => self::RISK,default => self::UNKNOWN
            }, 'A moved assignment requires notice before it starts. Retroactive assignment is prohibited.');
        }
    }

    /** @param list<PilotFlightLeg> $legs */
    private function domestic(DutyHistory $history, array $legs, ?string $missing): void
    {
        foreach ($legs as $leg) {
            if ($leg->participation !== Role::Operating || ! $leg->scheduled_arrival_at) {
                continue;
            }
            $end = $leg->scheduled_arrival_at->timestamp;
            [$flight] = DutyHistory::peak($history->flying, $end, $end);
            [$a,$b] = $history->gap($end - 86400, $end);
            [$normal,$reduced,$compensation] = self::domesticLimits($flight);
            $label = $leg->displayDesignator().' · '.self::span($a, $b).' · '.self::hours($flight).' scheduled block.';
            if ($b - $a < $normal && $b - $a >= $reduced) {
                [$next,$finish] = $history->gap($end, $a + 86400 + $compensation);
                $this->measure('FAR §121.471(c) · Reduced rest', $b - $a, $reduced, true, $label, $missing);
                $this->measure('FAR §121.471(c) · Compensation', $finish - $next, $compensation, true, 'Start by '.self::time($a + 86400).'. '.self::span($next, $finish), $missing ?? $history->missing($end, $a + 86400 + $compensation));
            } else {
                $this->measure('FAR §121.471(b) · Scheduled rest', $b - $a, $normal, true, $label, $missing);
            }
        }
    }

    /** @return array{int,int,int} Normal, reduced and compensatory rest in seconds. */
    public static function domesticLimits(int $flight): array
    {
        return match (true) {
            $flight < 28800 => [32400, 28800, 36000],
            $flight < 32400 => [36000, 28800, 39600],
            default => [39600, 32400, 43200],
        };
    }

    /** @param array<string,mixed> $facts */
    private function rest(DutyHistory $history, int $start, ?string $far, ?string $cba, string $authority, array $facts): void
    {
        $previous = null;
        foreach ($history->duties as $candidate) {
            if ($candidate['start'] < $start && (! $previous || $candidate['end'] > $previous['end'])) {
                $previous = $candidate;
            }
        }
        if (! $previous) {
            $this->add('Rest before report', self::UNKNOWN, 'Previous timed duty and release unavailable.');

            return;
        }
        $release = $previous['end'];
        $this->add('Scheduled release to report', $release > $start ? self::RISK : 'Scheduled estimate', self::span($release, $start).' · '.self::hours($start - $release).' gap');
        $missing = $history->missing($previous['start'], $start) ?? (empty($facts['complete']) ? 'Confirm both duty bounds and uninterrupted relief.' : null);
        if (! $far && $authority !== 'domestic') {
            $rule = $authority === 'flag' ? 'FAR §121.481(c)' : 'FAR §121.503(b)';
            if (! isset($facts['flown'])) {
                $this->add($rule, self::UNKNOWN, 'Need actual flying in the preceding 24-hour windows and actual ground rest.');
            } elseif ($facts['flown'] > 480) {
                if (empty($facts['ground']) || self::instant($facts['ground']) > $start) {
                    $this->add($rule, self::UNKNOWN, 'Confirm actual uninterrupted rest start excluding deadhead.');
                } else {
                    $this->minimum($rule, self::instant($facts['ground']), $start, $authority === 'flag' ? 64800 : 57600, $missing ?? (self::instant($facts['ground']) < $release ? 'Reconcile actual rest with scheduled release.' : null));
                }
            } else {
                $this->add($rule, self::NA, 'Reported flying did not exceed 8 h in 24 h.');
            }
        }
        if ($cba) {
            return;
        }
        if (! empty($facts['change'])) {
            $this->minimum('CBA §18.F.2.a · Revised report', self::instant($facts['change']), $start, 36000, null);
        }
        if ($previous['kind'] === Kind::Reserve && ! empty($facts['pairing'])) {
            $required = $facts['pairing'] === 'domestic' ? 28800 : 39600;
            $this->minimum('CBA §25.A.4 · Standalone R-1', $release, $start, $required, $missing ?? 'Confirm qualifying reserve rest start.');

            return;
        }
        if (($facts['pairing'] ?? '') === 'domestic') {
            $this->add('CBA §18.D.3', $far ?? self::NA, 'Wholly domestic pairing including deadheads. Use the applicable FAR rest checks.');

            return;
        }
        if (empty($facts['pairing']) || empty($facts['priorCrew'])) {
            $this->add('CBA §18.D', self::UNKNOWN, 'Verify previous crew and entire pairing including deadheads.');

            return;
        }
        $required = self::internationalMinimum($release - $previous['start'], (int) $facts['priorCrew']);
        $required += 3600 * (int) ceil(($facts['extension'] ?? 0) / 60);
        $earliest = $release;
        if (empty($facts['checkin']) || empty($facts['room']) || empty($facts['contact'])) {
            $missing = 'Need company check-in, room assignment and contact history.';
        } else {
            $checkin = self::instant($facts['checkin']);
            $assignment = empty($facts['assignment']) ? $checkin + 2700 : self::instant($facts['assignment']);
            if ($checkin > $start || self::instant($facts['room']) > $start || $checkin < $previous['start']) {
                $missing = 'Verify check-in and hotel times against the prior duty and next report.';
            }
            if ($assignment < $checkin) {
                $missing = 'Assignment must follow check-in.';
            }
            $earliest = max($release, self::instant($facts['room']), min($checkin + 2700, $assignment));
            if ($facts['contact'] === 'restart') {
                if (empty($facts['restart'])) {
                    $missing = 'Need rest restart time.';
                } else {
                    $earliest = max($earliest, self::instant($facts['restart']));
                }
            }
        }
        $this->minimum('CBA §§17.L.1.a, 18.C–F', $earliest, $start, $required, $missing);
    }

    public static function internationalMinimum(int $duty, int $crew): int
    {
        return 3600 * match (true) {
            $crew >= 4 || $duty > 86400 => 18,
            $duty > 72000 => 14,
            $duty > 64800 => 13,
            default => 11,
        };
    }

    private function minimum(string $rule, int $from, int $until, int $minimum, ?string $missing): void
    {
        $label = self::span($from, $until).($missing ? ' · Provisional' : ' · Earliest report '.self::time($from + $minimum));
        $this->measure($rule, $until - $from, $minimum, true, $label, $missing);
    }

    private function measure(string $rule, int $value, int $limit, bool $minimum, string $label, ?string $missing, bool $dutyMaximum = false): void
    {
        $margin = $minimum ? $value - $limit : $limit - $value;
        if ($dutyMaximum && ! $missing && $margin < $this->remaining) {
            $this->limiting = count($this->rows);
            $this->remaining = $margin;
        }
        $status = $missing ? self::UNKNOWN : ($margin < 0 ? self::RISK : self::PASS);
        $detail = $label.' · '.self::hours($value).($minimum ? ' / minimum ' : ' / maximum ').self::hours($limit);
        $detail .= $missing ? ' · '.$missing : ' · '.self::hours(abs($margin)).($margin >= 0 ? ' margin' : ($minimum ? ' short' : ' over'));
        $this->add($rule, $status, $detail);
    }

    /** Identify the closest or exceeded maximum without hiding other findings. */
    private function limitingRule(): void
    {
        if ($this->limiting !== null) {
            $this->rows[$this->limiting]['detail'] .= ' · Limiting duty rule';
        }
    }

    private function add(string $rule, string $status, string $detail): void
    {
        $this->rows[] = compact('rule', 'status', 'detail');
    }

    private static function hours(int $seconds): string
    {
        return ($seconds < 0 ? '−' : '').sprintf('%02d:%02d', intdiv(abs($seconds), 3600), intdiv(abs($seconds) % 3600, 60));
    }

    private static function instant(string $time): int
    {
        return CarbonImmutable::parse($time, 'UTC')->timestamp;
    }

    private static function time(int $time): string
    {
        return gmdate('M j Y H:i', $time).'Z';
    }

    private static function span(int $start, int $end): string
    {
        return self::time($start).' – '.self::time($end);
    }
}
