<?php

namespace App\Enums;

enum ReleaseStatus: string
{
    case Preliminary = 'preliminary';
    case NotMarkedPreliminary = 'not_marked_preliminary';
    case Unknown = 'unknown';

    /**
     * The status shown on a saved release. Not being marked preliminary is not evidence of
     * dispatch authorization, so no saved release is labelled Dispatched.
     */
    public function savedLabel(): string
    {
        return match ($this) {
            self::Preliminary => 'Preliminary',
            self::NotMarkedPreliminary => 'Not marked preliminary',
            self::Unknown => 'Status unknown',
        };
    }
}
