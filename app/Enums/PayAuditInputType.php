<?php

namespace App\Enums;

/**
 * Facts a pilot asserts inside the audit. Assertions never edit the logbook; a correction to a
 * flight fact goes through a logbook amendment instead.
 */
enum PayAuditInputType: string
{
    /** Whether a confirmed flight belongs to the audit's compensation context. */
    case Inclusion = 'inclusion';

    /** That a revision's reported total is its actual payable block, when OUT/IN are missing. */
    case BlockBasis = 'block_basis';

    /** Whether a deadhead segment was on a passenger or a non-passenger carrier (CBA §5.H.1). */
    case DeadheadCarrier = 'deadhead_carrier';

    /** Whether a UTC Day was a Scheduled Duty Free Day Off (CBA §2, §5.D.2, §5.L). */
    case DayStatus = 'day_status';

    /** Whether a UTC Day was a company-assigned, unpaid one-in-seven (CBA §5.D.6, §18.G.3). */
    case OneInSeven = 'one_in_seven';

    /** Which reserve, if any, the pilot performed on a UTC Day (CBA §5.G, §25). */
    case ReserveStatus = 'reserve_status';

    /** Whether a UTC Day was a vacation Day or a Personal Day (CBA §5.I, §8.B, §8.L). */
    case VacationStatus = 'vacation_status';

    /** Whether the pilot was in Training on a UTC Day (CBA §5.N). */
    case TrainingStatus = 'training_status';

    /** Whether the pilot was on sick leave on a UTC Day (CBA §5.J, §7.C). */
    case SickStatus = 'sick_status';

    /** Which Computer Based Training, if any, the pilot completed on a UTC Day (CBA §5.N.4). */
    case CbtStatus = 'cbt_status';

    /** When the pilot reported and was released on a Scheduled Duty Free Day Off, or that they did not report (CBA §5.L.2). */
    case DayOffDuty = 'day_off_duty';

    /** @return list<string> */
    public function values(): array
    {
        return match ($this) {
            self::Inclusion => ['include', 'exclude'],
            self::BlockBasis => ['reported_total'],
            self::DeadheadCarrier => ['passenger', 'non_passenger'],
            self::DayStatus => ['day_off', 'work_day'],
            self::OneInSeven => ['assigned', 'not_assigned'],
            self::ReserveStatus => ['r1', 'r2', 'r3', 'r4', 'none'],
            self::VacationStatus => ['vacation', 'personal_day', 'none'],
            self::TrainingStatus => ['training', 'none'],
            self::SickStatus => ['sick', 'none'],
            self::CbtStatus => ['cq_complete', 'special_test', 'none'],
            self::DayOffDuty => ['reported', 'not_reported'],
        };
    }
}
