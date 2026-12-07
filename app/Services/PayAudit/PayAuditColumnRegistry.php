<?php

namespace App\Services\PayAudit;

/**
 * Display contract for the generated daily table: code, label, unit, role and order. It says how a
 * value is shown, never whether it is owed; the rule layer decides that. Codes come from the
 * Rainmaker Crew Pay Details reference. "Live" codes were seen in the inspected report and "Guide"
 * codes only in the supplied guide. Our own basis columns use their own codes and never stand in
 * for a payable credit.
 *
 * @phpstan-type Column array{
 *     code: string,
 *     label: string,
 *     description: string,
 *     evidence: 'ours'|'live'|'guide',
 *     unit: 'seconds'|'days'|'cents'|'miles',
 *     role: 'activity_basis'|'leaf_credit'|'composed_parent'|'premium_basis'|'allocation_only'|'rollup'|'cash',
 *     group: 'basis'|'regular'|'day_off'|'other'|'per_diem'|'allocation',
 *     parent: ?string,
 *     supported: bool,
 *     note: string
 * }
 * @phpstan-type SummaryItem array{code: string, label: string, description: string, evidence: 'live'|'guide', unit: 'seconds'|'cents'}
 * @phpstan-type SummaryGroup array{key: string, label: string, deferred: bool, note: string, items: list<SummaryItem>}
 */
final class PayAuditColumnRegistry
{
    public const VERSION = 'columns-10';

    private const PER_DIEM = 'Not calculated yet. Needs per diem rates and travel intervals (checkpoint 4).';

    /**
     * Grid columns in display order.
     *
     * @return list<Column>
     */
    public static function columns(): array
    {
        return [
            self::column('SKDBLK', 'Sched block', 'Scheduled block of operating legs from your saved schedule. Not payable credit.', 'ours', 'seconds', 'activity_basis', 'basis', null, true, 'Scheduled departure to scheduled arrival, or the source block minutes.'),
            self::column('ACTBLK', 'Actual block', 'Actual OUT–IN block of included flights from your confirmed logbook. Not payable credit.', 'ours', 'seconds', 'activity_basis', 'basis', null, true, 'Confirmed IN minus OUT in UTC.'),
            self::column('REG', 'REG', 'Regular Pay Credits. Parent of BLKCR, DHD and RSRV; never added to its children.', 'live', 'seconds', 'composed_parent', 'regular', null, true, 'BLKCR + DHD + RSRV for the day; known only when all three are.'),
            self::column('BLKCR', 'BLKCR', 'Actual Flight Block credit under the applicable rules.', 'live', 'seconds', 'leaf_credit', 'regular', 'REG', true, 'Actual block × 1 on the departure day (§5.E). Conditional on the day not being a Scheduled Duty Free Day Off until you state which it was.'),
            self::column('DHD', 'DHD', 'Deadhead, Commute and Relocation credit.', 'live', 'seconds', 'leaf_credit', 'regular', 'REG', true, 'Air deadhead × 50% of scheduled (passenger carrier) or actual (non-passenger) block (§5.H.1). Surface deadhead and deadhead on a stated day off (§5.L.2) are not calculated.'),
            self::column('RSRV', 'RSRV', 'Reserve Status credit. Can be a top-up within a daily minimum.', 'live', 'seconds', 'leaf_credit', 'regular', 'REG', true, 'Top-up to 4 PCH on each Day you stated R-1, R-2 or R-3 (§5.G). Zero for R-4 (§25.D.6) or a day with evidence and no reserve. Planned reserve stays incomplete until you state what you performed.'),
            self::column('DOFF', 'DOFF', 'Day Off credits. Parent of OTBLK, OTRSRV and OTDUTY; never added to its children.', 'live', 'seconds', 'composed_parent', 'day_off', null, true, 'OTBLK + OTRSRV + OTDUTY for the day. Paid in addition to Monthly Pay (§5.D.2), never counted toward the guarantee.'),
            self::column('OTBLK', 'OTBLK', 'Actual Block credit on a Day Off.', 'guide', 'seconds', 'leaf_credit', 'day_off', 'DOFF', true, 'Actual block on a day you stated was a Scheduled Duty Free Day Off, paid × 1.5 (§5.L.1.b). The 1.5 is a pay weight; the hours are shown once.'),
            self::column('OTRSRV', 'OTRSRV', 'Reserve credits on a Day Off.', 'live', 'seconds', 'leaf_credit', 'day_off', 'DOFF', true, 'Reserve on a day you stated was a Scheduled Duty Free Day Off: 4 PCH in addition to Monthly Guarantee (§5.L.2), the supported minimum with no further assignment. Reported standby above 4 hours is named, not credited. R-4 is not calculated.'),
            self::column('OTDUTY', 'OTDUTY', 'Other non-flight Duty on a Day Off. This app\'s own column.', 'ours', 'seconds', 'leaf_credit', 'day_off', 'DOFF', true, 'Deadhead, training or another company assignment on a stated Scheduled Duty Free Day Off: the greatest of 4 PCH, the assignment\'s PCH or the hours from the report and release you recorded, in addition to Monthly Guarantee (§5.L.2). Training is paid once, reading §5.N.5\'s 4 PCH as the assignment\'s PCH. Flying on the same day off is not calculated.'),
            self::column('1N7', '1N7', 'Credits due on the fourth qualifying one-in-seven occurrence.', 'live', 'seconds', 'leaf_credit', 'other', null, true, '4 PCH for each company-assigned one-in-seven you recorded beyond three in the contract Month (§5.D.6). Counted toward the guarantee.'),
            self::column('TRNG', 'TRNG', 'Training credit. This app\'s own column: the Rainmaker training code is not verified.', 'ours', 'seconds', 'leaf_credit', 'other', null, true, '4 PCH for each Day you stated you were in Training, when fewer than 16 Days of Training are scheduled in the contract Month (§5.N.2). Counted toward the guarantee.'),
            self::column('CBT', 'CBT', 'Computer Based Training.', 'guide', 'seconds', 'leaf_credit', 'other', null, true, '4 PCH on the Day you completed all CQ CBT examinations, paid in addition to Monthly Pay (§5.N.4.a); 1 PCH for a tested special or FAA-required course, counted toward the guarantee (§5.N.4.b).'),
            self::column('VAC', 'VAC', 'Vacation and Personal Day credit. This app\'s own column: the Rainmaker vacation code is not verified.', 'ours', 'seconds', 'leaf_credit', 'other', null, true, '4 PCH for each Day you stated was vacation (§5.I, §8.B) or a Personal Day (§8.L.3). Counted toward the guarantee.'),
            self::column('PDDOM', 'PDDOM', 'Domestic Per Diem Days. Days, not hours or money.', 'guide', 'days', 'cash', 'per_diem', null, false, self::PER_DIEM),
            self::column('PDINTL', 'PDINTL', 'International Per Diem Days. Days, not hours or money.', 'live', 'days', 'cash', 'per_diem', null, false, self::PER_DIEM),
            self::column('DYMBG', 'DYMBG', 'Daily prorate of the monthly bid period guarantee. Explains the guarantee; not an extra earning.', 'live', 'seconds', 'allocation_only', 'allocation', null, true, 'The contract Month\'s guarantee (greater of MBPG and the Bid Line Guarantee) divided by its days. Explains the guarantee; the total is the share for these dates.'),
        ];
    }

