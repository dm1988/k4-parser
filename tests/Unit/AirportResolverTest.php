<?php

namespace Tests\Unit;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Services\Infrastructure\AirportCodeCache;
use App\Services\Schedule\AirportResolver;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AirportResolverTest extends TestCase
{
    public function test_it_resolves_four_letter_icao_codes(): void
    {
        Config::set('services.airport_provider.url', 'https://airports.example.test');
        Http::preventStrayRequests();
        Http::fake([
            'https://airports.example.test/airports/lookup?icao=PANC' => Http::response([
                'data' => ['icao' => 'PANC', 'iata' => 'ANC'],
            ]),
        ]);

        $resolved = app(AirportResolver::class)->resolveMany([' panc ', 'PANC']);

        $this->assertSame(['PANC'], array_keys($resolved));
        $this->assertTrue($resolved['PANC']->wasFound());
        $this->assertSame('ANC', $resolved['PANC']->airport?->iata);
        Http::assertSentCount(1);
    }

    public function test_it_resolves_mixed_cache_hits_and_misses_and_caches_each_outcome(): void
    {
        $startedAt = now()->startOfSecond()->toImmutable();
        $this->travelTo($startedAt);
        $cache = app(AirportCodeCache::class);
        $cache->put(AirportResolution::found(
            'AUS',
            new AirportData('KAUS', 'AUS', 'Austin Airport', 'Austin', 'Texas', 'United States'),
        ));
        Config::set('services.airport_provider.url', 'https://airports.example.test');
        Http::preventStrayRequests();
        Http::fake([
            'https://airports.example.test/airports/lookup?icao=KSEA' => Http::response([
                'data' => ['icao' => 'KSEA', 'iata' => 'SEA'],
            ]),
            'https://airports.example.test/airports/lookup?iata=HKG' => Http::response(status: 404),
            'https://airports.example.test/airports/lookup?iata=YYZ' => Http::response(status: 503),
        ]);

        $resolver = app(AirportResolver::class);
        $resolved = $resolver->resolveMany([' ksea ', ' aus ', 'KSEA', 'bad-code', '', 'HKG', 'YYZ']);

        $this->assertSame(['KSEA', 'AUS', 'HKG', 'YYZ'], array_keys($resolved));
        $this->assertTrue($resolved['KSEA']->wasFound());
        $this->assertSame('KAUS', $resolved['AUS']->airport?->icao);
        $this->assertTrue($resolved['HKG']->isMissing());
        $this->assertTrue($resolved['YYZ']->isUnavailable());
        Http::assertSentCount(5);

        $cached = $resolver->resolveMany(['KSEA', 'AUS', 'HKG', 'YYZ']);

        $this->assertTrue($cached['KSEA']->wasFound());
        $this->assertSame('KAUS', $cached['AUS']->airport?->icao);
        $this->assertTrue($cached['HKG']->isMissing());
        $this->assertTrue($cached['YYZ']->isUnavailable());
        Http::assertSentCount(5);

        $this->travelTo($startedAt->addMinutes(5)->subSecond());
        $this->assertTrue($cache->get('YYZ')?->isUnavailable());
        $this->travelTo($startedAt->addMinutes(5));
        $this->assertNull($cache->get('YYZ'));

        $this->travelTo($startedAt->addHours(12)->subSecond());
        $this->assertTrue($cache->get('HKG')?->isMissing());
        $this->travelTo($startedAt->addHours(12));
        $this->assertNull($cache->get('HKG'));

        $this->travelTo($startedAt->addDays(30)->subSecond());
        $this->assertTrue($cache->get('KSEA')?->wasFound());
        $this->travelTo($startedAt->addDays(30));
        $this->assertNull($cache->get('KSEA'));
        $this->travelBack();
    }
}
