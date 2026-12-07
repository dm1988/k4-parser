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
    public const VERSION = 'cba-2021-rules-10';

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

    public const VACATION = 'CBA21-5I-VACATION';

    public const TRAINING = 'CBA21-5N-TRAINING';

    public const SICK = 'CBA21-5J-SICK';

    public const CBT = 'CBA21-5N4-CBT';

    public const MBPG = 'CBA21-5C-MBPG';

    public const MONTHLY_PAY = 'CBA21-5D1-MONTHLY-PAY';

    public const LINE_GUARANTEE = 'CBA21-5F-LINE-GUARANTEE';

    public const ONE_IN_SEVEN = 'CBA21-5D6-ONE-IN-SEVEN';

    public const OPEN_TIME_SDFDO = 'CBA21-5L1-OPEN-TIME-SDFDO';

    public const NONFLIGHT_SDFDO = 'CBA21-5L2-NONFLIGHT-SDFDO';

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
                'Flying on a Scheduled Duty Free Day Off is paid under §5.L.1 instead. Without your day-off statement, a BLKCR value assumes the day was not a day off.'),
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
            self::rule(self::RESERVE, 'Reserve (R-1, R-2, R-3)', 'verified', true, '§5.G, §25.D.6', '26, 188', '38, 200', ['RSRV'],
                'For each Day you performed R-1, R-2 or R-3, for any length of time: the greater of 4 PCH or the actual PCH performed that Day. RSRV is the top-up above the Day\'s flight and deadhead credit, so the minimum is never added on top. R-4 earns no reserve pay credit (§25.D.6).',
                'Each UTC Day of performed reserve (§2 "Day").',
                'Your statement that you performed reserve that Day and which type, with its source, and the Day\'s flight and deadhead credit.',
                'A planned reserve in your saved schedule is not evidence that it was performed. Reserve on a stated day off is paid under §5.L.2 instead.'),
            self::rule(self::MBPG, 'Minimum Bid Period Guarantee', 'conditional', true, '§5.C', '25', '37', ['MBPG'],
                '64 PCH, or 70 PCH for a Composite Line, pro-rated for unavailability.',
                'The contract Month, which is the Bid Period (§2 "Month", §17.B).',
                'Line type from your bid award, and availability and qualification for the whole Month.',
                'Proration for unavailability is not applied yet, so MBPG assumes the whole Month. Without an award it assumes the line is not a Composite Line.'),
            self::rule(self::MONTHLY_PAY, 'Monthly Pay comparison', 'conditional', true, '§5.D.1, §17.B', '25, 116', '37, 128', ['TLDON', 'MBGBAL', 'ADLMBG', 'DYMBG'],
                'The greatest of MBPG, PCH accrued in the Month and the Bid Line Guarantee. Alternative floors are compared, never added together.',
                'The contract Month. January is the 1st–30th, February is January 31st–March 1st and March is the 2nd–31st (§2 "Month").',
                'Every credit toward the guarantee on every day of the Month, and the guarantee.',
                'Accrued PCH is the Month\'s REG, 1N7, TRNG and VAC credits and tested CBT courses (§5.N.4.b); other credits are not recorded yet. DYMBG spreads the guarantee over the Month\'s days as an explanation only.'),
            self::rule(self::LINE_GUARANTEE, 'Bid Line Guarantee', 'conditional', true, '§5.F, §17.E', '26, 119', '38, 131', ['AWDBPG'],
                'The published value of the awarded Bid Line. Reserve Lines have none.',
                'The contract Month of the award.',
                'Your bid award in K4 Bids (employee number, profile fleet and the published package), and that you were available and qualified to perform the line.',
                'The value is the package\'s published line credit. Removal from the line and other adjustments are not recorded.'),
            self::rule(self::ONE_IN_SEVEN, 'One-in-seven', 'verified', true, '§5.D.6, §18.G.3', '26, 137', '38, 149', ['1N7'],
                'No more than three unpaid one-in-sevens per Bid Month; 4 PCH for each additional company-assigned one-in-seven, counted toward Monthly Pay as accrued PCH (§5.D.1.b).',
                'The Day of the fourth and each later one-in-seven in the contract Month, in date order.',
                'Your statement that the company assigned the one-in-seven, with its source.',
                'One-in-seven labels on a roster are not evidence of qualifying occurrences. Only the one-in-sevens you record are counted.'),
            self::rule(self::OPEN_TIME_SDFDO, 'Open Time on a day off', 'verified', true, '§5.D.2, §5.L.1, §17.M', '25–27, 126–127', '37–39, 138–139', ['OTBLK'],
                'Hours flown paid × 1.5, in addition to Monthly Pay (§5.D.2) and above MBPG. Shown once as OTBLK credit hours with a 1.5 pay weight, never also as BLKCR.',
                'The departure Day, when you stated that Day was a Scheduled Duty Free Day Off.',
                'Your statement that the Day was a Scheduled Duty Free Day Off, with its source. Flight Duty on a day off can only be an Open Time award (§5.L.1.a).',
                'A blank day on a bid line or roster is not day-off evidence: day trades and line changes move days off.'),
            self::rule(self::NONFLIGHT_SDFDO, 'Non-flight duty on a day off', 'conditional', true, '§5.L.2, §18.B, §25.A–C, §5.N.5', '28–29, 131–132, 183–185', '40–41, 143–144, 195–197', ['OTRSRV', 'OTDUTY'],
                'The greatest of 4 PCH, the assignment\'s PCH (4 for reserve or Training, the deadhead\'s §5.H credit) or the actual hours of Duty from report to release (§18.B), paid in addition to Monthly Guarantee. One amount for the Day: the alternatives are never added together.',
                'The Scheduled Duty Free Day Off. Duty that runs past 0000Z is counted on the Day you recorded it.',
                'Your day-off statement, the reserve, deadhead or training on the Day, and your record of when you reported and were released (UTC).',
                'Performed R-1 to R-3 with no further assignment pays 4 PCH, the supported minimum: the clause does not require pay for every reserve hour, so reported standby above it is named, not credited. A deadhead or Training the same Day is a further assignment, and its Duty hours count. Training is paid once, reading §5.N.5\'s 4 PCH as the assignment\'s PCH; that reading is provisional and a condition. Deadhead needs the record. Flying the same Day (§5.L.1) and R-4 on a day off are not calculated. Deadhead on a day off adds nothing to DHD.'),
            self::rule(self::VACATION, 'Vacation and Personal Days', 'verified', true, '§5.I, §8.B–C, §8.L.3, §8.M.1', '27, 47–48, 54', '39, 59–60, 66', ['VAC'],
                '4 PCH (four hours of Flight Pay) for each Day of vacation, and 4 PCH for each Personal Day, counted toward Monthly Pay as accrued PCH (§5.D.1.b).',
                'Each vacation Day, 0000Z to 2359Z (§8.M.1).',
                'Your statement that the Day was a vacation Day or a Personal Day, with its source.',
                'No duty is required on vacation (§8.C.1), so a Day that also has duty is not credited until you resolve it. A vacation Day on a Scheduled Duty Free Day Off is not deducted from the bank (§8.C.2) and is not calculated. The vacation bank debit and pay in lieu of vacation (§8.K) are separate. §8.B keeps pay at no less than MBPG in a Bid Period with vacation, if you were available for your other scheduled Duty Days.'),
            self::rule(self::SICK, 'Sick leave', 'conditional', true, '§5.J, §7.C.3, §7.C.5, §7.G', '27, 42–43, 45', '39, 54–55, 57', ['MBPG', 'AWDBPG'],
                'Sick leave earns no daily credit. Sick leave pay brings Monthly Pay up to MBPG at the end of the Bid Period and never above it, debiting the sick leave bank one Day for each Day needed (§7.C.3). A Hard or Composite Line holder who uses sick leave on the line\'s first Duty Day is not eligible for the Bid Line Guarantee.',
                'The contract Month of the sick Days.',
                'Your statement of each sick Day, with its source.',
                'The sick leave bank, its debit and the value of a bank Day are not recorded, so MBPG assumes the bank covered the Days needed. The line\'s first Duty Day is not recorded, so a Hard or Composite Line\'s guarantee is left open in a Month with sick leave. Sick Days on a stated day off are not charged (§7.C.5), and a vacation Day takes precedence (§7.G).'),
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
            self::rule(self::TRAINING, 'Training', 'conditional', true, '§5.N.2–3, §5.N.5', '28–29', '40–41', ['TRNG'],
                '4 PCH for every Day in Training when fewer than 16 Days of Training are scheduled in the Bid Month, counted toward Monthly Pay as accrued PCH (§5.D.1.b). At 16 or more, Monthly Guarantee instead (§5.N.3).',
                'Each Day in Training; the 16-Day count is per contract Month.',
                'Your statement that you were in Training that Day, with its source.',
                'The count uses the Days you recorded, which may be fewer than were scheduled, so the daily credit assumes fewer than 16 were scheduled. Months with 16 or more are not calculated: which Monthly Guarantee applies is not settled. Training on a stated day off (§5.N.5 and §5.L.2) is not calculated, and a Day that also has flying, reserve or vacation is not credited until you resolve it. New-hire training (§5.A) is not included.'),
            self::rule(self::CBT, 'Computer Based Training', 'conditional', true, '§5.N.4', '28–29', '40–41', ['CBT'],
                '4 PCH above MBPG after completing all of the CQ Computer Based Training examinations (§5.N.4.a), paid in addition to Monthly Pay. 1 PCH for a special or FAA-required course assigned as CBT that requires a test (§5.N.4.b), counted toward Monthly Pay.',
                'The Day you completed it.',
                'Your statement of the CBT you completed that Day and its type, with its source.',
                '"Above MBPG" is read as paid in addition to Monthly Pay, as for Open Time on a day off. One completion per Day is recorded. Whether CBT on a day off is also Training on a day off (§5.N.5) is not settled.'),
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
