<?php

namespace App\DTOs;

use App\Models\ScheduleImport;

final readonly class ScheduleImportOutcome
{
    public function __construct(
        public ScheduleImport $import,
        public bool $replayed,
    ) {}
}
