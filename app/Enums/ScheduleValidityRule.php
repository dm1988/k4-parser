<?php

namespace App\Enums;

/** Contract rules from Part I of the 2021 Kalitta Air pilot agreement. */
enum ScheduleValidityRule: string
{
    case OneInSeven = 'one_in_seven';
    case MinimumRest = 'minimum_rest';
    case PreDutyRest = 'pre_duty_rest';
    case ReserveRest = 'reserve_rest';
    case DutyLimit = 'duty_limit';
    case ReserveLimit = 'reserve_limit';

    public function label(): string
    {
        return match ($this) {
            self::OneInSeven => 'One-in-seven',
            self::MinimumRest => 'Minimum rest',
            self::PreDutyRest => 'Pre-duty rest',
            self::ReserveRest => 'Rest after reserve',
            self::DutyLimit => 'Duty limit',
            self::ReserveLimit => 'Reserve length',
        };
    }

    /** Whether the observed time must reach the limit rather than stay within it. */
    public function isMinimum(): bool
    {
        return ! in_array($this, [self::DutyLimit, self::ReserveLimit], true);
    }
}
