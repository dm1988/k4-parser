<?php

namespace Tests\Feature;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Livewire\PilotSchedule;
use App\Livewire\ScheduleEntryDetails;
use App\Livewire\ScheduleImportReview;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\Infrastructure\AirportCodeCache;
use App\Services\Infrastructure\EngineResultCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SavedEventCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.pilot_schedule.for_all_users' => true, 'features.schedule_extractor.enabled' => true,
            'features.schedule_extractor.duty_export_for_all_users' => true]);
        Http::fake(['*' => Http::response([], 404)]);
        $this->actingAs(User::factory()->create());
    }

    public function test_saved_card_survives_cache_expiry_and_a_sparse_repeat_import(): void
    {
        $leg = $this->saveFlight();
        $this->assertStringNotContainsString('Example Pilot', $leg->currentObservation->getRawOriginal('payload'));
        $this->assertArrayNotHasKey('employee_id', $leg->currentObservation->payload['details']['crew'][0]);
        $this->saveFlight(false);
        Cache::flush();
        $url = route('schedule.calendar.duty', $leg->public_id);
        Livewire::test(PilotSchedule::class)->set('month', '2026-12')->assertDontSee('Example Pilot');
        $details = $this->details('leg:'.$leg->public_id);
        foreach (['Example Pilot', 'FO', '77X', 'N775CK', 'Dec 30 01:50', 'Dec 29 23:50', 'FlightAware', $url] as $text) {
            $this->assertStringContainsString($text, $details);
        }
        $this->assertStringNotContainsString('parse_key', $details);
        $this->assertStringNotContainsString('private-id', $details);

        $ics = $this->get($url)->assertOk()->assertDownload()->getContent();
        $this->assertStringContainsString('DTSTART:20261229T145000Z', $ics);
        $this->assertStringContainsString('DTEND:20261229T212000Z', $ics);
        $this->assertStringContainsString('UID:duty-'.$leg->calendar_uid, $ics);
        $leg->update(['scheduled_departure_at' => '2026-12-29 17:00']);
        $this->get($url)->assertNotFound();
        $details = $this->details('leg:'.$leg->public_id);
        $this->assertStringContainsString('1700 Z', $details);
        $this->assertStringNotContainsString('Dec 30 01:50', $details);
        $this->assertStringNotContainsString('Download duty .ics', $details);
    }

    public function test_details_and_duty_are_private_and_duty_permission_is_enforced(): void
    {
        $leg = $this->saveFlight();
        $url = route('schedule.calendar.duty', $leg->public_id);
        config(['features.schedule_extractor.duty_export_for_all_users' => false]);
        $this->get($url)->assertForbidden();
        $details = $this->details('leg:'.$leg->public_id);
        $this->assertStringContainsString('Example Pilot', $details);
        $this->assertStringNotContainsString('Download duty .ics', $details);
        config(['features.schedule_extractor.duty_export_for_all_users' => true]);
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        Livewire::test(ScheduleEntryDetails::class)->call('show', 'leg:'.$leg->public_id)->assertNotFound();
    }

    #[TestWith(['leg:not-a-reference'])]
    #[TestWith(['user:01kdexample0000000000000000'])]
    public function test_details_reject_a_malformed_reference(string $reference): void
    {
        Livewire::test(ScheduleEntryDetails::class)->call('show', $reference)->assertNotFound();
    }

    public function test_details_are_forbidden_once_schedule_access_is_removed(): void
    {
        $leg = $this->saveFlight();
        $component = Livewire::test(ScheduleEntryDetails::class);
        config(['features.pilot_schedule.for_all_users' => false]);

        $component->call('show', 'leg:'.$leg->public_id)->assertForbidden();
    }

    public function test_opening_details_does_not_load_the_month(): void
    {
        $leg = $this->saveFlight();
        $component = Livewire::test(ScheduleEntryDetails::class);
        DB::enableQueryLog();

        $component->call('show', 'leg:'.$leg->public_id)->assertOk();

        $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
        $this->assertStringContainsString('"public_id" = ?', $queries);
        $this->assertStringNotContainsString('"service_date" between', $queries);
    }

    public function test_opening_details_uses_cached_airports_without_requesting_missing_airports(): void
    {
        $leg = $this->saveFlight();
        $cache = app(AirportCodeCache::class);
        $cache->put(AirportResolution::found('ICN', new AirportData(
            'RKSI', 'ICN', 'Incheon International Airport', 'Incheon', null, 'South Korea',
        )));

        $details = $this->details('leg:'.$leg->public_id);

        $this->assertStringContainsString('Incheon International Airport', $details);
        $this->assertStringContainsString('HKG', $details);
        $this->assertNull($cache->get('HKG'));
        Http::assertNothingSent();
    }

    public function test_details_are_fresh_after_a_correction(): void
    {
        $leg = $this->saveFlight();
        $reference = 'leg:'.$leg->public_id;
        $this->assertStringContainsString('N775CK', $this->details($reference));

        Livewire::test(PilotSchedule::class)->set('month', '2026-12')->call('edit', $reference)
            ->set('correction.tail_number', 'N773CK')->call('saveCorrection')
            ->assertHasNoErrors()->assertDispatched('schedule-changed');

        $details = $this->details($reference);
        $this->assertStringContainsString('N773CK', $details);
        $this->assertStringNotContainsString('N775CK', $details);
    }

    public function test_linked_duty_uses_its_saved_calendar_identity_and_bounds(): void
    {
        $pilot = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($pilot)->create();
        $leg = PilotFlightLeg::factory()->for($pilot)->create(['schedule_activity_id' => $duty->id]);
        $url = route('schedule.calendar.duty', $leg->public_id);
        $ics = $this->actingAs($pilot)->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('UID:'.$duty->calendar_uid, $ics);
        $this->assertStringContainsString('DTSTART:20261203T140000Z', $ics);
        $duty->update(['ends_at' => '2026-12-03 16:00']);
        $this->get($url)->assertNotFound();
    }

    public function test_activity_details_show_hotel_and_crew_without_requiring_a_flight(): void
    {
        $this->saveRoster(['type' => 'layover', 'start' => '2026-12-29T12:00:00Z', 'end' => '2026-12-30T14:00:00Z',
            'metadata' => ['station' => 'HKG', 'hotel' => 'Airport Hotel', 'crew' => [['name' => 'Example Captain', 'role' => 'CP']]]]);
        $activity = ScheduleActivity::query()->sole();
        $details = $this->details('activity:'.$activity->public_id);
        foreach (['2026-12-29 · 12:00Z – Dec 30 14:00Z', 'Airport Hotel', '26:00h', 'Example Captain'] as $text) {
            $this->assertStringContainsString($text, $details);
        }
        $this->assertStringNotContainsString('Download duty .ics', $details);
    }

    private function details(string $reference): string
    {
        return Livewire::test(ScheduleEntryDetails::class)->call('show', $reference)->assertOk()->effects['returns'][0];
    }

    private function saveFlight(bool $rich = true): PilotFlightLeg
    {
        $this->saveRoster(['type' => 'flight', 'start' => '2026-12-29T16:50:00Z', 'end' => '2026-12-29T20:50:00Z',
            'metadata' => ['flight_number' => 'CKS 242', 'origin' => 'ICN', 'destination' => 'HKG', 'tail_number' => 'N775CK',
                ...($rich ? ['aircraft' => '77X', 'position' => 'FO', 'crew_count' => 1, 'operating_crew_count' => 1,
                    'crew' => [['name' => 'Example Pilot', 'role' => 'FO', 'employee_id' => 'private-id']],
                    'leg_local_start' => 'Dec 30 01:50', 'leg_local_end' => 'Dec 30 04:50',
                    'duty_local_start' => 'Dec 29 23:50', 'duty_local_end' => 'Dec 30 05:20'] : []),
            ]]);

        return PilotFlightLeg::query()->sole();
    }

    /** @param array<string,mixed> $event */
    private function saveRoster(array $event): void
    {
        $key = (string) Str::ulid();
        app(EngineResultCache::class)->putEvidence($key, ['source' => 'image', 'failed_file_count' => 0, 'events' => [$event]]);
        Livewire::test(ScheduleImportReview::class, ['parseKey' => $key])->call('apply')->assertHasNoErrors();
    }
}
