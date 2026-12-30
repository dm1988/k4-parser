<?php

use App\Enums\FlightPlanTask;
use App\Http\Controllers\BidAwardController;
use App\Http\Controllers\CrewBidEmployeeController;
use App\Http\Controllers\CrewBidSubmissionController;
use App\Http\Controllers\CrewBidSyncController;
use App\Http\Controllers\CrewBidVaultController;
use App\Http\Controllers\EmailPreferenceController;
use App\Http\Controllers\ExtractController;
use App\Http\Controllers\FlightDelayController;
use App\Http\Controllers\FlightReleaseController;
use App\Http\Controllers\FlightSearchController;
use App\Http\Controllers\MarketingEmailUnsubscribeController;
use App\Http\Controllers\OfflineFuelScoreController;
use App\Http\Controllers\PilotScheduleCalendarController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SubmittedBidRefreshController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\UseSavedCrewBidCredentials;
use App\Livewire\CrewBids;
use App\Livewire\FlightPlanBrief;
use App\Livewire\PilotSchedule;
use App\Livewire\RosterImport;
use App\Livewire\ScheduleImportReceipt;
use App\Livewire\ScheduleImportReview;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('welcome');

Route::get('/privacy-policy', function () {
    return view('privacy-policy');
})->name('privacy.policy');

Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/email/unsubscribe/{user}', [MarketingEmailUnsubscribeController::class, 'show'])->whereNumber('user')->name('email-preferences.unsubscribe');
    Route::post('/email/unsubscribe/{user}', [MarketingEmailUnsubscribeController::class, 'store'])->whereNumber('user')->name('email-preferences.unsubscribe.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/crew-bids', CrewBids::class)
        ->middleware(['feature:crew_bids', 'can:use-crew-bids'])
        ->name('crew-bids.index');
    Route::prefix('crew-bids/awards')->name('crew-bids.awards.')
        ->middleware(['feature:crew_bids', 'can:use-crew-bids', 'throttle:30,1'])->group(function () {
            Route::get('/{report}/calendar', [BidAwardController::class, 'calendar'])->whereNumber('report')->name('calendar');
            Route::get('/{report}/calendar.pdf', [BidAwardController::class, 'pdf'])->whereNumber('report')->name('pdf');
            Route::get('/{report}/events/{eventId}', [BidAwardController::class, 'event'])->whereNumber('report')->whereAlphaNumeric('eventId')->name('event');
        });
    Route::prefix('crew-bids/employees')->name('crew-bids.employees.')
        ->middleware(['feature:crew_bids', 'can:use-crew-bids', UseSavedCrewBidCredentials::class])->group(function () {
            Route::get('/package/{package}', [CrewBidEmployeeController::class, 'index'])->middleware('throttle:10,1')->whereNumber('package')->name('index');
            Route::post('/package/{package}', [CrewBidEmployeeController::class, 'read'])->middleware('throttle:10,1')->whereNumber('package')->name('read');
            Route::get('/package/{package}/refresh/{refresh}', [CrewBidEmployeeController::class, 'status'])->middleware('throttle:60,1')->whereNumber('package')->whereUuid('refresh')->name('refresh.status');
            Route::get('/package/{package}/refresh/{refresh}/download', [CrewBidEmployeeController::class, 'download'])->middleware('throttle:10,1')->whereNumber('package')->whereUuid('refresh')->name('refresh.download');
        });
    Route::get('/crew-bids/submissions/package/{package}/{seat}/check/{refresh}', [SubmittedBidRefreshController::class, 'status'])
        ->middleware(['feature:crew_bids', 'can:use-crew-bids', 'throttle:60,1'])->whereNumber('package')->whereIn('seat', ['CA', 'FO'])->whereUlid('refresh')->name('crew-bids.submissions.check.status');
    Route::prefix('crew-bids/submissions')->name('crew-bids.submissions.')
        ->middleware(['feature:crew_bids', 'can:use-crew-bids', 'throttle:10,1', UseSavedCrewBidCredentials::class])->group(function () {
            Route::post('/package/{package}/{seat}/check', [SubmittedBidRefreshController::class, 'store'])->whereNumber('package')->whereIn('seat', ['CA', 'FO'])->name('check.store');
            Route::get('/package/{package}/{seat}/sync', [CrewBidSyncController::class, 'create'])->whereNumber('package')->whereIn('seat', ['CA', 'FO'])->name('sync.create');
            Route::post('/package/{package}/{seat}/sync', [CrewBidSyncController::class, 'store'])->whereNumber('package')->whereIn('seat', ['CA', 'FO'])->name('sync.store');
            Route::get('/package/{package}/{seat}', [CrewBidSubmissionController::class, 'create'])->whereNumber('package')->whereIn('seat', ['CA', 'FO'])->name('create');
            Route::post('/package/{package}/{seat}', [CrewBidSubmissionController::class, 'review'])->whereNumber('package')->whereIn('seat', ['CA', 'FO'])->name('review');
            Route::get('/{submission}', [CrewBidSubmissionController::class, 'show'])->whereUlid('submission')->name('show');
            Route::post('/{submission}', [CrewBidSubmissionController::class, 'submit'])->whereUlid('submission')->name('submit');
            Route::post('/{submission}/reconcile', [CrewBidSubmissionController::class, 'reconcile'])->whereUlid('submission')->name('reconcile');
        });
    Route::prefix('crew-bids/connection')->name('crew-bids.connection.')
        ->middleware(['feature:crew_bids', 'can:use-crew-bids'])->group(function () {
            Route::get('/', [CrewBidVaultController::class, 'index'])->middleware('throttle:60,1')->name('index');
            Route::post('/', [CrewBidVaultController::class, 'store'])->middleware('throttle:crew-bid-vault')->name('store');
            Route::post('/unlock', [CrewBidVaultController::class, 'unlock'])->middleware('throttle:crew-bid-vault')->name('unlock');
            Route::delete('/session', [CrewBidVaultController::class, 'lock'])->name('lock');
            Route::delete('/', [CrewBidVaultController::class, 'destroy'])->middleware('throttle:crew-bid-vault')->name('destroy');
        });
    Route::get('/dashboard', [ExtractController::class, 'dashboard'])->name('dashboard');

    Route::middleware(['feature:pilot_schedule', 'can:use-pilot-schedule'])->group(function () {
        Route::livewire('/schedule', PilotSchedule::class)->name('schedule.index');
        Route::get('/schedule/calendar', [PilotScheduleCalendarController::class, 'index'])
            ->middleware('throttle:30,1')
            ->name('schedule.calendar');
        Route::get('/schedule/calendar/{eventId}', [PilotScheduleCalendarController::class, 'event'])
            ->middleware('throttle:30,1')
            ->whereUlid('eventId')
            ->name('schedule.calendar.event');
        Route::get('/schedule/calendar/{eventId}/duty', [PilotScheduleCalendarController::class, 'duty'])
            ->middleware('throttle:30,1')
            ->whereUlid('eventId')
            ->name('schedule.calendar.duty');
        Route::livewire('/schedule/import', RosterImport::class)
            ->middleware(['feature:schedule_extractor', 'can:use-schedule-extractor'])
            ->name('schedule.imports.create');
        Route::livewire('/schedule/import/receipts/{import}', ScheduleImportReceipt::class)
            ->whereUlid('import')
            ->name('schedule.imports.receipt');
        Route::livewire('/schedule/import/roster/{parseKey}', ScheduleImportReview::class)
            ->middleware(['feature:schedule_extractor', 'can:use-schedule-extractor'])
            ->whereUlid('parseKey')
            ->name('schedule.imports.roster');
        Route::livewire('/schedule/import/bids/{package}/lines/{line}', ScheduleImportReview::class)
            ->middleware(['feature:crew_bids', 'can:use-crew-bids'])
            ->whereNumber('package')
            ->where('line', '[A-Z][A-Z0-9]{0,7}')
            ->name('schedule.imports.bid-line');
        Route::livewire('/schedule/import/awards/{report}', ScheduleImportReview::class)
            ->middleware(['feature:crew_bids', 'can:use-crew-bids'])
            ->whereNumber('report')
            ->name('schedule.imports.award');
        Route::get('/flights/search', FlightSearchController::class)
            ->middleware('throttle:60,1')
            ->name('flights.search');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/email-preferences', [EmailPreferenceController::class, 'update'])->name('profile.email-preferences.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/parse', [ExtractController::class, 'index'])->name('parse.index');

    Route::middleware(['feature:schedule_extractor', 'can:use-schedule-extractor'])->group(function () {
        Route::get('/parse/export', [ExtractController::class, 'exportCalendar'])->name('parse.export');
        Route::get('/parse/export/event/{eventId}', [ExtractController::class, 'exportCalendarEvent'])
            ->name('parse.export.event')
            ->whereAlphaNumeric('eventId');
    });

    Route::get('/parse/export/event/{eventId}/duty', [ExtractController::class, 'exportFlightDutyCalendarEvent'])
        ->name('parse.export.event.duty')
        ->whereAlphaNumeric('eventId')
        ->middleware(['feature:schedule_extractor', 'can:export-schedule-extractor-duty']);

    Route::middleware(['feature:flight_release', 'can:use-flight-release'])->group(function () {
        Route::get('/flight-plan-brief/delays', [FlightDelayController::class, 'index'])
            ->name('flight-delays.index');
        Route::get('/flight-plan-brief/delays/{flightDelay}', [FlightDelayController::class, 'show'])
            ->whereNumber('flightDelay')
            ->name('flight-delays.show');
        Route::livewire('/flight-plan-brief', FlightPlanBrief::class)
            ->name('flight-release.index');
        Route::get('/flight-plan-brief/fuel-score/{flightPlanKey}', OfflineFuelScoreController::class)
            ->whereUlid('flightPlanKey')
            ->name('flight-release.fuel-score');
        Route::livewire('/flight-plan-brief/{task}', FlightPlanBrief::class)
            ->whereIn('task', FlightPlanTask::routeSlugs())
            ->name('flight-release.task');

        Route::get('/flight-route-extractor', [FlightReleaseController::class, 'redirectLegacyIndex'])
            ->name('flight-release.legacy.index');
        Route::get('/flight-route-extractor/fuel-score/{flightPlanKey}', [OfflineFuelScoreController::class, 'redirectLegacy'])
            ->whereUlid('flightPlanKey')
            ->name('flight-release.legacy.fuel-score');
        Route::get('/flight-route-extractor/{task}', [FlightReleaseController::class, 'redirectLegacyTask'])
            ->whereIn('task', FlightPlanTask::routeSlugs())
            ->name('flight-release.legacy.task');
    });
});

require __DIR__.'/auth.php';
