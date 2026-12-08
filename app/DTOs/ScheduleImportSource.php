<?php

namespace App\DTOs;

use App\Enums\ImportCompleteness;
use App\Enums\ScheduleSourceKind;
use Carbon\CarbonImmutable;

/**
 * A parsed source ready for reconciliation: its replay identity, provenance, coverage, and
 * normalized observations. Removal is only offered inside `removalScope`.
 */
final readonly class ScheduleImportSource
{
    /**
     * @param  list<ScheduleObservationData>  $observations
     * @param  list<string>  $warnings
     */
    public function __construct(
        public ScheduleSourceKind $kind,
        public string $sourceKey,
        public string $label,
        public string $parserVersion,
        public ImportCompleteness $completeness,
        public array $observations,
        public CarbonImmutable $receivedAt,
        public ScheduleRemovalScope $removalScope,
        public array $warnings = [],
        public ?string $coverageStartsOn = null,
        public ?string $coverageEndsOn = null,
        public int $failedSourceCount = 0,
        public ?int $bidPackageId = null,
        public ?int $bidAwardReportId = null,
        public ?string $sourceRevision = null,
        public ?int $extractRequestId = null,
    ) {}
}
