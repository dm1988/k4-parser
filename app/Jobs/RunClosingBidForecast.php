<?php

namespace App\Jobs;

use App\Services\CrewBids\ForecastClosingBidHold;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** @phpstan-import-type SimulationInput from ForecastClosingBidHold */
class RunClosingBidForecast implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Below the database queue's 90-second retry window, so a second worker cannot claim a running forecast. */
    public int $timeout = 60;

    public bool $failOnTimeout = true;

    /** @param SimulationInput $input */
    public function __construct(public string $key, public array $input) {}

    public function handle(ForecastClosingBidHold $forecasts): void
    {
        $forecasts->run($this->key, $this->input);
    }

    public function failed(?Throwable $exception): void
    {
        app(ForecastClosingBidHold::class)->release($this->key);
    }
}
