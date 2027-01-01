<?php

use App\Actions\Auth\IssueDeviceToken;
use App\Http\Controllers\Api\V1\AirportLookupController;
use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\ScheduleExtractionController;
use App\Http\Middleware\EnsureKnownAirportClient;
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'POST'], '/v1/airports/lookup', AirportLookupController::class)
    ->middleware(['throttle:airport-lookup', EnsureKnownAirportClient::class])
    ->name('api.v1.airports.lookup');

Route::prefix('v1')->name('api.v1.')->middleware('feature:schedule_api')->group(function () {
    Route::post('/auth/token', [AuthTokenController::class, 'store'])->middleware('throttle:schedule-api-sign-in')->name('auth.token.store');
    Route::delete('/auth/token', [AuthTokenController::class, 'destroy'])->middleware('auth:sanctum')->name('auth.token.destroy');

    Route::prefix('schedule-extractions')->name('schedule-extractions.')
        ->middleware(['auth:sanctum', 'abilities:'.IssueDeviceToken::ABILITY, 'can:use-schedule-api'])->group(function () {
            Route::post('/', [ScheduleExtractionController::class, 'store'])->middleware('throttle:schedule-api-submissions')->name('store');
            Route::get('/{uuid}', [ScheduleExtractionController::class, 'show'])->middleware('throttle:schedule-api-reads')->whereUuid('uuid')->name('show');
            Route::get('/{uuid}/events', [ScheduleExtractionController::class, 'events'])->middleware('throttle:schedule-api-reads')->whereUuid('uuid')->name('events');
        });
});
