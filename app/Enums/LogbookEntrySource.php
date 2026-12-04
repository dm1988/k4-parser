<?php

namespace App\Enums;

enum LogbookEntrySource: string
{
    case Manual = 'manual';
    case Schedule = 'schedule';
    case LogTenImport = 'logten_import';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Entered manually',
            self::Schedule => 'Logged from schedule',
            self::LogTenImport => 'Imported from LogTen Pro',
        };
    }
}
