<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleObservationData;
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
     */
    public function __construct(
        public ScheduleObservationData $observation,
        public ReconciliationAction $action,
        public PilotFlightLeg|ScheduleActivity|null $target = null,
        public array $changes = [],
        public array $candidates = [],
        public ?string $reason = null,
    ) {}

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
