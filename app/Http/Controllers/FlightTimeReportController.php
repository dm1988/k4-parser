<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShowFlightTimeReportRequest;
use App\Models\User;
use App\Services\Logbook\LogbookDuplicateFinder;
use App\Services\Logbook\LogbookTotals;
use App\View\Models\FlightTimeReportViewModel;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class FlightTimeReportController extends Controller
{
    /**
     * Totals and entries for one UTC period, from each entry's current confirmed revision,
     * with a notice while likely duplicates in the period are unresolved.
     */
    public function __invoke(ShowFlightTimeReportRequest $request, LogbookTotals $totals, LogbookDuplicateFinder $duplicates): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        [$from, $to] = $request->period();
        $revisions = LogbookTotals::confirmedRevisions($user, $from, $to)
            ->select('logbook_entry_revisions.*')
            ->with('entry.leg')
            ->orderByDesc('logbook_entry_revisions.flight_date')
            ->orderByDesc('logbook_entry_revisions.out_at')
            ->orderByDesc('logbook_entries.id')
            ->paginate(50)
            ->withQueryString();
        $period = ['date_from' => $from->toDateString(), 'date_to' => $to->toDateString()];

        return view('reports.flight-time', [
            'report' => FlightTimeReportViewModel::make($totals->forUser($user, $from, $to), $from, $to, CarbonImmutable::now('UTC')),
            'revisions' => $revisions,
            'rows' => FlightTimeReportViewModel::rows($revisions->getCollection()),
            'period' => $period,
            'exportHref' => route('logbook.export', $period),
            'duplicateCount' => count($duplicates->pairs($user, $from, $to)),
        ]);
    }
}
