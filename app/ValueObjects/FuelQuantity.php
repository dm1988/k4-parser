<?php

namespace App\ValueObjects;

use InvalidArgumentException;
use JsonSerializable;

final readonly class FuelQuantity implements JsonSerializable
{
    private const KILOGRAMS_PER_POUND = 0.45359237;

    private const UNIT_ALIASES = [
        'kg' => 'kg',
        'kgs' => 'kg',
        'kilogram' => 'kg',
        'kilograms' => 'kg',
        'lb' => 'lb',
        'lbs' => 'lb',
        'pound' => 'lb',
        'pounds' => 'lb',
    ];

    public float $amount;

    public string $unit;

    public function __construct(int|float $amount, string $unit)
    {
        $normalizedUnit = strtolower(trim($unit));

        if (! is_finite((float) $amount) || $amount < 0) {
            throw new InvalidArgumentException('Fuel amount must be a finite, non-negative number.');
        }

        if (! array_key_exists($normalizedUnit, self::UNIT_ALIASES)) {
            throw new InvalidArgumentException('Fuel unit must be pounds or kilograms.');
        }

        $this->amount = (float) $amount;
        $this->unit = self::UNIT_ALIASES[$normalizedUnit];
    }

    public static function pounds(int|float $amount): self
    {
        return new self($amount, 'lb');
    }

    public static function kilograms(int|float $amount): self
    {
        return new self($amount, 'kg');
    }

    public static function fromArray(mixed $value): ?self
    {
        if (! is_array($value)) {
            return null;
        }

        $amount = $value['amount'] ?? null;
        $unit = $value['unit'] ?? null;

        if ((! is_int($amount) && ! is_float($amount)) || ! is_string($unit)) {
            return null;
        }

        try {
            return new self($amount, $unit);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Reads a pilot's fuel entry the way the offline fuel calculator does: in pounds, an entry with
     * one to three digits before the decimal is in thousands, so 85 and 85.5 mean 85,000 and 85,500 LB.
     */
    public static function fromPilotEntry(string $entry, string $unit): ?self
    {
        $entry = trim(str_replace(',', '', $entry));

        if (preg_match('/^\d+(?:\.\d+)?$/', $entry) !== 1) {
            return null;
        }

        $amount = (float) $entry;
        $isThousandsShorthand = strtolower($unit) === 'lb' && strlen(explode('.', $entry)[0]) <= 3;

        try {
            return new self($isThousandsShorthand ? $amount * 1000 : $amount, $unit);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function toPounds(): self
    {
        return $this->unit === 'lb'
            ? $this
            : new self($this->amount / self::KILOGRAMS_PER_POUND, 'lb');
    }

    public function toKilograms(): self
    {
        return $this->unit === 'kg'
            ? $this
            : new self($this->amount * self::KILOGRAMS_PER_POUND, 'kg');
    }

    public function equals(self $other, float $tolerance = 0.000001): bool
    {
        if ($tolerance < 0) {
            throw new InvalidArgumentException('Fuel comparison tolerance must not be negative.');
        }

        return abs($this->toKilograms()->amount - $other->toKilograms()->amount) <= $tolerance;
    }

    public function format(int $decimalPlaces = 0): string
    {
        if ($decimalPlaces < 0) {
            throw new InvalidArgumentException('Fuel decimal places must not be negative.');
        }

        return number_format($this->amount, $decimalPlaces).' '.strtoupper($this->unit);
    }

    /** @return array{amount: float, unit: 'kg'|'lb'} */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'unit' => $this->unit,
        ];
    }

    /** @return array{amount: float, unit: 'kg'|'lb'} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