    /**
     * Documented codes not shown in the grid, so the legend can list them as unsupported mappings.
     *
     * @return list<array{code: string, label: string, evidence: 'live'|'guide', note: string}>
     */
    public static function unsupportedMappings(): array
    {
        return [
            ['code' => 'INSTR', 'label' => 'REG component in company instructions', 'evidence' => 'guide', 'note' => 'Rule and unit not verified.'],
            ['code' => 'SICK', 'label' => 'Sick', 'evidence' => 'guide', 'note' => 'Not mapped. Sick leave earns no daily credit here; it protects Monthly Pay up to MBPG (§7.C.3), shown in the Bid Summary.'],
            ['code' => 'Vacation', 'label' => 'Vacation-related code', 'evidence' => 'guide', 'note' => 'Rainmaker code not verified. This app shows vacation in its own VAC column.'],
            ['code' => 'OTDHD', 'label' => 'Day-off deadhead family', 'evidence' => 'guide', 'note' => 'Definition and rate mapping not verified.'],
            ['code' => 'OTMIN', 'label' => 'Minimum day credits for work on a Day Off', 'evidence' => 'guide', 'note' => 'Top-up versus alternative not verified.'],
            ['code' => 'OTTRNG', 'label' => 'Day-off training component', 'evidence' => 'guide', 'note' => 'Mapping and overlap with training credit not verified.'],
            ['code' => 'COVTST / DRGTST', 'label' => 'Non-flight credits in instructions', 'evidence' => 'guide', 'note' => 'Definitions not verified.'],
            ['code' => 'OTPREM', 'label' => '50% premium for overtime block', 'evidence' => 'guide', 'note' => 'Premium basis; weight not verified.'],
            ['code' => 'PPOTBLK / PPOTPRM', 'label' => 'Carry-in protection worksheet codes', 'evidence' => 'guide', 'note' => 'Worksheet mapping not verified.'],
            ['code' => '200OT', 'label' => 'Premium-related bucket', 'evidence' => 'guide', 'note' => 'Whether the value is already weighted is not verified.'],
            ['code' => '6.0', 'label' => 'Premium-related bucket', 'evidence' => 'guide', 'note' => 'The code alone does not establish six hours.'],
            ['code' => 'MILES', 'label' => 'Business-vehicle mileage', 'evidence' => 'guide', 'note' => 'Distance; rate and reimbursement not calculated.'],
            ['code' => 'DYBWP', 'label' => 'Daily bi-weekly pay credit', 'evidence' => 'live', 'note' => 'Payroll allocation, deferred with biweekly settlement.'],
        ];
    }

