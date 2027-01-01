<?php

namespace Tests\Feature;

use App\Models\Airport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImportAirportsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const string HEADER = 'id,code_icao,code_iata,name,type,city,state,country,latitude,longitude,elevation,timezone';

    private const string LOUISVILLE = '168,KSDF,SDF,"Louisville Muhammad Ali International Airport",large_airport,Louisville,KY,US,38.17,-85.74,501,';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);

        parent::tearDown();
    }

    public function test_import_stores_airports_with_uppercase_codes_and_empty_values_as_null(): void
    {
        $this->artisan('airports:import', ['path' => $this->csv([
            self::LOUISVILLE,
            '9,zzza,"","Field ""A"", North",small_airport,,,,,,,',
        ])])->expectsOutputToContain('Imported 2 airports from 2 rows · 0 duplicates skipped')->assertSuccessful();

        $louisville = Airport::query()->where('code_icao', 'KSDF')->sole();
        $this->assertSame('SDF', $louisville->code_iata);
        $this->assertSame(38.17, $louisville->latitude);
        $this->assertSame(501, $louisville->elevation);
        $this->assertDatabaseHas('airports', ['id' => 9, 'code_icao' => 'ZZZA', 'code_iata' => null, 'name' => 'Field "A", North', 'city' => null, 'elevation' => null]);
    }

    public function test_duplicate_icao_keeps_the_lowest_id_and_reports_different_fields(): void
    {
        $this->artisan('airports:import', ['path' => $this->csv([
            '5329,KSDF,SDF,"Renamed Airport",large_airport,Louisville,KY,US,38.17,-85.74,501,',
            self::LOUISVILLE,
            '9000,KSDF,SDF,"Louisville Muhammad Ali International Airport",large_airport,Louisville,KY,US,38.17,-85.74,501,',
        ])])
            ->expectsOutputToContain('1 duplicates differ')
            ->expectsTable(['ICAO', 'Kept id', 'Skipped id', 'Different fields'], [['KSDF', 168, 5329, 'name']])
            ->expectsOutputToContain('Imported 1 airports from 3 rows · 2 duplicates skipped')
            ->assertSuccessful();

        $this->assertSame([168], Airport::query()->pluck('id')->all());
    }

    public function test_shared_iata_codes_are_kept_and_reported(): void
    {
        $this->artisan('airports:import', ['path' => $this->csv([
            '1,ZZZA,ZZZ,A,small_airport,,,,,,,',
            '2,ZZZB,ZZZ,B,small_airport,,,,,,,',
        ])])->expectsOutputToContain('1 IATA codes belong to more than one airport: ZZZ')->assertSuccessful();

        $this->assertDatabaseCount('airports', 2);
    }

    public function test_running_again_updates_adds_and_removes_airports_without_duplicates(): void
    {
        $this->artisan('airports:import', ['path' => $this->csv([self::LOUISVILLE, '2,ZZZB,,B,small_airport,,,,,,,', '3,,,No Code,small_airport,,,,,,,'])])->assertSuccessful();

        $path = $this->csv([str_replace('Louisville,KY', 'Renamed,KY', self::LOUISVILLE), '3,,,No Code,small_airport,,,,,,,', '4,ZZZD,,D,small_airport,,,,,,,']);
        $this->artisan('airports:import', ['path' => $path])->assertSuccessful();
        $this->artisan('airports:import', ['path' => $path])->assertSuccessful();

        $this->assertSame([3 => null, 4 => 'ZZZD', 168 => 'KSDF'], Airport::query()->orderBy('id')->pluck('code_icao', 'id')->all());
        $this->assertDatabaseHas('airports', ['code_icao' => 'KSDF', 'city' => 'Renamed']);
    }

    public function test_dry_run_validates_without_changing_airports(): void
    {
        $airport = Airport::factory()->create();

        $this->artisan('airports:import', ['path' => $this->csv([self::LOUISVILLE]), '--dry-run' => true])
            ->expectsOutputToContain('Validated 1 airports')
            ->assertSuccessful();

        $this->assertSame([$airport->id], Airport::query()->pluck('id')->all());
    }

    /** @return array<string, array{list<string>, string, string}> */
    public static function invalidFiles(): array
    {
        return [
            'no rows' => [[], self::HEADER, 'The file has no airports.'],
            'missing column' => [['1,KSDF'], 'id,code_icao', 'missing these columns: code_iata'],
            'cut-off row' => [[self::LOUISVILLE, '2,ZZZB'], self::HEADER, 'Row 3 has 2 columns instead of 12.'],
            'repeated id' => [[self::LOUISVILLE, self::LOUISVILLE], self::HEADER, 'Row 3 needs its own positive id.'],
            'no name' => [['2,ZZZB,,,small_airport,,,,,,,'], self::HEADER, 'Row 2 has no name.'],
            'long IATA' => [['2,ZZZB,LONG,B,small_airport,,,,,,,'], self::HEADER, 'Row 2 has a code_iata longer than 3 characters.'],
            'latitude out of range' => [['2,ZZZB,,B,small_airport,,,,91,,,'], self::HEADER, 'Row 2 has an invalid latitude.'],
        ];
    }

    /** @param  list<string>  $rows */
    #[DataProvider('invalidFiles')]
    public function test_invalid_file_fails_and_keeps_existing_airports(array $rows, string $header, string $message): void
    {
        $airport = Airport::factory()->create();

        $this->artisan('airports:import', ['path' => $this->csv($rows, $header)])
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertSame([$airport->id], Airport::query()->pluck('id')->all());
    }

    public function test_missing_file_fails(): void
    {
        $this->artisan('airports:import', ['path' => '/missing/airports.csv'])
            ->expectsOutputToContain('Cannot read /missing/airports.csv.')
            ->assertFailed();
    }

    /** @param  list<string>  $rows */
    private function csv(array $rows, string $header = self::HEADER): string
    {
        $path = tempnam(sys_get_temp_dir(), 'airports');
        file_put_contents($path, implode("\n", [$header, ...$rows])."\n");

        return $this->files[] = $path;
    }
}
