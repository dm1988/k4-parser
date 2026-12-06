<?php

namespace App\Http\Controllers;

use App\Models\PayAuditRun;
use App\Models\User;
use App\Services\PayAudit\PayAuditFreshness;
use App\View\Models\PayAuditReportViewModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PayAuditRunController extends Controller
{
    /**
     * A saved run exactly as it was generated, with a notice naming any newer source data.
     */
    public function show(Request $request, PayAuditRun $run, PayAuditFreshness $freshness): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && Gate::forUser($user)->allows('view', $run), 404);
        $report = PayAuditReportViewModel::make($run->payload);

        return view('audits.pay-run', [
            'run' => $run,
            'report' => $report,
            'changes' => $freshness->changes($user, $run),
            'refreshHref' => route('audits.pay', $report->selectionQuery()),
            'pilotName' => $user->name,
        ]);
    }
}
