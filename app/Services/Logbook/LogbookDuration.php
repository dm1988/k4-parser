<?php

namespace App\Services\Logbook;

/**
 * Logbook durations are whole seconds. Input accepts `H:MM` or decimal hours, where one
 * hundredth of an hour is 36 seconds; totals are summed before rounding for display.
 */
final class LogbookDuration
{
    public const INPUT_PATTERN = '/\A(?:\d{1,4}:[0-5]\d|\d{1,4}(?:\.\d{1,2})?|\.\d{1,2})\z/';

    public static function seconds(mixed $value): ?int
    {
        if (! is_string($value) || preg_match(self::INPUT_PATTERN, trim($value)) !== 1) {
            return null;
        }

        $value = trim($value);

        if (str_contains($value, ':')) {
            [$hours, $minutes] = explode(':', $value);

            return ((int) $hours * 3600) + ((int) $minutes * 60);
        }

        return (int) round((float) $value * 3600);
    }

    public static function clock(?int $seconds): string
    {
        if ($seconds === null) {
            return '';
        }

        $minutes = (int) round($seconds / 60);

        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    public static function decimal(?int $seconds): string
    {
        return $seconds === null ? '' : number_format($seconds / 3600, 2, '.', '');
    }
}
