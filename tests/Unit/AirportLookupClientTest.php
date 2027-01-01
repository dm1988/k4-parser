<?php

namespace Tests\Unit;

use App\Exceptions\AirportResolutionException;
use App\Models\Airport;
use App\Services\Clients\AirportLookupClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PDOException;
use Tests\TestCase;

class AirportLookupClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_lookups_find_the_airport_by_either_code_without_http(): void
    {
        Http::preventStrayRequests();
        Airport::factory()->louisville()->create();
        $client = app(AirportLookupClient::class);

        $expected = [
            'icao' => 'KSDF',
            'iata' => 'SDF',
            'name' => 'Louisville Muhammad Ali International Airport',
            'city' => 'Louisville',
            'state' => 'KY',
            'country' => 'US',
        ];
        $this->assertSame($expected, $client->lookupByIata(' sdf ')?->toArray());
        $this->assertSame($expected, $client->lookupByIcao('ksdf')?->toArray());
        $this->assertSame($expected, $client->lookupByIataOrFail('SDF')?->toArray());
        $this->assertSame($expected, $client->lookupByIcaoOrFail('KSDF')?->toArray());
    }

    public function test_unknown_and_malformed_codes_return_null_even_from_or_fail_methods(): void
    {
        Airport::factory()->louisville()->create();
        $client = app(AirportLookupClient::class);

        $this->assertNull($client->lookupByIata('ZZZ'));
        $this->assertNull($client->lookupByIataOrFail('ZZZ'));
        $this->assertNull($client->lookupByIataOrFail('KSDF'));
        $this->assertNull($client->lookupByIcaoOrFail('ZZZZ'));
        $this->assertNull($client->lookupByIcaoOrFail('SDF'));
        $this->assertNull($client->lookupByIcaoOrFail('K5DF'));
    }

    public function test_mixed_batch_is_resolved_with_one_query(): void
    {
        Airport::factory()->louisville()->create();
        Airport::factory()->create(['code_icao' => 'PANC', 'code_iata' => 'ANC', 'state' => null]);
        DB::enableQueryLog();

        $resolutions = app(AirportLookupClient::class)->resolveByCodes([' panc ', 'SDF', 'KSDF', 'ZZZ', 'PANC', 'invalid']);

        $this->assertCount(1, DB::getQueryLog());
        $this->assertSame(['PANC', 'SDF', 'KSDF', 'ZZZ'], array_keys($resolutions));
        $this->assertSame('ANC', $resolutions['PANC']->airport?->iata);
        $this->assertNull($resolutions['PANC']->airport->state);
        $this->assertSame('KSDF', $resolutions['SDF']->airport?->icao);
        $this->assertSame('KSDF', $resolutions['KSDF']->airport?->icao);
        $this->assertSame('KSDF', $resolutions['KSDF']->requestedCode);
        $this->assertTrue($resolutions['ZZZ']->isMissing());
    }

    public function test_resolve_by_icaos_ignores_other_codes_and_an_empty_batch(): void
    {
        Airport::factory()->louisville()->create();
        $client = app(AirportLookupClient::class);

        $this->assertSame(['KSDF'], array_keys($client->resolveByIcaos(['ksdf', 'SDF', 'invalid'])));
        $this->assertSame([], $client->resolveByIcaos(['SDF']));
    }

    public function test_database_failure_is_unavailable_and_or_fail_throws(): void
    {
        $logger = Log::spy();
        Schema::drop('airports');
        $client = app(AirportLookupClient::class);

        $resolutions = $client->resolveByCodes(['KSDF', 'SDF']);

        $this->assertTrue($resolutions['KSDF']->isUnavailable());
        $this->assertTrue($resolutions['SDF']->isUnavailable());
        $this->assertNull($client->lookupByIcao('KSDF'));
        $logger->shouldHaveReceived('warning')->twice();

        try {
            $client->lookupByIcaoOrFail('KSDF');
            $this->fail('A database failure must not look like a missing airport.');
        } catch (AirportResolutionException $exception) {
            $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
        }
    }

    public function test_empty_table_is_unavailable_instead_of_missing(): void
    {
        $client = app(AirportLookupClient::class);

        $this->assertTrue($client->resolveByCodes(['KSDF'])['KSDF']->isUnavailable());
        $this->assertNull($client->lookupByIata('SDF'));
        $this->expectException(AirportResolutionException::class);
        $client->lookupByIataOrFail('SDF');
    }
}
