<?php

namespace App\Services\PilotSchedule;

use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleCorrectionAction;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleCorrection;
use App\Models\ScheduleObservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Repairs roster assignments that earlier parser versions saved twice. It changes a record only
 * when the stored observations prove what the roster said:
 *
 * - A 1-in-7 rest saved with the same start and end instant is the 24-hour rest the roster
 *   listed. Because it occupied no time, each later import saved another copy.
 * - A reserve or training code such as `FDR1` was once saved as a flight from a station to
 *   itself, then as the activity it is.
 *
 * Copies are combined only when separate imports reported them. Assignments that one import
 * listed separately stay separate, and a copy the pilot changed is left for the pilot. A
 * combined copy keeps its record, observations, and calendar UID, but leaves the roster.
 *
 * @phpstan-type Repair array{action: string, assignment: string, reason: string}
 */
class ScheduleDuplicates
{
    public const string COMBINED = 'Combined duplicate';

    /** @var array<string, list<int>> */
    private array $importIds = [];

    public function __construct(private ScheduleCorrections $corrections, private DutyLegLinker $dutyLegLinker) {}

    /**
     * @param  bool  $apply  Whether to save the repairs or only report them.
     * @return list<Repair>
     */
    public function repair(User $user, bool $apply): array
    {
        DB::beginTransaction();

        try {
            $repairs = $this->repairs($user);
        } catch (\Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $apply ? DB::commit() : DB::rollBack();

        return $repairs;
    }

    /**
     * @return list<Repair>
     */
    private function repairs(User $user): array
    {
        $activities = $user->scheduleActivities()->with(['corrections', 'currentObservation', 'baselineObservation'])
            ->where('disposition', ScheduleDisposition::Scheduled)->where('authority', ScheduleSourceKind::Roster)
            ->whereNotNull('starts_at')->whereNotNull('ends_at')->orderBy('id')->get();
        $legs = $user->pilotFlightLegs()->with('corrections')
            ->where('disposition', ScheduleDisposition::Scheduled)->where('authority', ScheduleSourceKind::Roster)
            ->whereColumn('origin', 'destination')->orderBy('id')->get();
        $this->importIds = [];

        foreach (ScheduleObservation::query()->ownedBy($user)
            ->where(fn ($query) => $query->whereIn('schedule_activity_id', $activities->modelKeys())->orWhereIn('pilot_flight_leg_id', $legs->modelKeys()))
            ->get(['schedule_import_id', 'schedule_activity_id', 'pilot_flight_leg_id']) as $observation) {
            $this->importIds[$observation->schedule_activity_id !== null ? 'activity:'.$observation->schedule_activity_id : 'leg:'.$observation->pilot_flight_leg_id][] = $observation->schedule_import_id;
        }

        $collapsed = $activities->filter($this->isCollapsedRest(...))->values();

        return [
            ...$this->combineRests($user, $collapsed),
            ...$this->restoreRestEnds($collapsed),
            ...$this->combineMisreadFlights($user, $legs, $activities),
        ];
    }

    /**
     * Whether the roster listed a 1-in-7 rest that was saved without its 24 hours.
     */
    private function isCollapsedRest(ScheduleActivity $activity): bool
    {
        $payload = $activity->baselineObservation->payload ?? [];

        return $this->activityCode($activity) === ScheduleActivityKind::ONE_IN_SEVEN_CODE
            && ($payload['starts_at'] ?? null) !== null
            && $payload['starts_at'] === ($payload['ends_at'] ?? null)
            && $activity->starts_at->equalTo($activity->ends_at);
    }

    /**
     * @param  Collection<int, ScheduleActivity>  $collapsed
     * @return list<Repair>
     */
    private function combineRests(User $user, Collection $collapsed): array
    {
        $repairs = [];

        foreach ($collapsed->groupBy(fn (ScheduleActivity $activity): string => $activity->station.'|'.$activity->starts_at->getTimestamp()) as $copies) {
            /** @var list<ScheduleActivity> $kept */
            $kept = [];

            foreach ($copies->sortBy(fn (ScheduleActivity $activity): array => [$this->changedByPilot($activity) ? 0 : 1, $activity->id]) as $copy) {
                $original = $copy->station === null ? null : collect($kept)->first(fn (ScheduleActivity $record): bool => $this->separateImports($record, $copy));

                if ($original === null) {
                    $kept[] = $copy;

                    continue;
                }

                $repairs[] = $this->combine($user, $original, $copy);
            }
        }

        return $repairs;
    }

    /**
     * @param  Collection<int, ScheduleActivity>  $collapsed
     * @return list<Repair>
     */
    private function restoreRestEnds(Collection $collapsed): array
    {
        $repairs = [];

        foreach ($collapsed as $rest) {
            if ($rest->disposition !== ScheduleDisposition::Scheduled || ($rest->corrected_fields ?? []) !== []) {
                continue;
            }

            $overrides = $rest->compliance_overrides;
            $evidenceIsCurrent = ($overrides['version'] ?? null) === ScheduleEvidence::version($rest);
            $savedEnd = $this->corrections->current($rest, 'ends_at');
            $rest->update(['kind' => ScheduleActivityKind::OneInSeven, 'ends_at' => $rest->starts_at->addDay(), 'revision' => $rest->revision + 1]);

            if ($evidenceIsCurrent) {
                $rest->compliance_overrides = [...$overrides, 'version' => ScheduleEvidence::version($rest)];
                $rest->save();
            }

            $this->corrections->record($rest, ScheduleCorrectionAction::RestEndRepaired, [
                'ends_at' => ['from' => $savedEnd, 'to' => $this->corrections->current($rest, 'ends_at')],
            ]);
            $repairs[] = ['action' => 'Restored 24-hour rest', 'assignment' => $this->describe($rest), 'reason' => 'The roster listed a 1-in-7 rest that ends at the clock time it starts.'];
        }

        return $repairs;
    }

    /**
     * @param  Collection<int, PilotFlightLeg>  $legs
     * @param  Collection<int, ScheduleActivity>  $activities
     * @return list<Repair>
     */
    private function combineMisreadFlights(User $user, Collection $legs, Collection $activities): array
    {
        $repairs = [];

        foreach ($legs as $leg) {
            $code = $this->normalizedCode($leg->flight_designator);
            $matches = $activities->filter(fn (ScheduleActivity $activity): bool => $code !== ''
                && in_array($activity->kind, [ScheduleActivityKind::Reserve, ScheduleActivityKind::Training], true)
                && $this->activityCode($activity) === $code
                && $activity->station === $leg->origin
                && $activity->starts_at->equalTo($leg->scheduled_departure_at)
                && $leg->scheduled_arrival_at !== null && $activity->ends_at->equalTo($leg->scheduled_arrival_at));

            if ($matches->count() === 1 && $this->separateImports($matches->first(), $leg) && ! $this->changedByPilot($leg)) {
                $repairs[] = $this->combine($user, $matches->first(), $leg);
            }
        }

        return $repairs;
    }

    /**
     * Takes the copy off the roster and notes it in both histories.
     *
     * @return Repair
     */
    private function combine(User $user, ScheduleActivity $original, PilotFlightLeg|ScheduleActivity $copy): array
    {
        $copyReference = $this->reference($copy);
        $reason = $this->describe($copy).' was saved from a separate import of the same assignment. Its import history is kept.';
        $copy->update(['disposition' => ScheduleDisposition::Duplicate, 'revision' => $copy->revision + 1]);
        $this->importIds[$this->reference($original)] = [...$this->importIds[$this->reference($original)], ...$this->importIds[$copyReference]];
        $this->dutyLegLinker->linkAround($user, [DutyLegLinker::interval($copy)]);

        foreach ([$original, $copy] as $record) {
            $this->corrections->record($record, ScheduleCorrectionAction::DuplicateCombined, [
                'duplicate' => ['from' => $copyReference, 'to' => $this->reference($original)],
            ], $reason);
        }

        return ['action' => self::COMBINED, 'assignment' => $this->describe($original), 'reason' => $reason];
    }

    /**
     * Whether both records have import evidence and no import reported both of them. The copy
     * must also be untouched by the pilot.
     */
    private function separateImports(ScheduleActivity $original, PilotFlightLeg|ScheduleActivity $copy): bool
    {
        $originalImports = $this->importIds[$this->reference($original)] ?? [];
        $copyImports = $this->importIds[$this->reference($copy)] ?? [];

        return ! $this->changedByPilot($copy) && $originalImports !== [] && $copyImports !== [] && array_intersect($originalImports, $copyImports) === [];
    }

    private function changedByPilot(PilotFlightLeg|ScheduleActivity $record): bool
    {
        return ($record->corrected_fields ?? []) !== [] || $record->compliance_overrides !== null
            || $record->corrections->contains(fn (ScheduleCorrection $correction): bool => $correction->action->isPilotChange());
    }

    private function activityCode(ScheduleActivity $activity): string
    {
        return $this->normalizedCode($activity->currentObservation->payload['details']['activity_code'] ?? $activity->details['activity_code'] ?? null);
    }

    private function normalizedCode(?string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    }

    private function reference(PilotFlightLeg|ScheduleActivity $record): string
    {
        return ($record instanceof PilotFlightLeg ? 'leg:' : 'activity:').$record->id;
    }

    private function describe(PilotFlightLeg|ScheduleActivity $record): string
    {
        return $record instanceof PilotFlightLeg
            ? $record->displayDesignator().' '.$record->routeLabel().' '.$record->scheduled_departure_at->utc()->format('M j H:i').'Z'
            : ($record->details['title'] ?? $record->kind->label()).' '.$record->starts_at?->utc()->format('M j H:i').'Z';
    }
}
