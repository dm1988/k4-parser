<?php

namespace Tests\Unit;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Models\Airport;
use App\Services\Infrastructure\AirportCodeCache;
use App\Services\Schedule\AirportResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AirportResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_four_letter_icao_codes(): void
    {
        Airport::factory()->create(['code_icao' => 'PANC', 'code_iata' => 'ANC']);

        $resolved = app(AirportResolver::class)->resolveMany([' panc ', 'PANC']);

        $this->assertSame(['PANC'], array_keys($resolved));
        $this->assertTrue($resolved['PANC']->wasFound());
        $this->assertSame('ANC', $resolved['PANC']->airport?->iata);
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
        $cache->put(AirportResolution::unavailable('YYZ'));
        Airport::factory()->create(['code_icao' => 'KSEA', 'code_iata' => 'SEA']);
        DB::enableQueryLog();

        $resolver = app(AirportResolver::class);
        $resolved = $resolver->resolveMany([' ksea ', ' aus ', 'KSEA', 'bad-code', '', 'HKG', 'YYZ']);

        $this->assertSame(['KSEA', 'AUS', 'HKG', 'YYZ'], array_keys($resolved));
        $this->assertTrue($resolved['KSEA']->wasFound());
        $this->assertSame('KAUS', $resolved['AUS']->airport?->icao);
        $this->assertTrue($resolved['HKG']->isMissing());
        $this->assertTrue($resolved['YYZ']->isUnavailable());
        $this->assertCount(1, DB::getQueryLog());

        $cached = $resolver->resolveMany(['KSEA', 'AUS', 'HKG', 'YYZ']);

        $this->assertTrue($cached['KSEA']->wasFound());
        $this->assertSame('KAUS', $cached['AUS']->airport?->icao);
        $this->assertTrue($cached['HKG']->isMissing());
        $this->assertTrue($cached['YYZ']->isUnavailable());
        $this->assertCount(1, DB::getQueryLog());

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

    public function test_database_failure_is_cached_as_unavailable_for_five_minutes_only(): void
    {
        $this->freezeTime();
        Schema::drop('airports');

        $resolved = app(AirportResolver::class)->resolveMany(['KSDF']);

        $this->assertTrue($resolved['KSDF']->isUnavailable());
        $this->assertTrue(app(AirportCodeCache::class)->get('KSDF')?->isUnavailable());
        $this->travel(5)->minutes();
        $this->assertNull(app(AirportCodeCache::class)->get('KSDF'));
    }
}
