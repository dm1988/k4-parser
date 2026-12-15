<?php

namespace Tests\Unit;

use App\Services\Clients\AirportLookupClient;
use Closure;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

class AirportLookupClientTest extends TestCase
{
    public function test_successful_lookups_return_airport_data(): void
    {
        Config::set('services.airport_provider.url', 'https://airports.example.test/custom/v1/');
        Http::preventStrayRequests();
        Http::fake([
            'https://airports.example.test/custom/v1/airports/lookup*' => Http::response([
                'data' => [
                    'icao' => 'EGLL',
                    'iata' => 'LHR',
                    'name' => 'Heathrow Airport',
                    'city' => 'London',
                    'state' => 'England',
                    'country' => 'United Kingdom',
                ],
            ]),
        ]);

        $airport = app(AirportLookupClient::class)->lookupByIata('lhr');

        $this->assertNotNull($airport);
        $this->assertSame('LHR', $airport->iata);
        $this->assertSame('EGLL', $airport->icao);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://airports.example.test/custom/v1/airports/lookup?iata=LHR');
    }

    public function test_connection_failures_are_retried_and_return_null(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::failedConnection('Connection timed out.')]);
        $logger = Log::spy();

        $airport = app(AirportLookupClient::class)->lookupByIcao('EGLL');

        $this->assertNull($airport);
        Http::assertSentCount(3);
        $logger->shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'Airport lookup provider connection failed after retries.'
                && $context['lookup_type'] === 'icao'
                && $context['lookup_code'] === 'EGLL');
    }

    public function test_not_found_responses_are_not_retried(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(status: 404)]);

        $this->assertNull(app(AirportLookupClient::class)->lookupByIata('LHR'));
        Http::assertSentCount(1);
    }

    public function test_unprocessable_responses_are_not_retried(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(status: 422)]);
        $logger = Log::spy();

        $this->assertNull(app(AirportLookupClient::class)->lookupByIata('LHR'));
        Http::assertSentCount(1);
        $logger->shouldHaveReceived('warning')->once();
    }

    public function test_temporary_upstream_failures_are_retried_until_successful(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*' => Http::sequence()
                ->pushStatus(503)
                ->pushStatus(500)
                ->push([
                    'data' => [
                        'icao' => 'EGLL',
                        'iata' => 'LHR',
                        'name' => 'Heathrow Airport',
                        'city' => 'London',
                        'state' => 'England',
                        'country' => 'United Kingdom',
                    ],
                ]),
        ]);

        $airport = app(AirportLookupClient::class)->lookupByIata('LHR');

        $this->assertNotNull($airport);
        $this->assertSame('LHR', $airport->iata);
        Http::assertSentCount(3);
    }

    public function test_rate_limit_responses_are_bounded_to_three_attempts(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(status: 429)]);
        $logger = Log::spy();

        $this->assertNull(app(AirportLookupClient::class)->lookupByIata('LHR'));
        Http::assertSentCount(3);
        $logger->shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'Airport lookup provider remained unavailable after retries.'
                && $context['status'] === 429);
    }

    public function test_multiple_icao_lookups_are_resolved_in_one_pool(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $icao = $request->data()['icao'] ?? null;

            return match ($icao) {
                'PANC' => Http::response([
                    'data' => [
                        'icao' => 'PANC',
                        'iata' => 'ANC',
                        'name' => 'Ted Stevens Anchorage International Airport',
                        'city' => 'Anchorage',
                        'state' => 'Alaska',
                        'country' => 'United States',
                    ],
                ]),
                'PAED' => Http::response(status: 404),
                'ZSPD' => Http::response(status: 503),
                default => Http::response(status: 422),
            };
        });
        $logger = Log::spy();

        $resolutions = app(AirportLookupClient::class)->resolveByIcaos([
            'panc',
            'PAED',
            'ZSPD',
            'PANC',
            'ANC',
            'invalid',
        ]);

        $this->assertSame(['PANC', 'PAED', 'ZSPD'], array_keys($resolutions));
        $this->assertTrue($resolutions['PANC']->wasFound());
        $this->assertSame('ANC', $resolutions['PANC']->airport?->iata);
        $this->assertTrue($resolutions['PAED']->isMissing());
        $this->assertTrue($resolutions['ZSPD']->isUnavailable());
        Http::assertSentCount(5);
        $logger->shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'Airport lookup provider remained unavailable after retries.'
                && $context['lookup_code'] === 'ZSPD');
    }

    public function test_mixed_lookups_keep_successful_results_after_a_connection_failure(): void
    {
        Config::set('services.airport_provider.url', 'https://airports.example.test');
        Event::fake([ConnectionFailed::class]);
        Http::preventStrayRequests();
        Http::fake([
            'https://airports.example.test/airports/lookup?iata=LHR' => Http::response([
                'data' => ['icao' => 'EGLL', 'iata' => 'LHR'],
            ]),
            'https://airports.example.test/airports/lookup?icao=PAED' => Http::response(status: 404),
            'https://airports.example.test/airports/lookup?icao=PANC' => Http::failedConnection('Connection timed out.'),
        ]);

        $resolutions = app(AirportLookupClient::class)->resolveByCodes([' panc ', 'LHR', 'PAED', 'PANC', 'invalid']);

        $this->assertSame(['PANC', 'LHR', 'PAED'], array_keys($resolutions));
        $this->assertTrue($resolutions['PANC']->isUnavailable());
        $this->assertSame('EGLL', $resolutions['LHR']->airport?->icao);
        $this->assertTrue($resolutions['PAED']->isMissing());
        Http::assertSentCount(2);
        Event::assertDispatchedTimes(ConnectionFailed::class, 3);
    }

    public function test_mixed_lookups_limit_in_flight_requests_to_five(): void
    {
        $codes = ['LHR', 'PANC', 'SEA', 'KJFK', 'CDG', 'RJAA', 'CVG'];
        Config::set('services.airport_provider.url', 'https://airports.example.test');
        Http::preventStrayRequests();
        Http::globalMiddleware(static fn (callable $handler): Closure => static function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            // Laravel's fake waits immediately on promises to collect transfer stats.
            unset($options['on_stats']);

            return $handler($request, $options);
        });
        $inFlight = 0;
        $peakInFlight = 0;
        Http::fake(function (Request $request) use (&$inFlight, &$peakInFlight): ?Promise {
            if (! str_starts_with($request->url(), 'https://airports.example.test/airports/lookup?')) {
                return null;
            }

            $inFlight++;
            $peakInFlight = max($peakInFlight, $inFlight);

            $promise = null;
            $promise = new Promise(static function () use (&$promise, &$inFlight): void {
                $inFlight--;
                $promise->resolve(Http::psr7Response(status: 404));
            });

            return $promise;
        });

        $resolutions = app(AirportLookupClient::class)->resolveByCodes($codes);

        $this->assertSame($codes, array_keys($resolutions));
        $this->assertSame(5, $peakInFlight);
        $this->assertSame(0, $inFlight);
        Http::assertSentCount(7);
    }
}
