<?php

namespace App\Services\Schedule;

use App\Enums\DutyEventType;

class DutyTypeResolver
{
    /**
     * FDR 1 (Flight Duty Reserve, one-hour call-out) is an R1 assignment, not a flight.
     */
    public function resolve(string $text): DutyEventType
    {
        if (preg_match('/\bFDR\s*1\b/i', $text) === 1) {
            return DutyEventType::ReserveR1;
        }

        if (preg_match('/\b(R1|R2|R4)\b/i', $text, $matches) === 1) {
            return DutyEventType::fromValue($matches[1]) ?? DutyEventType::GeneralDuty;
        }

        if (preg_match('/\b(?:SIM|SIMULATOR|RECURRING|RECURRENT|GROUND|CLASS|TRNG|TRAINING)\b/i', $text) === 1) {
            return DutyEventType::Training;
        }

        if (preg_match('/\b(?:DH|DEADHEAD)\b/i', $text) === 1) {
            return DutyEventType::Deadhead;
        }

        if (preg_match('/\b(?:Flight Duty|Flight Info|Duty LT)\b/i', $text) === 1) {
            return DutyEventType::FlightDuty;
        }

        return DutyEventType::GeneralDuty;
    }
}
