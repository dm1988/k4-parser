<?php

namespace Tests\Feature;

use App\Enums\ObservationDecision;
use App\Livewire\PilotSchedule;
use App\Livewire\ScheduleExtractor;
use App\Livewire\ScheduleImportReview;
use App\Models\BidPackage;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleImport;
use App\Models\ScheduleObservation;
use App\Models\User;
use App\Services\Infrastructure\EngineResultCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PilotScheduleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
    }

    #[TestWith(['schedule.index'])]
    #[TestWith(['schedule.calendar'])]
    #[TestWith(['flights.search'])]
    #[TestWith(['flights.search.suggestions'])]
    public function test_guests_are_redirected_to_login(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    public function test_pilots_outside_the_enabled_cohort_are_forbidden(): void
    {
        config(['features.pilot_schedule.for_all_users' => false]);
        $this->actingAs(User::factory()->create());

        $this->get(route('schedule.index'))->assertForbidden();
        $this->get(route('flights.search'))->assertForbidden();
        $this->getJson(route('flights.search.suggestions', ['q' => 'ANC']))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('schedule.index'))->assertOk();
    }

    public function test_disabled_feature_hides_routes_and_keeps_saved_records(): void
    {
        $leg = PilotFlightLeg::factory()->create();
        config(['features.pilot_schedule.enabled' => false]);

        $this->actingAs(User::query()->findOrFail($leg->user_id))->get(route('schedule.calendar'))->assertNotFound();

        $this->assertModelExists($leg);
    }

    public function test_schedule_without_extractor_access_hides_and_denies_direct_upload(): void
    {
        config(['features.schedule_extractor.enabled' => false]);
        $pilot = User::factory()->create();

        $this->actingAs($pilot)->get(route('schedule.index'))
            ->assertOk()
            ->assertDontSee('id="schedule-import-files"', escape: false);
        Livewire::actingAs($pilot)->test(ScheduleExtractor::class, ['reviewSchedule' => true])
            ->assertForbidden();
    }

    public function test_calendar_and_event_downloads_contain_only_the_owners_records(): void
    {
        $mine = PilotFlightLeg::factory()->create(['flight_designator' => 'K4 255']);
        $theirs = PilotFlightLeg::factory()->create(['flight_designator' => 'K4 999', 'flight_number' => '999']);
        $this->actingAs(User::query()->findOrFail($mine->user_id));

        $ics = $this->get(route('schedule.calendar'))->assertOk()->getContent();

        $this->assertStringContainsString($mine->calendar_uid, $ics);
        $this->assertStringNotContainsString($theirs->calendar_uid, $ics);
        $this->get(route('schedule.calendar.event', ['eventId' => $theirs->public_id]))->assertNotFound();
    }

    public function test_search_excludes_other_pilots_flights(): void
    {
        $mine = PilotFlightLeg::factory()->create();
        $theirs = PilotFlightLeg::factory()->create();

        $this->actingAs(User::query()->findOrFail($mine->user_id))
            ->get(route('flights.search', ['flight' => '255']))
            ->assertOk()
            ->assertSee('data-search-result="'.$mine->public_id.'"', false)
            ->assertDontSee($theirs->public_id);
    }

    public function test_another_pilots_review_item_cannot_be_resolved(): void
    {
        $owner = User::factory()->create();
        $observation = ScheduleObservation::factory()->for(ScheduleImport::factory()->for($owner), 'import')->create([
            'decision' => ObservationDecision::Pending,
            'payload' => ['subject' => 'leg', 'title' => 'K4 255', 'service_date' => '2026-12-03', 'starts_at' => '2026-12-03T15:00:00+00:00',
                'ends_at' => '2026-12-03T21:30:00+00:00', 'flight' => 'K4 255', 'origin' => 'ANC', 'destination' => 'YHM', 'participation' => 'operating'],
        ]);

        Livewire::actingAs(User::factory()->create())->test(PilotSchedule::class)
            ->call('resolve', $observation->id, 'new')
            ->assertNotFound();

        $this->assertSame(ObservationDecision::Pending, $observation->fresh()->decision);
        $this->assertSame(0, PilotFlightLeg::query()->count());
    }

    public function test_roster_evidence_is_readable_only_by_the_pilot_who_extracted_it(): void
    {
        config(['features.schedule_extractor.for_all_users' => true]);
        $owner = User::factory()->create();
        $this->actingAs($owner);
        app(EngineResultCache::class)->putEvidence('01JTESTEVIDENCEOWNER000001', ['events' => [], 'failed_file_count' => 0, 'source' => 'text']);

        Livewire::actingAs(User::factory()->create())->test(ScheduleImportReview::class, ['parseKey' => '01JTESTEVIDENCEOWNER000001'])
            ->assertSee('This extraction has expired or belongs to another session')
            ->call('apply')
            ->assertHasErrors('preview');

        $this->assertSame(0, ScheduleImport::query()->count());
    }

    public function test_bid_line_import_requires_crew_bids_access(): void
    {
        $package = BidPackage::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('schedule.imports.bid-line', ['package' => $package->id, 'line' => 'F1']))
            ->assertForbidden();
    }

    public function test_deleting_the_account_removes_the_personal_schedule(): void
    {
        $leg = PilotFlightLeg::factory()->create();
        $import = ScheduleImport::factory()->create(['user_id' => $leg->user_id]);

        User::query()->findOrFail($leg->user_id)->delete();

        $this->assertModelMissing($leg);
        $this->assertModelMissing($import);
    }
}
