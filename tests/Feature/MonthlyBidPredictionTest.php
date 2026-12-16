<?php

namespace Tests\Feature;

use App\Models\BidPackage;
use App\Models\CrewBidSnapshot;
use App\Models\PilotSeniorityList;
use App\Models\User;
use App\Services\CrewBids\BidPredictionHistory;
use App\Services\CrewBids\MonthlyBidList;
use App\Services\CrewBids\PredictCrewBidLines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class MonthlyBidPredictionTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_checks_fleet_and_month_and_separates_unknown_seniors_from_outstanding_bids(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bid');
        try {
            $archive = new ZipArchive;
            $archive->open($path, ZipArchive::OVERWRITE);
            $archive->addFromString('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="747" r:id="id1"/><sheet name="777" r:id="id2"/></sheets></workbook>');
            $archive->addFromString('xl/_rels/workbook.xml.rels', '<Relationships><Relationship Id="id2" Target="worksheets/sheet2.xml"/></Relationships>');
            $archive->addFromString('xl/worksheets/sheet2.xml', '<worksheet><sheetData>
            <row><c r="A1"><v>777 Bidding Seniority - November 2026</v></c></row>
            <row><c r="A2"><v>1</v></c><c r="B2"><v>Captain First</v></c><c r="C2"><v>1</v></c><c r="D2"><v>Example Avery</v></c><c r="M2"><v>FO CQ SCHEDULED</v></c></row>
            <row><c r="C3"><v>2</v></c><c r="D3"><v>Unknown Name</v></c><c r="M3"><v>Other Pilot</v></c></row>
            <row><c r="C4"><v>3</v></c><c r="D4"><v>Sample Morgan</v></c></row>
            <row><c r="C5"><v>4</v></c><c r="D5"><v>Demo Casey</v></c></row>
            </sheetData></worksheet>');
            $archive->close();
            $command = "crew-bids:import-monthly-list $path 2026-11 777";
            $this->artisan($command.' --dry-run')->assertSuccessful();
            $this->assertDatabaseCount('monthly_bid_lists', 0);
            $this->artisan($command)->assertSuccessful();
            $encrypted = DB::table('monthly_bid_lists')->value('roster');
            $this->assertStringNotContainsString('Avery', $encrypted);
            $this->artisan("crew-bids:import-monthly-list $path 2026-12 777")->assertFailed();
            $this->artisan("crew-bids:import-monthly-list $path 2026-11 747")->assertFailed();
            $this->assertSame($encrypted, DB::table('monthly_bid_lists')->sole()->roster);
        } finally {
            unlink($path);
        }
        $package = BidPackage::factory()->create();
        $list = PilotSeniorityList::factory()->create();
        $bidders = CrewBidSnapshot::factory()->make()->bidders;
        $bidders[910002]['numbers'] = [];
        $lists = app(MonthlyBidList::class);
        $this->assertSame(['rank' => 4, 'total' => 4, 'submitted' => 1, 'outstanding' => 1, 'unresolved' => 1, 'special' => 1, 'conflicts' => 0], $lists->coverage($package, 'FO', $list, '910003', $bidders));
        $this->assertNull($lists->coverage($package, 'CA', $list, '910003', $bidders));
        $pilots = $list->pilots;
        $pilots[900000]['name'] = 'Demo, Casey Other';
        $list->pilots = $pilots;
        $this->assertNull($lists->coverage($package, 'FO', $list, '910003', $bidders));
    }

    public function test_changed_senior_bids_move_the_hold_to_reserve_and_history_is_private_and_expires(): void
    {
        $package = BidPackage::factory()->create();
        $user = User::factory()->crewBidsAccess()->create();
        $user->forceFill(['crew_bid_employee_number' => '910003', 'crew_bid_employee_verified_at' => now()])->save();
        PilotSeniorityList::factory()->create();
        $snapshot = CrewBidSnapshot::factory()->create();
        $bidders = $snapshot->bidders;
        $bidders[910002]['numbers'] = [];
        $snapshot->bidders = $bidders;
        $service = app(PredictCrewBidLines::class);
        $first = $service->forUser($package, $snapshot, 'FO', $user, []);
        $this->assertSame('F1', $first['likely']);
        $this->assertSame(['Only one position remains after senior bids.', 'This is your last selected flying line.', 'Only reserve fallbacks remain: R2.'], $first['warnings']);
        $second = $service->forUser($package, $snapshot->fresh(), 'FO', $user, []);
        $this->assertSame('R2', $second['likely']);
        $this->assertSame(['F1 → R2', 'Senior bids · 1 new, 0 revised, 0 removed'], $second['changes']);
        $this->assertSame($second['changes'], $service->forUser($package, $snapshot->fresh(), 'FO', $user, [])['changes']);
        $this->assertDatabaseCount('bid_projection_history', 2);
        $this->assertStringNotContainsString('910003', DB::table('bid_projection_history')->value('payload'));
        $other = User::factory()->create(['crew_bid_employee_number' => '900000', 'crew_bid_employee_verified_at' => now()]);
        $this->assertSame([], $service->forUser($package, $snapshot->fresh(), 'FO', $other, ['R2'])['changes']);
        $this->travel(91)->days();
        app(BidPredictionHistory::class)->prune();
        $this->assertDatabaseCount('bid_projection_history', 0);
    }

    public function test_full_choices_are_distinct_from_unresolved_or_empty_orders(): void
    {
        $package = BidPackage::factory()->create();
        $snapshot = CrewBidSnapshot::factory()->create();
        $service = app(PredictCrewBidLines::class);
        $full = $service->predict($package, $snapshot, 'FO', '910003', ['F1']);
        $this->assertTrue($full['exhausted']);
        $this->assertFalse($service->predict($package, $snapshot, 'FO', '910003', ['F99'])['exhausted']);
        $bidders = $snapshot->bidders;
        $bidders[910003]['numbers'] = [];
        $snapshot->bidders = $bidders;
        $this->assertFalse($service->predict($package, $snapshot, 'FO', '910003', [])['exhausted']);
    }
}
