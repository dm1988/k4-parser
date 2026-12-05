<?php

namespace App\Actions\PayAudit;

use App\Models\PayAuditRun;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayAuditSelection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Freezes the current audit as an immutable run. The payload is built and stored in one
 * transaction; a retried or simultaneous save of the same inputs returns the existing run.
 */
class SavePayAuditRun
{
    public function __construct(private PayAuditReportBuilder $builder) {}

    public function handle(User $user, PayAuditSelection $selection): PayAuditRun
    {
        $report = $this->builder->build($user, $selection);
        $fingerprint = PayAuditReportBuilder::fingerprint($user, $report);
        $existing = $user->payAuditRuns()->where('fingerprint', $fingerprint)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(fn (): PayAuditRun => $user->payAuditRuns()->create([
                'context' => $selection->context,
                'selection_mode' => $selection->mode,
                'period_label' => $selection->month?->label,
                'starts_on' => $selection->startsOn,
                'ends_on' => $selection->endsOn,
                'actuals_cutoff' => $selection->cutoff,
                'fingerprint' => $fingerprint,
                'schema_version' => PayAuditReportBuilder::SCHEMA_VERSION,
                'payload' => $report,
                'generated_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            return $user->payAuditRuns()->where('fingerprint', $fingerprint)->firstOrFail();
        }
    }
}
