<?php

namespace App\Services\PilotSchedule;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ScheduleEvidence
{
    public static function airline(User $user): string
    {
        return strtoupper($user->airline_iata_code ?: config('schedule.airline_codes.iata'));
    }

    /** @return list<array<string,mixed>> */
    public static function policies(User $user): array
    {
        return DB::table('schedule_company_policies')->where('airline', self::airline($user))
            ->orderByDesc('effective_from')->get()->map(static fn (object $row): array => [
                'from' => $row->effective_from, 'until' => $row->effective_until,
                ...json_decode($row->settings, true, flags: JSON_THROW_ON_ERROR),
            ])->all();
    }

    /** @param array<string,mixed> $settings */
    public static function savePolicy(User $user, array $settings): void
    {
        abort_unless($user->isAdmin(), 403);
        $from = $settings['from'];
        $until = $settings['until'] ?? null;
        unset($settings['from'], $settings['until']);
        DB::table('schedule_company_policies')->upsert([[
            'airline' => self::airline($user), 'effective_from' => $from, 'effective_until' => $until ?: null,
            'settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]], ['airline', 'effective_from'], ['effective_until', 'settings', 'updated_at']);
    }

    /** @return array<string,mixed> */
    public static function policy(User $user, string $date): array
    {
        foreach (self::policies($user) as $policy) {
            if ($policy['from'] <= $date) {
                return $policy['until'] && $policy['until'] < $date ? [] : $policy;
            }
        }

        return [];
    }

    /** @param array<string,mixed> $policy */
    public static function election(array $policy, ?string $cargo): ?bool
    {
        if (! $cargo) {
            $government = self::election($policy, 'government_contract_cargo');

            return $government === self::election($policy, 'other_cargo') ? $government : null;
        }

        return match ($policy[$cargo] ?? 'inherit') {
            'yes' => true,
            'no' => false,
            'unknown' => null,
            default => config('schedule.legality.part_117_election.'.$cargo),
        };
    }

    /** @return array<string,mixed> */
    public static function defaults(User $user, PilotFlightLeg|ScheduleActivity $event): array
    {
        $policy = self::policy($user, $event->service_date->toDateString());
        $defaults = array_filter([
            'sameElection' => self::election($policy, null) !== null,
            'authority' => $policy['authority'] ?? null,
            'cargo' => $policy['cargo'] ?? null,
            'agreement' => ($policy['agreement'] ?? '') === 'kalitta2021',
            'utc' => $policy['utc'] ?? false,
        ]);
        $duty = $event instanceof PilotFlightLeg ? $event->duty : $event;
        if ($duty && $duty->user_id !== $user->id) {
            abort(404);
        }
        if ($event instanceof ScheduleActivity && in_array($event->kind, [ScheduleActivityKind::OneInSeven, ScheduleActivityKind::Layover, ScheduleActivityKind::Off], true)) {
            $defaults['relief'] = true;
            $defaults['marker'] = $event->kind === ScheduleActivityKind::OneInSeven;

            return $defaults;
        }
        if ($event instanceof PilotFlightLeg && ! $duty) {
            $defaults['unlinked'] = true;
        }
        if ($duty?->starts_at && $duty->ends_at && ! $duty->all_day) {
            $defaults['bounds'] = $duty->starts_at->utc()->format('M j H:i').' – '.$duty->ends_at->utc()->format('M j H:i').' UTC';
        }
        $legs = $duty ? $user->pilotFlightLegs()->where('schedule_activity_id', $duty->id)
            ->where('disposition', ScheduleDisposition::Scheduled)->where('participation', FlightParticipation::Operating)
            ->with('currentObservation')->get()->all() : [$event];
        $counts = [];
        $dutyDetails = $duty?->currentObservation?->payload['details'] ?? $duty->details ?? [];
        if (! empty($dutyDetails['source_conflicts'])) {
            return $defaults;
        }
        $dutyCount = $dutyDetails['pilot_count'] ?? null;
        foreach ($legs as $leg) {
            $details = $leg->currentObservation?->payload['details'] ?? [];
            if (! empty($details['source_conflicts'])) {
                return $defaults;
            }
            $counts[] = (int) ($details['pilot_count'] ?? $dutyCount);
        }
        if ($dutyCount) {
            $counts[] = (int) $dutyCount;
        }
        if (count(array_unique($counts)) === 1 && $counts[0] >= 2) {
            $defaults['crew'] = min(5, $counts[0]);
        }

        return $defaults;
    }

    public static function version(PilotFlightLeg|ScheduleActivity $event): string
    {
        $duty = $event instanceof PilotFlightLeg ? ($event->schedule_activity_id ? $event->duty : null) : $event;

        return implode(':', [$event->revision, $event->current_observation_id, $duty?->id, $duty?->revision, $duty?->current_observation_id]);
    }
}
