<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExportLogbookRequest;
use App\Models\LogbookEntryRevision;
use App\Models\User;
use App\Services\Logbook\LogbookCsvExporter;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LogbookExportController extends Controller
{
    /**
     * Downloads the owner's current confirmed revisions; drafts, unconfirmed amendments, and
     * entries marked as duplicates are not exported.
     */
    public function __invoke(ExportLogbookRequest $request, LogbookCsvExporter $exporter): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $criteria = $request->validated();
        $tail = ScheduleObservationNormalizer::tail($criteria['tail'] ?? null);

        $revisions = LogbookEntryRevision::query()
            ->select('logbook_entry_revisions.*')
            ->join('logbook_entries', 'logbook_entries.current_revision_id', '=', 'logbook_entry_revisions.id')
            ->where('logbook_entries.user_id', $user->id)
            ->whereNull('logbook_entries.duplicate_of_entry_id')
            ->when(filled($criteria['entry'] ?? null), fn (Builder $query) => $query->where('logbook_entries.public_id', strtolower((string) $criteria['entry'])))
            ->when(filled($criteria['kind'] ?? null), fn (Builder $query) => $query->where('logbook_entry_revisions.kind', $criteria['kind']))
            ->when(filled($criteria['tail'] ?? null), fn (Builder $query) => $query->where('logbook_entry_revisions.tail_number', $tail ?? ''))
            ->when(filled($criteria['date_from'] ?? null), fn (Builder $query) => $query->where('logbook_entry_revisions.flight_date', '>=', $criteria['date_from'].' 00:00:00'))
            ->when(filled($criteria['date_to'] ?? null), fn (Builder $query) => $query->where('logbook_entry_revisions.flight_date', '<=', $criteria['date_to'].' 00:00:00'))
            ->orderBy('logbook_entry_revisions.flight_date')
            ->orderBy('logbook_entry_revisions.out_at')
            ->orderBy('logbook_entries.id');

        abort_if(filled($criteria['entry'] ?? null) && ! (clone $revisions)->exists(), 404);

        return response()->streamDownload(
            function () use ($exporter, $revisions, $criteria): void {
                $stream = fopen('php://output', 'wb');

                if ($stream !== false) {
                    $exporter->write($revisions->lazy(200), $stream, (bool) ($criteria['remarks'] ?? false));
                    fclose($stream);
                }
            },
            'logbook-'.now('UTC')->format('Ymd-His').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store'],
        );
    }
}
