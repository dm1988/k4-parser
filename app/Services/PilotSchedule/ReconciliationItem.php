<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleObservationData;
use App\DTOs\ScheduleTimeChange;
use App\Enums\ReconciliationAction;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;

/**
 * The proposed outcome for one observation: the record it matched, what would change,
 * or the candidates a reviewer can choose between.
 */
final readonly class ReconciliationItem
{
    /**
     * @param  list<string>  $changes
     * @param  list<PilotFlightLeg|ScheduleActivity>  $candidates
     * @param  list<ScheduleTimeChange>  $timeChanges  The moved times among the changes.
     * @param  bool  $heldForPilot  The single candidate is a confident match, held only because applying it would undo the pilot's own change.
     */
    public function __construct(
        public ScheduleObservationData $observation,
        public ReconciliationAction $action,
        public PilotFlightLeg|ScheduleActivity|null $target = null,
        public array $changes = [],
        public array $candidates = [],
        public ?string $reason = null,
        public bool $heldForPilot = false,
        public array $timeChanges = [],
    ) {}

    /**
     * The record this observation confidently describes, or null when it is new or undecided.
     */
    public function matchedRecord(): PilotFlightLeg|ScheduleActivity|null
    {
        return $this->target ?? ($this->heldForPilot ? $this->candidates[0] : null);
    }

    /** @return list<mixed> */
    public function fingerprint(): array
    {
        $reference = static fn (PilotFlightLeg|ScheduleActivity $record): string => $record::class.':'.$record->getKey().':'.$record->revision;

        return [
            $this->observation->occurrenceKey,
            $this->action->value,
            $this->target === null ? null : $reference($this->target),
            array_map($reference, $this->candidates),
            $this->changes,
        ];
    }
}
