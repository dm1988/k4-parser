<?php

namespace App\Enums;

/**
 * How a pilot chose the audit dates: an admin-published payroll month, or a personal
 * inclusive UTC range that never changes an official period.
 */
enum PayAuditSelectionMode: string
{
    case PayrollMonth = 'payroll_month';
    case ExactDates = 'exact_dates';

    public function label(): string
    {
        return match ($this) {
            self::PayrollMonth => 'Payroll month',
            self::ExactDates => 'Exact dates',
        };
    }
}
