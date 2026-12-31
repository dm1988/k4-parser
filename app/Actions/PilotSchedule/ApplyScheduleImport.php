<?php

namespace App\Actions\PilotSchedule;

use App\DTOs\ScheduleImportSource;
use App\DTOs\ScheduleObservationData;
use App\Enums\ObservationDecision;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\User;
use App\Services\PilotSchedule\DutyLegLinker;
use App\Services\PilotSchedule\LayoverArrivals;
use App\Services\PilotSchedule\ScheduleDuplicates;
use App\Services\PilotSchedule\ScheduleImportOutcome;
use App\Services\PilotSchedule\ScheduleReconciler;
use App\Services\PilotSchedule\ScheduleWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Commits one source to the owner's schedule: the import, its observations, and every
 * timeline change in a single transaction. The owner's writes are serialized, the plan is
 * recomputed and compared with the previewed fingerprint, and an identical replay returns
 * the import that already exists.
 */
class ApplyScheduleImport
{
    public function __construct(
        private ScheduleReconciler $reconciler,
        private ScheduleWriter $writer,
        private DutyLegLinker $dutyLegLinker,
        private LayoverArrivals $layoverArrivals,
        private ScheduleDuplicates $duplicates,
    ) {}

    /**
     * @param  array<string, string>  $decisions  Reviewer choices keyed by occurrence key.
     * @param  list<string>  $approvedRemovals  `leg:{public_id}` or `activity:{public_id}` references.
     */
    public function handle(User $user, ScheduleImportSource $source, array $decisions, array $approvedRemovals, string $previewFingerprint): ScheduleImportOutcome
    {
        $existing = $this->existing($user, $source);

        if ($existing !== null) {
            return new ScheduleImportOutcome($existing, replayed: true);
        }

        try {
            $import = DB::transaction(fn (): ScheduleImport => $this->write($user, $source, $decisions, $approvedRemovals, $previewFingerprint));
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->existing($user, $source) ?? throw $exception;

            return new ScheduleImportOutcome($existing, replayed: true);
        }

        return new ScheduleImportOutcome($import, replayed: false);
    }

    public function existing(User $user, ScheduleImportSource $source): ?ScheduleImport
    {
        return $user->scheduleImports()->where('source_kind', $source->kind)->where('source_key', $source->sourceKey)->first();
    }

    /**
     * @param  array<string, string>  $decisions
     * @param  list<string>  $approvedRemovals
     */
    private function write(User $user, ScheduleImportSource $source, array $decisions, array $approvedRemovals, string $previewFingerprint): ScheduleImport
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
        }

        // On SQLite this insert is the first statement, so the write lock is held before
        // any candidate is read; the unique key rejects a concurrent identical submission.
        $import = $user->scheduleImports()->create([
            'source_kind' => $source->kind,
            'source_key' => $source->sourceKey,
            'bid_package_id' => $source->bidPackageId,
            'bid_award_report_id' => $source->bidAwardReportId,
            'extract_request_id' => $source->extractRequestId,
            'source_revision' => $source->sourceRevision,
            'label' => $source->label,
            'parser_version' => $source->parserVersion,
            'completeness' => $source->completeness,
            'coverage_starts_on' => $source->coverageStartsOn,
            'coverage_ends_on' => $source->coverageEndsOn,
            'failed_source_count' => $source->failedSourceCount,
            'summary' => [],
            'received_at' => $source->receivedAt,
        ]);

        $plan = $this->reconciler->plan($user, $source->kind, $source->observations, $source->removalScope);

        if (! hash_equals($plan->fingerprint, $previewFingerprint)) {
            throw ValidationException::withMessages(['preview' => 'Your schedule changed after this preview was prepared. Review the updated changes and apply again.']);
        }

        $removals = collect($plan->removals)->keyBy(fn (PilotFlightLeg|ScheduleActivity $record): string => $this->writer->decisionReference($record));

        if (array_diff($approvedRemovals, $removals->keys()->all()) !== []) {
            throw ValidationException::withMessages(['removals' => 'Choose removals from the listed assignments only.']);
        }

        $summary = array_fill_keys(array_map(static fn (ObservationDecision $decision): string => $decision->value, ObservationDecision::cases()), 0);
        $this->writer->ensureDistinctTargets($plan->items, $decisions);
        $joinedTrips = $this->writer->joinedTrips($plan->items, $decisions);

        $changes = [];

        foreach ($plan->items as $item) {
            $decision = $this->writer->decisionFor($item, $decisions);
            $details = $this->writer->plannedChanges($item, $decision, $source->kind);
            $outcome = $this->writer->apply($user, $import, $item, $decision, joinedTrips: $joinedTrips);
            $summary[$outcome->value]++;

            if ($outcome !== ObservationDecision::Unchanged) {
                $changes[] = ['outcome' => $outcome->value, 'assignment' => $item->observation->labelWithTime(), 'details' => $details];
            }
        }

        foreach (array_unique($approvedRemovals) as $reference) {
            $record = $removals->get($reference);
            $changes[] = ['outcome' => 'cancelled', 'assignment' => $this->writer->describe($record), 'details' => []];
            $this->writer->cancel($record);
        }

        $observed = array_map(static fn (ScheduleObservationData $observation): array => $observation->interval(), $source->observations);
        $this->layoverArrivals->alignAround($user, $observed);
        $this->dutyLegLinker->linkAround($user, [
            ...$observed,
            ...$removals->only($approvedRemovals)->map(DutyLegLinker::interval(...))->values()->all(),
        ]);

        $combined = array_filter($this->duplicates->repair($user, apply: true), static fn (array $repair): bool => $repair['action'] === ScheduleDuplicates::COMBINED);
        $import->update(['summary' => [...$summary, 'cancelled' => count(array_unique($approvedRemovals)), 'duplicates combined' => count($combined)], 'changes' => $changes]);

        return $import;
    }
}
