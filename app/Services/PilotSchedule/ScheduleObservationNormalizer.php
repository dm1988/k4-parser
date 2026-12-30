<?php

namespace App\Services\PilotSchedule;

/**
 * Deterministic normalization shared by the schedule adapters, reconciliation, and search.
 */
final class ScheduleObservationNormalizer
{
    /**
     * Minutes from an `H:MM` or `HH:MM` duration, or null when the value is not one.
     */
    public static function minutes(mixed $duration): ?int
    {
        if (! is_string($duration) || preg_match('/\A(\d{1,3}):([0-5]\d)\z/', trim($duration), $match) !== 1) {
            return null;
        }

        return ((int) $match[1] * 60) + (int) $match[2];
    }

    /**
     * Registration compared case-insensitively, ignoring spacing and hyphens.
     */
    public static function tail(mixed $tail): ?string
    {
        if (! is_string($tail)) {
            return null;
        }

        $normalized = strtoupper(preg_replace('/[\s\-]+/', '', $tail) ?? '');

        return preg_match('/\A[A-Z0-9]{2,10}\z/', $normalized) === 1 ? $normalized : null;
    }

    public static function airport(mixed $code): ?string
    {
        if (! is_string($code)) {
            return null;
        }

        $normalized = strtoupper(trim($code));

        return preg_match('/\A[A-Z]{3,4}\z/', $normalized) === 1 ? $normalized : null;
    }
}
