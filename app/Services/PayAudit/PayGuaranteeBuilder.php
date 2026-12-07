<?php

namespace App\Services\PayAudit;

use App\Services\CrewBids\CrewPayPeriod;

/**
 * Evaluates the Monthly Pay comparison (§5.D.1) for one contract Month, the Bid Period of §17.B:
 * the greater of the Minimum Bid Period Guarantee (§5.C), the PCH accrued in the Month and the
 * Bid Line Guarantee (§5.F, §17.E). The alternative floors are compared, never added. Each value
 * is known only when everything it depends on is known; otherwise it keeps a lower bound and
 * names what is missing. DYMBG spreads the applicable guarantee evenly over the Month's days as
 * an explanation only, never as an extra earning. Credits toward the guarantee are the Month's REG
 * and 1N7 (accrued PCH, §5.D.1.b); day-off credits (TLDOFF) are paid in addition (§5.D.2) and
 * never counted toward it.
 *
 * @phpstan-import-type Cell from PayAuditTableBuilder
 * @phpstan-import-type Total from PayAuditTableBuilder
 * @phpstan-import-type Award from PayAwardEvidence
 * @phpstan-import-type Seconds from ExactSeconds
 *
 * @phpstan-type BidMonth array{label: string, starts_on: string, ends_on: string, days: int, award: Award, guarantee: Cell, items: array<string, Cell>, daily: Cell}
 */
class PayGuaranteeBuilder
{
    public const VERSION = 'guarantee-6';

    private const MBPG_SECONDS = 64 * 3600;

    private const AVAILABILITY = 'Assumes you were available and qualified for the whole Month; proration for unavailability (§5.C.1) is not applied.';

    private const UNRECORDED_CREDITS = 'Assumes no unrecorded one-in-seven, vacation or training, or other credit that is not recorded here.';

