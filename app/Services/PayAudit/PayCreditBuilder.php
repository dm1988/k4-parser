<?php

namespace App\Services\PayAudit;

use App\Enums\PayAuditInputType;
use App\Models\PayAuditInput;
use Illuminate\Support\Collection;

/**
 * Builds the audit's credit components: one per source fact and enabled rule, each with its rule,
 * Day, basis, weight, exact credit and the evidence behind it. The daily table projects these into
 * its leaf columns and composes parents from them, so a credit is never counted twice. A component
 * whose facts are missing carries no credit and says what is missing.
 *
 * @phpstan-import-type Activity from ConfirmedFlightAdapter
 * @phpstan-import-type ScheduledLeg from ScheduleEvidenceAdapter
 * @phpstan-import-type Seconds from ExactSeconds
 *
 * @phpstan-type Component array{
 *     key: string,
 *     detail_key: string,
 *     label: string,
 *     leg_public_id: ?string,
 *     rule_id: string,
 *     code: 'BLKCR'|'DHD',
 *     date: string,
 *     state: 'known'|'needs_evidence'|'unsupported',
 *     basis: ?string,
 *     basis_seconds: ?int,
 *     weight: non-empty-string,
 *     credit: Seconds|null,
 *     condition: ?string,
 *     entry_id: ?int,
 *     revision_id: ?int,
 *     leg_id: ?int,
 *     leg_revision: ?int,
 *     input_id: ?int,
 *     explanation: string
 * }
 */
class PayCreditBuilder
{
    public const VERSION = 'credits-1+'.PayRuleCatalog::VERSION;

    private const DAY_OFF_CONDITION = 'Assumes this was not a Scheduled Duty Free Day Off; day-off flying is paid under §5.L.1 instead.';

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @param  Collection<int, PayAuditInput>  $inputs  The pilot's active assertions for the context.
     * @return list<Component>
     */
    public function components(array $activities, array $scheduled, Collection $inputs): array
    {
        $carriers = $inputs->filter(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::DeadheadCarrier && $input->pilot_flight_leg_id !== null)
            ->keyBy('pilot_flight_leg_id');
        $components = [];

        foreach ($activities as $activity) {
            if ($activity['scope'] !== 'in_range' || ! $activity['completed'] || in_array($activity['inclusion'], ['excluded'], true)) {
                continue;
            }

            $isDeadheadLeg = $activity['leg_id'] !== null && $activity['participation'] === 'deadhead';

            if ($isDeadheadLeg && in_array($activity['kind'], ['flight', 'positioning'], true)) {
                $components[] = $this->deadhead(
                    'entry-'.$activity['entry_public_id'],
                    $activity['departure_date'],
                    (int) $activity['leg_id'],
                    (int) $activity['leg_revision'],
                    (string) $activity['leg_public_id'],
                    trim(($activity['designator'] ?? 'Deadhead').' '.($activity['route'] ?? '')),
                    $activity['scheduled_seconds'],
                    $activity['block_state'] === 'known' ? $activity['block_seconds'] : null,
                    $carriers->get((int) $activity['leg_id']),
                    $activity['entry_id'],
                    $activity['revision_id'],
                );
            } elseif ($activity['kind'] === 'flight') {
                $components[] = $this->flight($activity);
            }
        }

        foreach ($scheduled as $leg) {
            if (! $leg['completed']) {
                continue;
            }

            $components[] = match ($leg['participation']) {
                'deadhead' => $this->deadhead('leg-'.$leg['leg_public_id'], $leg['departure_date'], $leg['leg_id'], $leg['leg_revision'], $leg['leg_public_id'], trim($leg['designator'].' '.$leg['route']), $leg['scheduled_seconds'], null, $carriers->get($leg['leg_id'])),
                'ground_transfer' => $this->component('leg-'.$leg['leg_public_id'], PayRuleCatalog::SURFACE_DEADHEAD, 'DHD', $leg['departure_date'], 'unsupported', trim($leg['designator'].' '.$leg['route']), explanation: $leg['designator'].' is a ground transfer. Deadhead by surface (§5.H.2) is not calculated yet.', evidence: ['leg_id' => $leg['leg_id'], 'leg_revision' => $leg['leg_revision'], 'leg_public_id' => $leg['leg_public_id']]),
                default => $this->component('leg-'.$leg['leg_public_id'], PayRuleCatalog::FLIGHT, 'BLKCR', $leg['departure_date'], 'needs_evidence', trim($leg['designator'].' '.$leg['route']), explanation: $leg['designator'].' is scheduled but has no confirmed logbook entry.', evidence: ['leg_id' => $leg['leg_id'], 'leg_revision' => $leg['leg_revision'], 'leg_public_id' => $leg['leg_public_id']]),
            };
        }

        usort($components, fn (array $a, array $b): int => [$a['date'], $a['code'], $a['key']] <=> [$b['date'], $b['code'], $b['key']]);

        return $components;
    }

