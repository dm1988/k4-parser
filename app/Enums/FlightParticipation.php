<?php

namespace App\Enums;

enum FlightParticipation: string
{
    case Operating = 'operating';
    case Deadhead = 'deadhead';
    case GroundTransfer = 'ground_transfer';

    public function label(): string
    {
        return match ($this) {
            self::Operating => 'Operating',
            self::Deadhead => 'Deadhead',
            self::GroundTransfer => 'Ground transfer',
        };
    }
}