    /**
     * @param  Award  $award
     * @param  array{REG: Total, '1N7': Total, TRNG: Total, VAC: Total, CBT: Total}  $towardTotals  The totals over every day of the Month of the columns that count toward the guarantee.
     * @param  Total  $dayOffTotal  The DOFF total over every day of the Month.
     * @param  list<string>  $sickDays  The Month's sick leave Days that count against the bank.
     * @return BidMonth
     */
    public function month(CrewPayPeriod $period, array $award, array $towardTotals, array $dayOffTotal, array $sickDays = []): array
    {
        $sick = $sickDays === [] ? null : trans_choice('{1} You recorded :count sick Day in :month.|[2,*] You recorded :count sick Days in :month.', count($sickDays), ['count' => count($sickDays), 'month' => $period->label]);
        $mbpg = $this->cell('MBPG', 'known', self::MBPG_SECONDS, null, 'Minimum Bid Period Guarantee, 64 PCH (§5.C).', $award['state'] === 'known' ? null : 'Assumes the line is not a Composite Line, whose minimum is 70 PCH.', self::AVAILABILITY,
            $sick === null ? null : $sick.' Assumes your sick leave bank covered the Days needed: sick leave pay brings Monthly Pay up to MBPG, debiting one bank Day for each Day needed (§7.C.3).');
        $awarded = match (true) {
            $award['state'] === 'known' && $award['line_type'] === 'reserve' => $this->cell('AWDBPG', 'not_applicable', null, null, 'Line '.$award['line_id'].' is a Reserve Line, which has no Bid Line value (§17.E).'),
            $award['state'] === 'known' && $sick !== null => $this->cell('AWDBPG', 'needs_evidence', null, null, 'Line '.$award['line_id'].' has a published value. '.$sick.' A Hard or Composite Line holder who used sick leave on the line\'s first Duty Day is not eligible for the Bid Line Guarantee, and sick leave never pays above MBPG (§7.C.3). Whether the line guarantee still applies is not recorded.'),
            $award['state'] === 'known' => $this->cell('AWDBPG', 'known', $award['credit_seconds'], null, 'Line '.$award['line_id'].' published value.', 'Paid only if you were available and qualified to perform line '.$award['line_id'].' (§17.E).'),
            default => $this->cell('AWDBPG', $award['state'], null, null, $award['reason']),
        };
        $floor = match ($awarded['state']) {
            'known' => $this->cell('FLOOR', 'known', $this->max(self::MBPG_SECONDS, $awarded['value'] ?? 0), null, 'The greater of MBPG and the Bid Line Guarantee.', $this->conditions($mbpg, $awarded)),
            'not_applicable' => $this->cell('FLOOR', 'known', self::MBPG_SECONDS, null, 'MBPG; a Reserve Line has no Bid Line value.', $this->conditions($mbpg)),
            default => $this->cell('FLOOR', 'needs_evidence', null, self::MBPG_SECONDS, 'At least MBPG. '.$awarded['reason']),
        };
        $days = count($period->dates());
        $regTotal = $towardTotals['REG'];
        $toward = ExactSeconds::sum(array_map(fn (array $total): int|string => $total['value'] ?? $total['known_subtotal'] ?? 0, $towardTotals));
        $incomplete = array_filter($towardTotals, fn (array $total): bool => $total['state'] !== 'known');
        $credits = match (true) {
            $incomplete === [] => $this->cell('CRTMBG', 'known', $toward, null, implode(', ', array_keys($towardTotals)).' credits for every day of '.$period->label.'.', self::UNRECORDED_CREDITS),
            $regTotal['unknown_days'] === $days => $this->cell('CRTMBG', 'unknown', null, null, (string) $regTotal['reason']),
            default => $this->cell('CRTMBG', 'needs_evidence', null, $toward, implode(', ', array_keys($towardTotals)).' credits for '.$period->label.'. '.implode(' ', array_map(fn (string $code, array $total): string => $code.': '.$total['reason'], array_keys($incomplete), $incomplete))),
        };
        $dayOff = $dayOffTotal['state'] === 'known'
            ? $this->cell('TLDOFF', 'known', $dayOffTotal['value'], null, 'Day-off credit hours for every day of '.$period->label.', paid in addition to Monthly Pay (§5.D.2).')
            : $this->cell('TLDOFF', 'needs_evidence', null, $dayOffTotal['known_subtotal'], 'Day-off credits for '.$period->label.'. '.$dayOffTotal['reason']);
        $bothKnown = $floor['state'] === 'known' && $credits['state'] === 'known';
        $lowerBound = $this->max($floor['value'] ?? $floor['known_subtotal'] ?? 0, $credits['value'] ?? $credits['known_subtotal'] ?? 0);

        return [
            'label' => $period->label,
            'starts_on' => $period->start->toDateString(),
            'ends_on' => $period->end->toDateString(),
            'days' => $days,
            'award' => $award,
            'guarantee' => $floor,
            'items' => [
                'MBPG' => $mbpg,
                'AWDBPG' => $awarded,
                'ADJBPG' => $this->cell('ADJBPG', 'unsupported', null, null, 'Removals from the line and other guarantee adjustments are not recorded.'),
                'CRTMBG' => $credits,
                'MBGBAL' => $bothKnown
                    ? $this->cell('MBGBAL', 'known', $this->max(0, $this->difference($floor['value'] ?? 0, $credits['value'] ?? 0)), null, 'Guarantee less credits toward it, never below zero. A top-up, not another guarantee.', $this->conditions($floor, $credits))
                    : $this->cell('MBGBAL', 'needs_evidence', null, null, 'Needs the guarantee and every credit in the Month.'),
                'TLDON' => $bothKnown
                    ? $this->cell('TLDON', 'known', $this->max($floor['value'] ?? 0, $credits['value'] ?? 0), null, 'The greater of the guarantee and the credits toward it (§5.D.1).', $this->conditions($floor, $credits))
                    : $this->cell('TLDON', 'needs_evidence', null, $lowerBound, 'At least the larger known value. Needs the guarantee and every credit in the Month.'),
                'ADLMBG' => match (true) {
                    $awarded['state'] === 'known' => $this->cell('ADLMBG', 'known', $this->max(0, $this->difference($awarded['value'] ?? 0, self::MBPG_SECONDS)), null, 'Bid Line Guarantee above MBPG. Already inside the guarantee; never added again.', $this->conditions($awarded)),
                    $awarded['state'] === 'not_applicable' => $this->cell('ADLMBG', 'not_applicable', null, null, 'A Reserve Line has no Bid Line value.'),
                    default => $this->cell('ADLMBG', 'needs_evidence', null, null, (string) $awarded['reason']),
                },
                'ABVMBG' => $this->cell('ABVMBG', 'unsupported', null, null, 'The Rainmaker mapping is not verified.'),
                'ABVGUAR' => $this->cell('ABVGUAR', 'unsupported', null, null, 'The Rainmaker mapping is not verified.'),
                'CDHRS' => $this->cell('CDHRS', 'unsupported', null, null, 'The Rainmaker mapping of day-off credits into CDHRS is not verified.'),
                'TLDOFF' => $dayOff,
            ],
            'daily' => $floor['state'] === 'known'
                ? $this->cell('DYMBG', 'known', ExactSeconds::store(ExactSeconds::rational($floor['value'] ?? 0)->dividedBy($days)), null, 'The '.$period->label.' guarantee spread over its '.$days.' days. Explanation only.', $floor['condition'] ?? null)
                : $this->cell('DYMBG', 'needs_evidence', null, ExactSeconds::store(ExactSeconds::rational($floor['known_subtotal'] ?? 0)->dividedBy($days)), 'At least MBPG spread over '.$days.' days. '.$floor['reason']),
        ];
    }

    /**
     * @param  Seconds  $first
     * @param  Seconds  $second
     * @return Seconds
     */
    private function max(int|string $first, int|string $second): int|string
    {
        return ExactSeconds::rational($first)->compareTo(ExactSeconds::rational($second)) >= 0 ? $first : $second;
    }

    /**
     * @param  Seconds  $from
     * @param  Seconds  $subtract
     * @return Seconds
     */
    private function difference(int|string $from, int|string $subtract): int|string
    {
        return ExactSeconds::store(ExactSeconds::rational($from)->minus(ExactSeconds::rational($subtract)));
    }

    /**
     * The conditions of the cells a value depends on, once each.
     *
     * @param  Cell  ...$cells
     */
    private function conditions(array ...$cells): ?string
    {
        $conditions = array_values(array_unique(array_filter(array_map(fn (array $cell): ?string => $cell['condition'] ?? null, $cells))));

        return $conditions === [] ? null : implode(' ', $conditions);
    }

    /**
     * @param  'known'|'unknown'|'needs_evidence'|'unsupported'|'not_applicable'  $state
     * @param  Seconds|null  $value
     * @param  Seconds|null  $knownSubtotal
     * @return Cell
     */
    private function cell(string $code, string $state, int|string|null $value, int|string|null $knownSubtotal, ?string $reason, ?string ...$conditions): array
    {
        $condition = implode(' ', array_filter($conditions));

        return [
            'code' => $code,
            'unit' => 'seconds',
            'state' => $state,
            'value' => $value,
            'known_subtotal' => $state === 'known' ? $value : $knownSubtotal,
            'missing' => in_array($state, ['needs_evidence', 'unsupported'], true) ? 1 : 0,
            'reason' => $reason,
            'condition' => $condition === '' ? null : $condition,
        ];
    }
}