    /**
     * §5.E: one PCH per hour of actual block, on the departure Day.
     *
     * @param  Activity  $activity
     * @return Component
     */
    private function flight(array $activity): array
    {
        $key = 'entry-'.$activity['entry_public_id'];
        $name = $activity['designator'] ?? 'Flight';
        $label = trim($name.' '.($activity['route'] ?? ''));
        $evidence = ['entry_id' => $activity['entry_id'], 'revision_id' => $activity['revision_id'], 'leg_id' => $activity['leg_id'], 'leg_revision' => $activity['leg_revision'], 'leg_public_id' => $activity['leg_public_id']];

        if ($activity['inclusion'] === 'needs_review') {
            return $this->component($key, PayRuleCatalog::FLIGHT, 'BLKCR', $activity['departure_date'], 'needs_evidence', $label, explanation: $name.' needs review before it counts.', evidence: $evidence);
        }

        if ($activity['block_state'] !== 'known' || $activity['block_seconds'] === null) {
            return $this->component($key, PayRuleCatalog::FLIGHT, 'BLKCR', $activity['departure_date'], 'needs_evidence', $label, explanation: $name.' has no known actual block. '.($activity['block_note'] ?? ''), evidence: $evidence);
        }

        return $this->component(
            $key, PayRuleCatalog::FLIGHT, 'BLKCR', $activity['departure_date'], 'known', $label,
            basis: 'actual_block', basisSeconds: $activity['block_seconds'], weight: '1', credit: $activity['block_seconds'],
            condition: self::DAY_OFF_CONDITION,
            explanation: $name.': actual block '.$this->clock($activity['block_seconds']).' × 1 (§5.E).',
            evidence: $evidence,
        );
    }

    /**
     * §5.H.1: 50% of scheduled block on a passenger carrier, or 50% of actual block on a
     * non-passenger carrier, for one segment. The carrier category comes only from the pilot's
     * confirmation for the current leg revision.
     *
     * @return Component
     */
    private function deadhead(string $key, string $date, int $legId, int $legRevision, string $legPublicId, string $name, ?int $scheduledSeconds, ?int $actualSeconds, ?PayAuditInput $carrier, ?int $entryId = null, ?int $revisionId = null): array
    {
        $evidence = ['entry_id' => $entryId, 'revision_id' => $revisionId, 'leg_id' => $legId, 'leg_revision' => $legRevision, 'leg_public_id' => $legPublicId];

        if ($carrier === null) {
            return $this->component($key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'needs_evidence', $name, explanation: 'Confirm whether deadhead '.$name.' was on a passenger or a non-passenger carrier.', evidence: $evidence);
        }

        if ($carrier->pilot_flight_leg_revision !== $legRevision) {
            return $this->component($key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'needs_evidence', $name, explanation: 'Deadhead '.$name.' changed after you confirmed its carrier. Confirm it again.', evidence: $evidence);
        }

        $evidence['input_id'] = $carrier->id;
        $passenger = $carrier->value === 'passenger';
        $basisSeconds = $passenger ? $scheduledSeconds : $actualSeconds;

        if ($basisSeconds === null) {
            return $this->component($key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'needs_evidence', $name, explanation: $passenger
                ? 'Deadhead '.$name.' has no scheduled times, which a passenger-carrier deadhead is credited from.'
                : 'Deadhead '.$name.' needs a confirmed logbook entry with OUT and IN, which a non-passenger-carrier deadhead is credited from.', evidence: $evidence);
        }

        return $this->component(
            $key, PayRuleCatalog::AIR_DEADHEAD, 'DHD', $date, 'known', $name,
            basis: $passenger ? 'scheduled_block' : 'actual_block', basisSeconds: $basisSeconds, weight: '1/2',
            credit: ExactSeconds::weighted($basisSeconds, '1/2'),
            explanation: 'Deadhead '.$name.' on a '.($passenger ? 'passenger' : 'non-passenger').' carrier: '.($passenger ? 'scheduled' : 'actual').' block '.$this->clock($basisSeconds).' × 50% (§5.H.1). Carrier from your confirmation: '.$carrier->source.'.',
            evidence: $evidence,
        );
    }

    /**
     * @param  'BLKCR'|'DHD'  $code
     * @param  'known'|'needs_evidence'|'unsupported'  $state
     * @param  non-empty-string  $weight
     * @param  Seconds|null  $credit
     * @param  array{entry_id?: ?int, revision_id?: ?int, leg_id?: ?int, leg_revision?: ?int, leg_public_id?: ?string, input_id?: ?int}  $evidence
     * @return Component
     */
    private function component(
        string $key,
        string $ruleId,
        string $code,
        string $date,
        string $state,
        string $label,
        string $explanation,
        ?string $basis = null,
        ?int $basisSeconds = null,
        string $weight = '1',
        int|string|null $credit = null,
        ?string $condition = null,
        array $evidence = [],
    ): array {
        return [
            'key' => $code.':'.$key,
            'detail_key' => $key,
            'label' => $label,
            'leg_public_id' => $evidence['leg_public_id'] ?? null,
            'rule_id' => $ruleId,
            'code' => $code,
            'date' => $date,
            'state' => $state,
            'basis' => $basis,
            'basis_seconds' => $basisSeconds,
            'weight' => $weight,
            'credit' => $credit,
            'condition' => $condition,
            'entry_id' => $evidence['entry_id'] ?? null,
            'revision_id' => $evidence['revision_id'] ?? null,
            'leg_id' => $evidence['leg_id'] ?? null,
            'leg_revision' => $evidence['leg_revision'] ?? null,
            'input_id' => $evidence['input_id'] ?? null,
            'explanation' => trim($explanation),
        ];
    }

    private function clock(int $seconds): string
    {
        return intdiv($seconds, 3600).':'.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).($seconds % 60 === 0 ? '' : ':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT));
    }
}
