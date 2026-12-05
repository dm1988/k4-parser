<?php

namespace App\Enums;

/**
 * The employer and agreement a pay calculation belongs to. Logbook history can include other
 * employers, so every pay audit names its context explicitly.
 */
enum CompensationContext: string
{
    case Kalitta = 'kalitta';

    public function label(): string
    {
        return match ($this) {
            self::Kalitta => 'Kalitta Air pilots',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
