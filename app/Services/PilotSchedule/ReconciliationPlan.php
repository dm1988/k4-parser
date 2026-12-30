<?php

namespace App\Services\PilotSchedule;

use App\Enums\ReconciliationAction;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;

/**
 * A preview of applying one source to a pilot's schedule. The fingerprint covers every
 * matched and candidate record revision, so an apply from a stale preview is detected.
 */
final readonly class ReconciliationPlan
{
    public string $fingerprint;

    /**
     * @param  list<ReconciliationItem>  $items
     * @param  list<PilotFlightLeg|ScheduleActivity>  $removals
     */
    public function __construct(
        public array $items,
        public array $removals,
        public int $untouchedCount = 0,
    ) {
        $this->fingerprint = hash('sha256', json_encode([
            array_map(static fn (ReconciliationItem $item): array => $item->fingerprint(), $items),
            array_map(static fn (PilotFlightLeg|ScheduleActivity $record): string => $record::class.':'.$record->getKey().':'.$record->revision, $removals),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(array_map(static fn (ReconciliationAction $action): string => $action->value, ReconciliationAction::cases()), 0);

        foreach ($this->items as $item) {
            $counts[$item->action->value]++;
        }

        return $counts + ['removals' => count($this->removals)];
    }

    public function item(string $occurrenceKey): ?ReconciliationItem
    {
        foreach ($this->items as $item) {
            if ($item->observation->occurrenceKey === $occurrenceKey) {
                return $item;
            }
        }

        return null;
    }
}
