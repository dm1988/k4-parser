<?php

namespace Database\Seeders;

use App\Actions\Logbook\PreviewLogbookImport;
use App\Enums\LogbookEntryKind;
use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntry;
use App\Models\LogbookImport;
use App\Models\LogbookSourceRecord;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Logbook\LogbookEntryFields;
use App\Services\Logbook\LogTen\LogTenRecordNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/** Creates a disposable acceptance dataset through pilot:seed-acceptance, never DatabaseSeeder. */
class PilotFlightAcceptanceSeeder extends Seeder
{
    public const SOURCE = 'Acceptance synthetic';

    private const HEADERS = ['flight_key', 'flight_flightDate', 'flight_flightNumber', 'flight_from', 'flight_to', 'aircraft_aircraftID', 'aircraftType_type', 'flight_actualDepartureTime', 'flight_takeoffTime', 'flight_landingTime', 'flight_actualArrivalTime', 'flight_totalTime', 'flight_simulator', 'flight_ground', 'flight_type', 'flight_legCount'];

    public function __construct(
        private LogTenRecordNormalizer $normalizer,
        private PreviewLogbookImport $preview,
    ) {}

    public function run(User $user): void
    {
        if (! app()->environment('local', 'testing') || ! $user->exists || ! str_ends_with(strtolower($user->email), '.test')) {
            throw new LogicException('Acceptance data requires a local or testing environment and an existing .test account.');
        }

        if (! $user->canUsePilotLogbook() || ! $user->canSaveFlightReleases()) {
            throw new LogicException('The dedicated account needs existing lifecycle access. No permissions were changed.');
        }

        DB::transaction(function () use ($user): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($owner->pilotFlightLegs()->exists() || $owner->flightReleaseRevisions()->exists()
                || $owner->logbookEntries()->exists() || $owner->logbookImports()->exists()
                || LogbookSourceRecord::query()->where('user_id', $owner->id)->exists()) {
                throw new LogicException('The account already has lifecycle data. Use a separate empty .test account; nothing was changed.');
            }

            $leg = PilotFlightLeg::factory()->for($owner)->create([
                'carrier' => 'ZZ', 'flight_number' => '9001', 'flight_designator' => 'ZZ 9001',
                'origin' => 'AAA', 'destination' => 'BBB', 'tail_number' => 'N000ZZ',
                'scheduled_departure_at' => '2026-12-03 07:50:00', 'scheduled_arrival_at' => '2026-12-03 08:50:00',
            ]);
            PilotFlightLeg::factory()->for($owner)->create([
                'carrier' => 'ZZ', 'flight_number' => '9900', 'flight_designator' => 'ZZ 9900',
                'origin' => 'BBB', 'destination' => 'CCC', 'tail_number' => 'N000ZZ', 'service_date' => '2026-12-04',
                'scheduled_departure_at' => '2026-12-04 11:00:00', 'scheduled_arrival_at' => '2026-12-04 12:00:00',
            ]);

            $records = $this->seedLogbook($owner, $leg);
            $this->seedReleases($owner, $leg);
            $this->seedPreview($owner, $records);
        });
    }

    /** @return list<array<string, string>> */
    private function seedLogbook(User $user, PilotFlightLeg $leg): array
    {
        $originals = [];

        for ($index = 0; $index < 51; $index++) {
            $record = $this->record([
                'flight_key' => 'acceptance-existing-'.$index,
                'flight_flightDate' => CarbonImmutable::parse('2026-12-03', 'UTC')->subDays($index)->toDateString(),
                'flight_flightNumber' => 'ZZ'.(9001 + $index),
            ]);
            $facts = $this->normalizer->normalize($record, 'UTC')['attributes'];

            if ($facts === null) {
                throw new LogicException('The synthetic logbook record could not be normalized.');
            }

            $entry = LogbookEntry::factory()->for($user)->confirmed($facts)->create([
                'flight_date' => $record['flight_flightDate'],
                'pilot_flight_leg_id' => $index === 0 ? $leg->id : null,
            ]);

            if ($index < 3) {
                $originals[] = $record;
            }

            if ($index < 2) {
                LogbookSourceRecord::query()->create([
                    'user_id' => $user->id, 'source_format' => LogbookImport::FORMAT_LOGTEN_TAB,
                    'source_logbook' => self::SOURCE, 'external_key' => $record['flight_key'],
                    'logbook_entry_id' => $entry->id, 'logbook_entry_revision_id' => $entry->current_revision_id,
                    'fingerprint' => PreviewLogbookImport::fingerprint($facts),
                ]);
            }

            if ($index === 1) {
                $entry->forceFill(['draft' => [...LogbookEntryFields::fromRevision($entry->currentRevision()->firstOrFail()), 'total' => '2:00']])->save();
            }
        }

        foreach ([[LogbookEntryKind::Simulator, 7200], [LogbookEntryKind::Positioning, 1800], [LogbookEntryKind::Ground, 900]] as [$kind, $seconds]) {
            LogbookEntry::factory()->for($user)->confirmed([
                'kind' => $kind, 'carrier' => null, 'flight_number' => null, 'flight_designator' => null,
                'origin' => null, 'destination' => null, 'tail_number' => 'N000ZZ',
                'out_at' => null, 'in_at' => null, 'total_seconds' => $seconds,
            ])->create(['kind' => $kind]);
        }

        LogbookEntry::factory()->for($user)->create([
            'flight_date' => '2026-12-04',
            'draft' => [...LogbookEntryFields::blank(), 'kind' => 'flight', 'flight_date' => '2026-12-04', 'flight' => 'ZZ 9901'],
        ]);

        return $originals;
    }

    private function seedReleases(User $user, PilotFlightLeg $leg): void
    {
        $facts = [
            'carrier' => 'ZZ', 'flight_number' => '9001', 'flight_designator' => 'ZZ 9001',
            'origin' => 'AAA', 'destination' => 'BBB', 'tail_number' => 'N000ZZ',
            'trip_number' => 'ACCEPTANCE-1', 'estimated_departure_at' => '2026-12-03 07:50:00',
            'estimated_arrival_at' => '2026-12-03 08:50:00',
            'payload' => ['flight_plan_data' => ['identity' => ['flightNumber' => 'ZZ9001']]],
        ];
        FlightReleaseRevision::factory()->linkedTo($leg, false)->create([...$facts, 'recall_number' => '00001']);
        FlightReleaseRevision::factory()->linkedTo($leg)->create([...$facts, 'recall_number' => '00002']);
        FlightReleaseRevision::factory()->linkedTo($leg, false)->create([...$facts, 'trip_number' => 'ACCEPTANCE-OTHER', 'recall_number' => '00003']);
        FlightReleaseRevision::factory()->for($user)->create([
            ...$facts, 'flight_number' => '9999', 'flight_designator' => 'ZZ 9999',
            'origin' => 'DDD', 'destination' => 'EEE', 'trip_number' => 'ACCEPTANCE-UNMATCHED',
            'payload' => ['flight_plan_data' => ['identity' => ['flightNumber' => 'ZZ9999']]],
        ]);
    }

    /** @param list<array<string, string>> $originals */
    private function seedPreview(User $user, array $originals): void
    {
        $records = [];

        for ($index = 0; $index < 100; $index++) {
            $records[] = $this->record([
                'flight_key' => 'acceptance-new-'.$index, 'flight_flightDate' => '2026-12-05',
                'flight_flightNumber' => 'ZZ'.(7001 + $index),
            ]);
        }

        $records[] = $this->record([
            'flight_key' => 'acceptance-new-simulator', 'flight_type' => '3', 'flight_simulator' => '2.00',
            'flight_totalTime' => '', 'flight_actualDepartureTime' => '', 'flight_takeoffTime' => '',
            'flight_landingTime' => '', 'flight_actualArrivalTime' => '', 'flight_flightNumber' => '',
        ]);
        $records[] = $originals[0];
        $records[] = [...$originals[1], 'flight_totalTime' => '2.00'];
        $records[] = [...$originals[2], 'flight_key' => 'acceptance-possible-duplicate'];
        $records[] = $this->record(['flight_key' => 'acceptance-review', 'flight_legCount' => '2']);
        $records[] = $this->record(['flight_key' => 'acceptance-invalid', 'flight_flightDate' => 'not-a-date']);

        $path = tempnam(sys_get_temp_dir(), 'k4-acceptance-');

        if ($path === false) {
            throw new RuntimeException('Unable to create the synthetic preview file.');
        }

        try {
            $lines = [implode("\t", self::HEADERS)];

            foreach ($records as $record) {
                $lines[] = implode("\t", array_map(static fn (string $header): string => $record[$header], self::HEADERS));
            }

            if (file_put_contents($path, implode("\n", $lines)."\n") === false) {
                throw new RuntimeException('Unable to write the synthetic preview file.');
            }

            $this->preview->handle($user, $path, 'UTC', self::SOURCE);
        } finally {
            unlink($path);
        }
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function record(array $values): array
    {
        return [
            ...array_fill_keys(self::HEADERS, ''),
            'flight_flightDate' => '2026-12-03', 'flight_flightNumber' => 'ZZ7998',
            'flight_from' => 'AAA', 'flight_to' => 'BBB', 'aircraft_aircraftID' => 'N000ZZ',
            'aircraftType_type' => 'DEMO', 'flight_actualDepartureTime' => '08:00',
            'flight_takeoffTime' => '08:05', 'flight_landingTime' => '08:55',
            'flight_actualArrivalTime' => '09:00', 'flight_totalTime' => '1.00', 'flight_legCount' => '1',
            ...$values,
        ];
    }
}
