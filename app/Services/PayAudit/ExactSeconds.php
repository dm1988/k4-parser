<?php

namespace App\Services\PayAudit;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Exact credit durations in seconds. A weighted credit such as 50% of an odd number of seconds is
 * not a whole second, so values are stored as an integer when whole and otherwise as a reduced
 * fraction string such as "7381/2". Nothing is rounded here: rounding is a display decision.
 *
 * @phpstan-type Seconds int|non-empty-string
 */
final class ExactSeconds
{
    /**
     * @param  Seconds  $value
     */
    public static function rational(int|string $value): BigRational
    {
        return BigRational::of($value);
    }

    /**
     * @return Seconds
     */
    public static function store(BigRational $value): int|string
    {
        return $value->getDenominator()->isEqualTo(1) ? $value->getNumerator()->toInt() : $value->toString();
    }

    /**
     * @param  iterable<Seconds>  $values
     * @return Seconds
     */
    public static function sum(iterable $values): int|string
    {
        $total = BigRational::of(0);

        foreach ($values as $value) {
            $total = $total->plus(self::rational($value));
        }

        return self::store($total);
    }

    /**
     * @param  Seconds  $value
     * @param  non-empty-string  $weight  A fraction such as "1/2".
     * @return Seconds
     */
    public static function weighted(int|string $value, string $weight): int|string
    {
        return self::store(self::rational($value)->multipliedBy(BigRational::of($weight)));
    }

    /**
     * Whole seconds for display only, rounding half up.
     *
     * @param  Seconds  $value
     */
    public static function displaySeconds(int|string $value): int
    {
        return self::rational($value)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /**
     * @param  Seconds  $value
     */
    public static function isPositive(int|string $value): bool
    {
        return self::rational($value)->isPositive();
    }
}
