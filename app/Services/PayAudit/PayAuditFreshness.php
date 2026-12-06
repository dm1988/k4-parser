<?php

namespace App\Services\PayAudit;

use App\Enums\PayAuditSelectionMode;
use App\Models\PayAuditRun;
use App\Models\User;

/**
 * Compares a saved run's frozen dependencies with today's sources for the same selection. The
 * saved run never changes; this only names what is newer so the pilot can generate a new run.
 */
class PayAuditFreshness
{
    public function __construct(
        private PayAuditReportBuilder $builder,
        private PayPeriodCatalog $catalog,
    ) {}

    /**
     * @return list<string> Plain-language changes, empty when the run is current.
     */
    public function changes(User $user, PayAuditRun $run): array
    {
        $saved = $run->payload['dependencies'] ?? null;

        if (! is_array($saved)) {
            return [];
        }

        $month = null;

        if ($run->selection_mode === PayAuditSelectionMode::PayrollMonth) {
            $month = $this->catalog->month($run->context, (string) $run->period_label);

            if ($month === null) {
                return ['The '.$run->period_label.' payroll month is no longer published.'];
            }
        }

        $selection = new PayAuditSelection(
            context: $run->context,
            mode: $run->selection_mode,
            startsOn: $month->starts_on ?? $run->starts_on,
            endsOn: $month->ends_on ?? $run->ends_on,
            cutoff: $run->actuals_cutoff,
            month: $month,
        );
        $current = $this->builder->build($user, $selection)['dependencies'];
        $changes = [];

        if ($month !== null && ($month->starts_on->toDateString() !== $run->starts_on->toDateString() || $month->ends_on->toDateString() !== $run->ends_on->toDateString())) {
            $changes[] = 'The '.$month->label.' payroll month now runs '.$month->starts_on->toDateString().' to '.$month->ends_on->toDateString().' (revision '.$month->revision.').';
        } elseif ($current['period_revisions'] !== $saved['period_revisions']) {
            $changes[] = 'A published payroll month near these dates was added or corrected.';
        }

        $savedRevisions = $saved['revisions'];
        $amended = count(array_filter($current['revisions'], fn (int $revision, int $entry): bool => isset($savedRevisions[$entry]) && $savedRevisions[$entry] !== $revision, ARRAY_FILTER_USE_BOTH));
        $added = count(array_diff_key($current['revisions'], $savedRevisions));
        $removed = count(array_diff_key($savedRevisions, $current['revisions']));

        if ($amended > 0) {
            $changes[] = trans_choice('{1} :count logbook entry was amended.|[2,*] :count logbook entries were amended.', $amended, ['count' => $amended]);
        }

        if ($added > 0) {
            $changes[] = trans_choice('{1} :count confirmed logbook entry was added.|[2,*] :count confirmed logbook entries were added.', $added, ['count' => $added]);
        }

        if ($removed > 0) {
            $changes[] = trans_choice('{1} :count logbook entry no longer falls in these dates.|[2,*] :count logbook entries no longer fall in these dates.', $removed, ['count' => $removed]);
        }

        $savedLegs = $saved['legs'] ?? [];
        $changedLegs = count(array_filter($current['legs'], fn (int $revision, int $leg): bool => ($savedLegs[$leg] ?? null) !== $revision, ARRAY_FILTER_USE_BOTH))
            + count(array_diff_key($savedLegs, $current['legs']));

        if ($changedLegs > 0) {
            $changes[] = trans_choice('{1} :count scheduled leg changed.|[2,*] :count scheduled legs changed.', $changedLegs, ['count' => $changedLegs]);
        }

        $savedReserve = $saved['reserve'] ?? [];
        $changedReserve = count(array_filter($current['reserve'], fn (int $revision, int $activity): bool => ($savedReserve[$activity] ?? null) !== $revision, ARRAY_FILTER_USE_BOTH))
            + count(array_diff_key($savedReserve, $current['reserve']));

        if ($changedReserve > 0) {
            $changes[] = trans_choice('{1} :count reserve assignment changed.|[2,*] :count reserve assignments changed.', $changedReserve, ['count' => $changedReserve]);
        }

        foreach ($current['awards'] as $label => $award) {
            if (($saved['awards'][$label] ?? null) !== $award) {
                $changes[] = 'Your '.$label.' bid award or its line changed.';
            }
        }

        $savedProfile = $saved['profile'] ?? [];

        if (($savedProfile['position'] ?? null) !== $current['profile']['position']) {
            $changes[] = 'Your profile position changed.';
        }

        if (($savedProfile['fleet'] ?? null) !== $current['profile']['fleet']) {
            $changes[] = 'Your profile fleet changed.';
        }

        if ($current['documents'] !== $saved['documents']) {
            $changes[] = 'The published payroll calendar PDF changed.';
        }

        if ($current['inputs'] !== $saved['inputs']) {
            $changes[] = 'Your audit confirmations changed.';
        }

        if (($run->payload['credit_version'] ?? null) !== PayCreditBuilder::VERSION || ($run->payload['guarantee_version'] ?? null) !== PayGuaranteeBuilder::VERSION) {
            $changes[] = 'The pay rules changed since this audit was saved ('.PayRuleCatalog::VERSION.').';
        }

        return $changes;
    }
}