    /**
     * Period summary groups in display order. The Bid Period Pay group is reference only.
     *
     * @return list<SummaryGroup>
     */
    public static function summaryGroups(): array
    {
        return [
            ['key' => 'bid', 'label' => 'Bid Summary', 'deferred' => false, 'note' => 'Per contract Month (§17.B). The guarantee is the greater of MBPG and the Bid Line Guarantee, compared with credits; never added together.', 'items' => [
                self::item('MBPG', 'Minimum Bid Guarantee', 'Applicable guarantee floor, conditional on eligibility and proration.', 'live'),
                self::item('AWDBPG', 'Awarded Bid Period Guarantee', 'Published award baseline.', 'live'),
                self::item('ADJBPG', 'Adjusted Bid Period Guarantee', 'Guarantee after each explained reduction or adjustment.', 'live'),
            ]],
            ['key' => 'credit', 'label' => 'Credit Summary', 'deferred' => false, 'note' => 'Per contract Month. Credits toward the guarantee are the Month\'s REG, 1N7, TRNG and VAC credits and tested CBT courses; day-off credits are paid in addition.', 'items' => [
                self::item('CRTMBG', 'Credits towards bid period guarantee', 'Sum of eligible contributors only.', 'live'),
                self::item('MBGBAL', 'Balance of guarantee less credits towards it', 'Guarantee top-up, not another full guarantee.', 'live'),
                self::item('TLDON', 'Bid Period Total of Day On credits', 'Selected base with guarantee interaction explained.', 'live'),
                self::item('ADLMBG', 'Additional MBG due for AWDMBG', 'Decomposition; never added again when already in the base.', 'live'),
                self::item('ABVMBG', 'Actual credits above awarded guarantee', 'Kept distinct from ABVGUAR until the mapping is verified.', 'guide'),
                self::item('ABVGUAR', 'Above Guarantee', 'Contributing components traced.', 'guide'),
                self::item('CDHRS', 'Total Credit hours due for bid period', 'Composition reported explicitly.', 'live'),
            ]],
            ['key' => 'day_off', 'label' => 'Day OFF / Premium Summary', 'deferred' => false, 'note' => 'Per contract Month. Day-off credit hours are paid in addition to Monthly Pay; the overtime codes are not mapped yet.', 'items' => [
                self::item('TLDOFF', 'Bid Period Total of Day off credits', 'Rollup of eligible daily components, not an extra addition.', 'live'),
                self::item('TDOTPREM', 'Total overtime credits (also spelled TLOTPREM)', 'Used only with a verified mapping.', 'guide'),
                self::item('TL200OT', '200% overtime credits', 'Weight and inclusion not verified.', 'guide'),
            ]],
            ['key' => 'other', 'label' => 'Other Credits / Earnings', 'deferred' => false, 'note' => 'Needs per diem rates and travel intervals (checkpoint 4).', 'items' => [
                self::item('PDTTL', 'Total Per Diem in Money', 'USD, separate from credit totals.', 'live', 'cents'),
            ]],
            ['key' => 'bid_period_pay', 'label' => 'Bid Period Pay Summary', 'deferred' => true, 'note' => 'Rainmaker payment-allocation fields. Not calculated: deferred with biweekly settlement.', 'items' => [
                self::item('BPBWP', 'Bid period Bi-weekly pay', 'Payment allocation.', 'live'),
                self::item('ADJBWP', 'Biweekly pay less BPADJ', 'Payment allocation.', 'live'),
                self::item('BPBWD', 'Difference between biweekly pay and adjusted guarantee', 'A negative source value is not automatically lost pay.', 'live'),
            ]],
        ];
    }

    /**
     * @param  'ours'|'live'|'guide'  $evidence
     * @param  'seconds'|'days'|'cents'|'miles'  $unit
     * @param  'activity_basis'|'leaf_credit'|'composed_parent'|'premium_basis'|'allocation_only'|'rollup'|'cash'  $role
     * @param  'basis'|'regular'|'day_off'|'other'|'per_diem'|'allocation'  $group
     * @return Column
     */
    private static function column(string $code, string $label, string $description, string $evidence, string $unit, string $role, string $group, ?string $parent, bool $supported, string $note): array
    {
        return ['code' => $code, 'label' => $label, 'description' => $description, 'evidence' => $evidence, 'unit' => $unit, 'role' => $role, 'group' => $group, 'parent' => $parent, 'supported' => $supported, 'note' => $note];
    }

    /**
     * @param  'live'|'guide'  $evidence
     * @param  'seconds'|'cents'  $unit
     * @return SummaryItem
     */
    private static function item(string $code, string $label, string $description, string $evidence, string $unit = 'seconds'): array
    {
        return ['code' => $code, 'label' => $label, 'description' => $description, 'evidence' => $evidence, 'unit' => $unit];
    }
}
