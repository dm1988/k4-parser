<?php

namespace App\Services\PayAudit;

/**
 * The versioned pay rules the audit knows about, each tied to the clause it comes from. Only an
 * enabled rule produces a credit; every other rule is listed with the reason it is not used yet,
 * so its column stays visibly incomplete instead of receiving a guessed value.
 *
 * Status meanings: verified (clause read and its inputs are recorded), conditional (clause read,
 * but its result depends on a fact that is not recorded yet), needs_evidence (clause read, but the
 * triggering facts are not captured), needs_contract (a referenced clause still needs full review)
 * and unsupported (not in scope).
 *
 * Citations use the supplied 2021 CKS CBA, Part I. Printed page plus 12 gives the PDF page.
 *
 * @phpstan-type Rule array{
 *     id: string,
 *     title: string,
 *     status: 'verified'|'conditional'|'needs_evidence'|'needs_contract'|'unsupported',
 *     enabled: bool,
 *     section: string,
 *     printed_pages: string,
 *     pdf_pages: string,
 *     columns: list<string>,
 *     formula: string,
 *     attribution: string,
 *     evidence: string,
 *     note: string
 * }
 */
final class PayRuleCatalog
{
    public const VERSION = 'cba-2021-rules-1';

    public const SOURCE = [
        'agreement' => 'Kalitta Air pilots CBA, 2021 edition, Part I',
        'file' => '2021_CKS CBA_Final.pdf',
        'sha256' => '4245e577f9be8dff756d10fe40192ef6be4f78631905be275f50d38b49228d24',
        'effective' => 'Owner-supplied current edition. Amendments, LOAs and interpretations after it are not recorded.',
    ];

    public const FLIGHT = 'CBA21-5E-FLIGHT';

    public const AIR_DEADHEAD = 'CBA21-5H1-AIR-DEADHEAD';

    public const SURFACE_DEADHEAD = 'CBA21-5H2-SURFACE-DEADHEAD';

    public const RESERVE = 'CBA21-5G-RESERVE';

