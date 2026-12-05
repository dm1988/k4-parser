<?php

namespace App\Services\PayAudit;

use App\Enums\CompensationContext;
use App\Enums\PayAuditSelectionMode;
use App\Models\CompensationPeriodRevision;
use Carbon\CarbonImmutable;

/**
 * A validated audit selection: the inclusive UTC dates, how they were chosen, and the actuals
 * cutoff. A payroll month carries the exact published revision it resolved to.
 */
final readonly class PayAuditSelection
{
    public function __construct(
        public CompensationContext $context,
        public PayAuditSelectionMode $mode,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        public CarbonImmutable $cutoff,
        public ?CompensationPeriodRevision $month = null,
    ) {}

    /**
     * Query parameters that reproduce this selection on the audit page.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return array_filter([
            'mode' => $this->mode->value,
            'month' => $this->month?->label,
            'from' => $this->mode === PayAuditSelectionMode::ExactDates ? $this->startsOn->toDateString() : null,
            'to' => $this->mode === PayAuditSelectionMode::ExactDates ? $this->endsOn->toDateString() : null,
            'cutoff' => $this->cutoff->toDateString(),
        ]);
    }
}
