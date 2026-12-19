<?php

namespace App\ValueObjects;

final readonly class CrewBidLineId
{
    public static function lineNumberFromId(string $id): ?int
    {
        return preg_match('/\A[FQR]([1-9]\d{0,3})\z/', $id, $match) === 1 ? (int) $match[1] : null;
    }
}