    /**
     * @return list<Rule>
     */
    public static function rules(): array
    {
        return [
            self::rule(self::FLIGHT, 'Flight Pay', 'verified', true, '§5.E', '26', '38', ['BLKCR'],
                'One PCH per hour of Actual Block Time (Block to Block, §2), in exact seconds.',
                'The segment\'s departure Day, 0000Z to 2359Z (§2 "Day").',
                'An included confirmed logbook flight with OUT and IN, or a reported total you confirmed as actual block.',
                'Flying on a Scheduled Duty Free Day Off is paid under §5.L.1 instead. Day-off status is not recorded yet, so a BLKCR value assumes the day was not a day off.'),
            self::rule(self::AIR_DEADHEAD, 'Deadhead by air', 'verified', true, '§5.H.1', '26–27', '38–39', ['DHD'],
                '50% of scheduled block on a passenger carrier, or 50% of actual block on a non-passenger carrier, segment by segment.',
                'The segment\'s departure Day: actual OUT when logged, otherwise scheduled departure. §5.H does not name the day; this is the app\'s convention.',
                'A deadhead leg in your saved schedule, your confirmation of its carrier category, and its scheduled times (passenger) or a confirmed logbook entry with OUT and IN (non-passenger).',
                'Carrier category is never inferred from a carrier code, a blank tail or the equipment.'),
            self::rule(self::SURFACE_DEADHEAD, 'Deadhead by surface', 'needs_contract', false, '§5.H.2', '27', '39', ['DHD'],
                '50% of actual drive time when not local in nature, unless §19.G.4 applies.',
                'Not set.',
                'Locality, actual drive time and the §19.G.4 exceptions.',
                '§19.G.4 has not been reviewed, and drive times are not recorded.'),
            self::rule(self::RESERVE, 'Reserve (R1, R2, R3)', 'needs_evidence', false, '§5.G', '26', '38', ['RSRV'],
                'The greater of 4 PCH or the actual PCH performed for each Day of performed reserve.',
                'Each Day of performed reserve.',
                'Evidence that R1, R2 or R3 was performed that Day, and the Day\'s other credits.',
                'A planned reserve day is not evidence that reserve was performed. Performed reserve is not recorded yet. R4 needs its own rule.'),
            self::rule('CBA21-5C-MBPG', 'Minimum Bid Period Guarantee', 'conditional', false, '§5.C', '25', '37', ['MBPG'],
                '64 PCH, or 70 PCH for a Composite Line, pro-rated for unavailability.',
                'The contract Month (§2 "Month").',
                'Line type, availability for the whole Month and qualification.',
                'Guarantees are compared per contract Month, not per payroll month. Not built yet.'),
            self::rule('CBA21-5D1-MONTHLY-PAY', 'Monthly Pay', 'conditional', false, '§5.D.1', '25', '37', ['CRTMBG', 'MBGBAL', 'TLDON', 'CDHRS'],
                'Hourly rate times the greatest of MBPG, accrued PCH in the Month, or Bid Line Guarantee. Alternative floors are never added together.',
                'The contract Month (§2 "Month"). January is the 1st–30th, February is January 31st–March 1st and March is the 2nd–31st.',
                'Every eligible credit in the Month, the award and line guarantee, and the dated rates.',
                'Not built yet.'),
            self::rule('CBA21-5F-LINE-GUARANTEE', 'Bid Line Guarantee', 'needs_contract', false, '§5.F', '26', '38', ['AWDBPG'],
                'The PCH value the Company assigns to the awarded Bid Line.',
                'The contract Month of the award.',
                'The bid award, the line\'s published credit and eligibility to bid.',
                'Eligibility under §17.F.1 has not been reviewed.'),
            self::rule('CBA21-5D6-ONE-IN-SEVEN', 'One-in-seven', 'needs_evidence', false, '§5.D.6', '26', '38', ['1N7'],
                '4 PCH for each company-assigned one-in-seven beyond three unpaid in a Bid Month.',
                'The Bid Month.',
                'Which one-in-sevens were company assigned and unpaid.',
                'One-in-seven labels on a roster are not evidence of qualifying occurrences.'),
            self::rule('CBA21-5L1-OPEN-TIME-SDFDO', 'Open Time on a day off', 'needs_contract', false, '§5.D.2, §5.L.1', '25–27', '37–39', ['OTBLK'],
                'Hours flown times 1.5, paid above MBPG.',
                'The Scheduled Duty Free Day Off.',
                'That the Day was a Scheduled Duty Free Day Off and the flying was an Open Time award.',
                '§17.M has not been reviewed, and day-off status is not recorded yet.'),
            self::rule('CBA21-5L2-NONFLIGHT-SDFDO', 'Non-flight duty on a day off', 'needs_contract', false, '§5.L.2', '28', '40', ['OTRSRV'],
                'The greatest of 4 PCH, the assignment\'s PCH or actual duty hours, above Monthly Guarantee.',
                'The Scheduled Duty Free Day Off.',
                'Day-off status and the assignment and its duty hours.',
                'Alternative minimums are never added together. Not built yet.'),
            self::rule('CBA21-5I-VACATION', 'Vacation', 'needs_evidence', false, '§5.I', '27', '39', [],
                '4 PCH for each Day of Vacation.',
                'Each Day of Vacation.',
                'Vacation days from the company record.',
                'Vacation days are not recorded yet. The bank debit is separate.'),
            self::rule('CBA21-5J-SICK', 'Sick leave', 'needs_contract', false, '§5.J', '27', '39', [],
                'Sick bank debited under §7.C.3.',
                'Not set.',
                'Sick days and the §7.C.3 terms.',
                '§7.C.3 has not been reviewed. A bank debit is not pay.'),
            self::rule('CBA21-5K-TAXI', 'Taxi', 'needs_evidence', false, '§5.K', '27', '39', [],
                'A taxi-only report earns actual repositioning block with a 1 PCH minimum. A reposition within a duty period earns block to block.',
                'The repositioning Day.',
                'That a report was for repositioning only.',
                'A taxi-only report cannot be told apart from a flight yet, so taxi flights count under §5.E without the minimum.'),
            self::rule('CBA21-5M-TRANSITION', 'Bid Period transitions', 'needs_contract', false, '§5.M', '28', '40', [],
                'PCH for a duty that starts in one Bid Period and is scheduled into the next is paid in the new Bid Period.',
                'The Month of the last duty assignment.',
                'Complete duty boundaries on both sides of the transition.',
                'Related §17.K terms have not been reviewed. Transitioning trips are flagged on their flights.'),
            self::rule('CBA21-5N-TRAINING', 'Training and CBT', 'needs_evidence', false, '§5.N.2–5', '28–29', '40–41', [],
                '4 PCH per training Day under 16 days; Monthly Guarantee at 16 or more; CBT 4 PCH or 1 PCH above MBPG; 4 PCH for training on a day off.',
                'Each training Day, or the Month.',
                'Scheduled training days and completed CBT courses.',
                'Training days and CBT completions are not recorded yet.'),
            self::rule('CBA21-5D4-HOSTILE', 'Hostile area', 'needs_contract', false, '§5.D.4–5', '26', '38', [],
                '4 hours at 150% for a Hostile Area Assignment; 4 PCH above MBPG for each layover day in a Hostile Area.',
                'The assignment or layover Day.',
                'A dated Hostile Area designation.',
                '§24.B has not been reviewed.'),
            self::rule('CBA21-5O-MAINTENANCE', 'Maintenance pay', 'needs_evidence', false, '§5.O', '29', '41', [],
                '$25 per hour or fraction, in addition to other pay.',
                'The Day of the maintenance.',
                'Maintenance hours performed.',
                'Money rules arrive with the gross bridge (checkpoint 4).'),
            self::rule('CBA21-5Q-OVERRIDES', 'Check Airman and simulator overrides', 'needs_evidence', false, '§5.Q', '29', '41', [],
                'At least $15 per hour on hours flown or credited (Check Airman), or per simulator hour including brief and debrief.',
                'The credited hours.',
                'Appointment dates and simulator hours.',
                'Money rules arrive with the gross bridge (checkpoint 4).'),
            self::rule('CBA21-5R-DRUG-TEST', 'Random drug or alcohol test', 'needs_evidence', false, '§5.R', '29', '41', [],
                '1 hour of pay above MBPG.',
                'The Day of the test.',
                'The test date.',
                'Tests are not recorded yet.'),
            self::rule('CBA21-6-PER-DIEM', 'Per diem', 'needs_contract', false, '§6', '33–40', '45–52', ['PDDOM', 'PDINTL'],
                'Per diem by qualifying time away, geography and dated rates.',
                'The travel timeline.',
                'The complete duty and travel timeline and the applicable rates.',
                '§6 has not been fully reviewed. Arrives with checkpoint 4.'),
        ];
    }

    /**
     * @return Rule
     */
    public static function find(string $id): array
    {
        foreach (self::rules() as $rule) {
            if ($rule['id'] === $id) {
                return $rule;
            }
        }

        throw new \InvalidArgumentException('Unknown pay rule '.$id.'.');
    }

    /**
     * @param  'verified'|'conditional'|'needs_evidence'|'needs_contract'|'unsupported'  $status
     * @param  list<string>  $columns
     * @return Rule
     */
    private static function rule(string $id, string $title, string $status, bool $enabled, string $section, string $printedPages, string $pdfPages, array $columns, string $formula, string $attribution, string $evidence, string $note): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'status' => $status,
            'enabled' => $enabled,
            'section' => $section,
            'printed_pages' => $printedPages,
            'pdf_pages' => $pdfPages,
            'columns' => $columns,
            'formula' => $formula,
            'attribution' => $attribution,
            'evidence' => $evidence,
            'note' => $note,
        ];
    }
}
