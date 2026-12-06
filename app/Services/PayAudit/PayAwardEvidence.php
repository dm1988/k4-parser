<?php

namespace App\Services\PayAudit;

use App\Models\BidAwardReport;
use App\Models\User;
use App\Services\CrewBids\AwardedBidSchedule;
use Illuminate\Support\Facades\Gate;

/**
 * Finds the pilot's own bid award for one contract Month and the published value of the awarded
 * line, the Bid Line Guarantee (§5.F, §17.E). It reads only published packages the pilot can open
 * in K4 Bids, the pilot's profile fleet and their saved employee number. A missing or ambiguous
 * award is reported with its reason; nothing is guessed.
 *
 * @phpstan-type Award array{
 *     state: 'known'|'needs_evidence'|'unsupported',
 *     reason: ?string,
 *     report_id: ?int,
 *     package_id: ?int,
 *     line_id: ?string,
 *     line_type: 'hard'|'reserve'|null,
 *     credit_seconds: ?int
 * }
 */
class PayAwardEvidence
{
    public function __construct(private AwardedBidSchedule $awards) {}

    /**
     * @return Award
     */
    public function forMonth(User $user, string $label): array
    {
        if (! Gate::forUser($user)->allows('use-crew-bids')) {
            return $this->missing('unsupported', 'Your bid award is read from K4 Bids, which this account cannot open.');
        }

        $fleet = $user->fleet?->code;
        $employee = $user->crew_bid_employee_number;

        if ($fleet === null) {
            return $this->missing('needs_evidence', 'Set your fleet in your profile so the '.$label.' bid award can be found.');
        }

        if ($employee === null || $employee === '') {
            return $this->missing('needs_evidence', 'Save your employee number in K4 Bids so your '.$label.' bid award can be found.');
        }

        $report = BidAwardReport::query()
            ->where('period', $label)
            ->where('fleet', $fleet)
            ->with('package')
            ->orderByDesc('id')
            ->get()
            ->first(fn (BidAwardReport $report): bool => $report->package !== null && $report->package->period === $label && $this->awards->packageIsAvailableTo($report->package, $user));

        if ($report === null || $report->package === null) {
            return $this->missing('needs_evidence', 'No published '.$fleet.' bid award for '.$label.' has been imported.');
        }

        $mine = $report->awards[$employee] ?? null;

        if (! is_array($mine) || ! isset($mine['line'])) {
            return $this->missing('needs_evidence', 'Your employee number is not in the '.$label.' bid award.', $report);
        }

        $matches = $this->awards->awardedLines($report->package, (string) $mine['line']);

        if (count($matches) !== 1) {
            return $this->missing('needs_evidence', 'Awarded line '.$mine['line'].' cannot be matched to one line in the '.$label.' package.', $report);
        }

        $line = reset($matches);
        $type = match ($line['type'] ?? null) {
            'flying' => 'hard',
            'reserve' => 'reserve',
            default => null,
        };

        if ($type === null) {
            return $this->missing('needs_evidence', 'Line '.$line['id'].' is not a recognized hard or reserve line. Composite and CQ Training Lines are not read yet.', $report, $line['id']);
        }

        if ($type === 'hard' && (! is_int($line['source_credit'] ?? null) || $line['source_credit'] < 0)) {
            return $this->missing('needs_evidence', 'The '.$label.' package has no published credit for line '.$line['id'].'.', $report, $line['id']);
        }

        return [
            'state' => 'known',
            'reason' => null,
            'report_id' => $report->id,
            'package_id' => $report->package->id,
            'line_id' => $line['id'],
            'line_type' => $type,
            'credit_seconds' => $type === 'hard' ? $line['source_credit'] * 60 : null,
        ];
    }

    /**
     * @param  'needs_evidence'|'unsupported'  $state
     * @return Award
     */
    private function missing(string $state, string $reason, ?BidAwardReport $report = null, ?string $lineId = null): array
    {
        return [
            'state' => $state,
            'reason' => $reason,
            'report_id' => $report?->id,
            'package_id' => $report?->bid_package_id,
            'line_id' => $lineId,
            'line_type' => null,
            'credit_seconds' => null,
        ];
    }
}
