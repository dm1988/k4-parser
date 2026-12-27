<?php

namespace App\Enums;

enum WaypointKind: string
{
    case Fix = 'fix';
    case Fir = 'fir';
    case Toc = 'toc';
    case Tod = 'tod';
    case EtopsEntry = 'etops_entry';
    case EtopsExit = 'etops_exit';

    public static function fromIdentifier(string $identifier, mixed $kind = null): self
    {
        return match ($identifier) {
            'TOC' => self::Toc,
            'TOD' => self::Tod,
            'EENT' => self::EtopsEntry,
            'EEXP' => self::EtopsExit,
            default => self::tryFrom(is_string($kind) ? $kind : '') ?? self::Fix,
        };
    }

    public function isEtopsBoundary(): bool
    {
        return in_array($this, [self::EtopsEntry, self::EtopsExit], true);
    }

    /**
     * The name shown in place of the release's code, or null when the waypoint keeps its own label.
     */
    public function label(): ?string
    {
        return match ($this) {
            self::EtopsEntry => 'ETOPS entry',
            self::EtopsExit => 'ETOPS exit',
            default => null,
        };
    }
}
