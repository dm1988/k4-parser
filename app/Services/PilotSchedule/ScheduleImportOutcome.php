<?php

namespace App\Services\PilotSchedule;

use App\Models\ScheduleImport;

final readonly class ScheduleImportOutcome
{
    public function __construct(
        public ScheduleImport $import,
        public bool $replayed,
    ) {}
}
