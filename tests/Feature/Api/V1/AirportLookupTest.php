<?php

namespace Tests\Feature\Api\V1;

use App\Models\Airport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AirportLookupTest extends TestCase
{
    use RefreshDatabase;

    private const string PATH = '/api/v1/airports/lookup';

    private const string SERIAL = '0A1B2C3D';

    private const string TOKEN = 'shortcut-secret';

    private const array LOUISVILLE = ['data' => [
        'icao' => 'KSDF',
        'iata' => 'SDF',
        'name' => 'Louisville Muhammad Ali International Airport',
        'city' => 'Louisville',
        'state' => 'KY',
        'country' => 'US',
        'city_id' => null,
        'layover_info' => null,
    ]];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'features.schedule_api.enabled' => false,
            'airports.lookup.certificate_serials' => ['ios-app' => self::SERIAL],
            'airports.lookup.token_hashes' => ['shortcut' => hash('sha256', self::TOKEN)],
        ]);
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function lookups(): array
    {
        return [
            'GET with ICAO' => ['GET', ['icao' => 'KSDF']],
            'GET with lowercase IATA' => ['GET', ['iata' => 'sdf']],
            'POST with lowercase ICAO' => ['POST', ['icao' => 'ksdf']],
            'POST with IATA' => ['POST', ['iata' => 'SDF']],
        ];
    }

    /** @param  array<string, string>  $codes */
    #[DataProvider('lookups')]
    public function test_known_certificate_gets_the_airport_without_login_or_the_schedule_feature(string $method, array $codes): void
    {
        Airport::factory()->louisville()->create();

        $this->withCertificate()->lookup($method, $codes)
            ->assertOk()
            ->assertExactJson(self::LOUISVILLE);
    }

    public function test_known_token_gets_the_airport(): void
    {
        Airport::factory()->louisville()->create();

        $this->withToken(self::TOKEN)->lookup('POST', ['icao' => 'ksdf'])
            ->assertOk()
            ->assertExactJson(self::LOUISVILLE);
    }

    public function test_optional_fields_can_be_null(): void
    {
        Airport::factory()->create(['code_icao' => 'ZZZA', 'city' => null, 'state' => null, 'country' => null]);

        $this->withCertificate()->lookup('GET', ['icao' => 'ZZZA'])
            ->assertOk()
            ->assertJsonPath('data.iata', null)
            ->assertJsonPath('data.city', null)
            ->assertJsonPath('data.state', null)
            ->assertJsonPath('data.country', null);
    }

    /** @return array<string, array{array<string, string>, array<string, string>}> */
    public static function unknownClients(): array
    {
        return [
            'no credentials' => [[], []],
            'certificate that failed verification' => [['SSL_CLIENT_VERIFY' => 'FAILED:certificate has expired', 'SSL_CLIENT_SERIAL' => self::SERIAL], []],
            'verified certificate that is not listed or was revoked' => [['SSL_CLIENT_VERIFY' => 'SUCCESS', 'SSL_CLIENT_SERIAL' => 'FFFF'], []],
            'certificate details sent as request headers' => [[], ['SSL_CLIENT_VERIFY' => 'SUCCESS', 'SSL_CLIENT_SERIAL' => self::SERIAL]],
            'unknown token' => [[], ['Authorization' => 'Bearer wrong']],
            'token hash instead of the token' => [[], ['Authorization' => 'Bearer '.hash('sha256', self::TOKEN)]],
        ];
    }

    /**
     * @param  array<string, string>  $server
     * @param  array<string, string>  $headers
     */
    #[DataProvider('unknownClients')]
    public function test_unknown_client_gets_403_without_airport_data(array $server, array $headers): void
    {
        Airport::factory()->louisville()->create();

        $this->withServerVariables($server)->withHeaders($headers)->lookup('GET', ['icao' => 'KSDF'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'This client is not allowed to look up airports.']);
    }

    public function test_every_client_gets_403_when_none_are_configured(): void
    {
        config(['airports.lookup.certificate_serials' => [], 'airports.lookup.token_hashes' => []]);

        $this->withCertificate()->withToken(self::TOKEN)->lookup('GET', ['icao' => 'KSDF'])->assertForbidden();
    }

    #[DataProvider('unknownCodes')]
    public function test_unknown_code_returns_404(string $type, string $code): void
    {
        Airport::factory()->louisville()->create();

        $this->withCertificate()->lookup('GET', [$type => $code])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Airport not found.']);
    }

    /** @return array<string, array{string, string}> */
    public static function unknownCodes(): array
    {
        return ['ICAO' => ['icao', 'ZZZZ'], 'IATA' => ['iata', 'ZZZ']];
    }

    /** @return array<string, array{array<string, mixed>, array<string, list<string>>}> */
    public static function invalidCodes(): array
    {
        return [
            'no code' => [[], [
                'icao' => ['The icao field is required when iata is not present.'],
                'iata' => ['The iata field is required when icao is not present.'],
            ]],
            'both codes' => [['icao' => 'KSDF', 'iata' => 'SDF'], [
                'icao' => ['The icao field prohibits iata from being present.'],
                'iata' => ['The iata field prohibits icao from being present.'],
            ]],
            'ICAO of three characters' => [['icao' => 'SDF'], ['icao' => ['The icao field must be 4 characters.']]],
            'IATA of four characters' => [['iata' => 'KSDF'], ['iata' => ['The iata field must be 3 characters.']]],
            'code that is a number' => [['icao' => 1234], ['icao' => ['The icao field must be a string.']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $codes
     * @param  array<string, list<string>>  $errors
     */
    #[DataProvider('invalidCodes')]
    public function test_invalid_codes_return_422_with_the_standard_validation_json(array $codes, array $errors): void
    {
        $response = $this->withCertificate()->lookup('POST', $codes)->assertUnprocessable();

        $response->assertJsonStructure(['message', 'errors'])->assertJsonMissingPath('error');
        $this->assertSame($errors, $response->json('errors'));
    }

    public function test_get_validates_the_query_string(): void
    {
        $this->withCertificate()->lookup('GET', [])->assertUnprocessable()->assertJsonValidationErrors(['icao', 'iata']);
    }

    public function test_sixty_first_request_in_a_minute_from_one_ip_returns_429(): void
    {
        $this->freezeTime();

        for ($request = 1; $request <= 60; $request++) {
            $this->lookup('GET', ['icao' => 'KSDF'])->assertForbidden();
        }

        $this->withCertificate()->lookup('GET', ['icao' => 'KSDF'])->assertTooManyRequests();
        $this->withCertificate(['REMOTE_ADDR' => '203.0.113.9'])->lookup('GET', ['icao' => 'KSDF'])->assertNotFound();
        $this->travel(61)->seconds();
        $this->withCertificate()->lookup('GET', ['icao' => 'KSDF'])->assertNotFound();
    }

    public function test_shared_iata_code_returns_the_largest_airport_then_the_lowest_id(): void
    {
        Airport::factory()->create(['code_iata' => 'ZZZ', 'code_icao' => 'ZZZA', 'type' => 'small_airport']);
        Airport::factory()->create(['code_iata' => 'ZZZ', 'code_icao' => 'ZZZB', 'type' => 'large_airport']);
        Airport::factory()->create(['code_iata' => 'ZZZ', 'code_icao' => 'ZZZC', 'type' => 'large_airport']);

        $this->withCertificate()->lookup('GET', ['iata' => 'ZZZ'])->assertOk()->assertJsonPath('data.icao', 'ZZZB');
    }

    /** @param  array<string, string>  $server */
    private function withCertificate(array $server = []): static
    {
        return $this->withServerVariables(['SSL_CLIENT_VERIFY' => 'SUCCESS', 'SSL_CLIENT_SERIAL' => self::SERIAL, ...$server]);
    }

    /**
     * @param  array<string, mixed>  $codes
     * @return TestResponse<Response>
     */
    private function lookup(string $method, array $codes): TestResponse
    {
        return $method === 'GET'
            ? $this->get(self::PATH.'?'.http_build_query($codes))
            : $this->postJson(self::PATH, $codes);
    }
}
