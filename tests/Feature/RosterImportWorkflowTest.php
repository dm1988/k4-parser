<?php

namespace Tests\Feature;

use App\Enums\ImportCompleteness;
use App\Enums\ObservationDecision;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Exceptions\ExtractSourceResolutionException;
use App\Livewire\RosterImportQueuePanel;
use App\Livewire\ScheduleExtractor;
use App\Livewire\ScheduleImportReceipt;
use App\Livewire\ScheduleImportReview;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\User;
use App\Services\Clients\AirportLookupClient;
use App\Services\Infrastructure\RosterImportQueue;
use App\Services\Schedule\ScheduleInputResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RosterImportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const string DECEMBER_ROWS = "09 Wed06:10\tFO  256ANCHKG09:33 21:1077V\n12 Sat\tFO   R1ANC 10:00 20:00";

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true, 'features.schedule_extractor.for_all_users' => true]);
        $this->mock(AirportLookupClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('lookupByIataOrFail')->andReturnNull();
            $mock->shouldReceive('lookupByIcaoOrFail')->andReturnNull();
        });
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_saving_a_roster_shows_a_receipt_that_leads_to_a_fresh_upload(): void
    {
        $this->upload(['dec.pdf' => $this->roster(self::DECEMBER_ROWS)]);

        $this->review('dec.pdf')->call('apply')->assertHasNoErrors()
            ->assertRedirect(route('schedule.imports.receipt', ['import' => $this->user->scheduleImports()->sole()->public_id]));

        $this->get(route('schedule.imports.receipt', ['import' => $this->user->scheduleImports()->sole()->public_id]))
            ->assertOk()
            ->assertSeeInOrder(['Import another roster', 'View updated schedule', 'Roster · PDF · dec.pdf', 'Dec 9, 2026 – Dec 12, 2026', 'Added · 2'])
            ->assertSee('href="'.route('schedule.imports.create').'"', false);
        $this->get(route('schedule.imports.create'))->assertOk()
            ->assertSee('id="schedule-import-files"', false)->assertSee('Choose files')->assertDontSee('Choose more files');
    }

    public function test_a_receipt_belongs_to_its_owner(): void
    {
        $import = ScheduleImport::factory()->create();

        $this->get(route('schedule.imports.receipt', ['import' => $import->public_id]))->assertNotFound();
    }

    public function test_the_review_separates_the_printed_period_from_the_assignment_dates(): void
    {
        $this->upload(['dec.pdf' => $this->roster(self::DECEMBER_ROWS)]);

        $this->review('dec.pdf')
            ->assertSet('complete', false)
            ->assertSeeInOrder(['Roster period printed in the file', 'Dec 1, 2026 – Dec 31, 2026', 'Assignments found', 'Dec 9, 2026 – Dec 12, 2026']);
    }

    public function test_a_complete_roster_offers_cancellations_across_its_printed_period_only(): void
    {
        [$before, $omitted, $kept, $after] = array_map(fn (string $day): PilotFlightLeg => $this->savedLeg($day), ['2026-11-30', '2026-12-02', '2026-12-28', '2027-01-01']);
        $this->upload(['dec.pdf' => $this->roster(self::DECEMBER_ROWS)]);

        $review = $this->review('dec.pdf')->assertDontSee('Not in this source')->set('complete', true);

        $this->assertSame(['leg:'.$omitted->public_id, 'leg:'.$kept->public_id], array_column($review->viewData('preview')->cancellations, 'decision'));
        $review->set('removals', ['leg:'.$omitted->public_id])->call('apply')->assertHasNoErrors();
        $this->assertSame(ScheduleDisposition::Cancelled, $omitted->fresh()->disposition);
        foreach ([$before, $kept, $after] as $leg) {
            $this->assertSame(ScheduleDisposition::Scheduled, $leg->fresh()->disposition);
        }
        $import = $this->user->scheduleImports()->sole();
        $this->assertSame(['2026-12-01', '2026-12-31'], [$import->coverage_starts_on->toDateString(), $import->coverage_ends_on->toDateString()]);
        Livewire::test(ScheduleImportReceipt::class, ['import' => $import->public_id])->assertSeeInOrder(['Cancelled · 1', 'K4 255 ANC–YHM · Dec 2 15:00Z']);
    }

    #[TestWith(['', 'missing', 'Not shown in this file.'])]
    #[TestWith(["01Nov-30Nov2026\tJan - Nov", 'conflicting', 'do not include the planning period December 2026'])]
    #[TestWith(["01Dec-31Dec2026\tJan - Dec\n01Dec-15Dec2026\tJan - Dec", 'conflicting', 'prints more than one period'])]
    #[TestWith(['Block time	58:01', 'unclear', 'names December 2026 as its planning period but prints no dates'])]
    public function test_an_unclear_period_needs_confirmed_dates_before_cancellations(string $footer, string $status, string $message): void
    {
        $omitted = $this->savedLeg('2026-12-10');
        $this->savedLeg('2026-12-20');
        $this->upload(['dec.pdf' => $this->roster(self::DECEMBER_ROWS, footer: $footer, planningPeriod: $status !== 'missing')]);

        $review = $this->review('dec.pdf')->assertSeeHtml('data-roster-period="'.$status.'"')->assertSee($message)
            ->set('complete', true)->assertDontSee('Not in this source')
            ->set('coverageFrom', '2026-12-09')->assertDontSee('Not in this source')
            ->set('coverageUntil', '2026-12-01')->assertDontSee('Not in this source')
            ->set('coverageUntil', '2026-12-12');

        $this->assertSame(['leg:'.$omitted->public_id], array_column($review->viewData('preview')->cancellations, 'decision'));
    }

    public function test_a_missing_page_leaves_absent_assignments_alone(): void
    {
        $saved = $this->savedLeg('2026-12-20');
        $this->upload(['dec.pdf' => $this->roster(self::DECEMBER_ROWS, pages: '1 (  2)')]);

        $this->review('dec.pdf')->assertSee('Page 2 of 2 is missing from this file')
            ->assertDontSee('This upload is my complete schedule')
            ->set('complete', true)->assertDontSee('Not in this source')
            ->call('apply')->assertHasNoErrors();

        $this->assertSame(ScheduleDisposition::Scheduled, $saved->fresh()->disposition);
        $this->assertSame(ImportCompleteness::Partial, $this->user->scheduleImports()->sole()->completeness);
    }

    public function test_a_report_that_moves_to_the_previous_day_comes_first_with_both_dates(): void
    {
        $this->upload(['old.pdf' => $this->roster("16 Wed00:30\tFO  240ICNHKG02:54 07:0077X\n20 Sun10:00\tFO  256ANCHKG12:00 23:0077V")]);
        $this->review('old.pdf')->call('apply')->assertHasNoErrors();
        $this->upload(['new.pdf' => $this->roster("15 Tue23:50\tFO  OFF\n23:50\n16 Wed\tFO  240ICNHKG02:54 07:0077X\n20 Sun10:00\tFO  256ANCHKG13:00 23:0077V")]);

        $review = $this->review('new.pdf');
        $review->assertSeeInOrder([
            'Report time changes · 1', '240 ICN–HKG', 'Wed Dec 16, 2026 00:30 UTC', 'Tue Dec 15, 2026 23:50 UTC', 'Moves to the previous day',
            'Other changes · 1', '256 ANC–HKG', 'Sun Dec 20, 2026 12:00 UTC', 'Sun Dec 20, 2026 13:00 UTC',
        ]);
        $review->call('apply')->assertHasNoErrors();

        $import = $this->user->scheduleImports()->latest('id')->first();
        Livewire::test(ScheduleImportReceipt::class, ['import' => $import->public_id])->assertSee('Report Dec 16 00:30 → Dec 15 23:50 UTC');
    }

    public function test_differing_reserve_codes_wait_for_review_and_keep_both_records(): void
    {
        $saved = ScheduleActivity::factory()->for($this->user)->create([
            'kind' => ScheduleActivityKind::Reserve, 'starts_at' => '2026-12-12 08:00:00', 'ends_at' => '2026-12-12 18:00:00', 'service_date' => '2026-12-12',
            'details' => ['title' => 'FDR1 ANC', 'activity_code' => 'FDR1'],
        ]);
        $this->upload(['dec.pdf' => $this->roster(self::DECEMBER_ROWS)]);

        $review = $this->review('dec.pdf');
        $review->assertSeeInOrder(['Needs review · 1', 'R1 in this file, FDR1 on your schedule', 'Code R1', '10:00 – 20:00 UTC', 'Code FDR1', '08:00 – 18:00 UTC']);
        $review->set('decisions', [$review->viewData('preview')->undecided[0]['key'] => 'new'])->call('apply')->assertHasNoErrors();

        $this->assertSame('2026-12-12 08:00', $saved->fresh()->starts_at->format('Y-m-d H:i'));
        $this->assertSame(['FDR1', 'R1'], $this->user->scheduleActivities()->orderBy('starts_at')->get()->pluck('details.activity_code')->all());
    }

    public function test_two_months_uploaded_together_are_reviewed_and_saved_separately(): void
    {
        $this->upload([
            'dec.pdf' => $this->roster(self::DECEMBER_ROWS, created: '29Dec2026 03:13'),
            'nov.pdf' => $this->roster("03 Tue08:00\tFO  300ANCNRT10:00 17:0077X", 'November 2026', "01Nov-30Nov2026\tJan - Nov", created: '28Oct2026 03:13'),
        ])->assertRedirect(route('schedule.imports.roster', ['parseKey' => $this->parseKey('nov.pdf')]));

        $this->review('nov.pdf')->assertSee('300 ANC–NRT')->assertDontSee('256 ANC–HKG')->call('apply')->assertHasNoErrors();
        [$november] = $this->user->scheduleImports()->get()->all();
        $this->get(route('schedule.imports.receipt', ['import' => $november->public_id]))->assertOk()
            ->assertSee('Review next: dec.pdf')->assertSee(route('schedule.imports.roster', ['parseKey' => $this->parseKey('dec.pdf')]), false);
        $this->review('dec.pdf')->assertSet('decisions', [])->assertSet('complete', false)->call('apply')->assertHasNoErrors();

        $december = $this->user->scheduleImports()->latest('id')->first();
        $this->assertSame(3, $this->user->pilotFlightLegs()->count() + $this->user->scheduleActivities()->count());
        $this->get(route('schedule.imports.receipt', ['import' => $december->public_id]))->assertOk()
            ->assertSee(route('schedule.imports.receipt', ['import' => $november->public_id]), false)->assertDontSee('Review next');
    }

    public function test_overlapping_revisions_open_oldest_first_and_the_second_preview_reflects_the_first_save(): void
    {
        $this->upload([
            'revised.pdf' => $this->roster("09 Wed05:10\tFO  256ANCHKG08:33 20:1077V", created: '08Dec2026 10:00'),
            'original.pdf' => $this->roster("09 Wed06:10\tFO  256ANCHKG09:33 21:1077V", created: '01Dec2026 10:00'),
        ])->assertRedirect(route('schedule.imports.roster', ['parseKey' => $this->parseKey('original.pdf')]));
        $openedEarly = $this->review('revised.pdf')->assertSee('New assignments · 1');

        $this->review('original.pdf')->call('apply')->assertHasNoErrors();

        $openedEarly->call('apply')->assertHasErrors('preview')->assertSee('Your schedule changed after this preview was prepared');
        $this->assertSame(
            ['label' => 'Report', 'before' => 'Wed Dec 9, 2026 06:10 UTC', 'after' => 'Wed Dec 9, 2026 05:10 UTC', 'shift' => null],
            $openedEarly->viewData('preview')->reportChanges[0]['times'][0],
        );
        $openedEarly->call('apply')->assertHasNoErrors();
        $this->assertSame('2026-12-09 08:33', $this->user->pilotFlightLegs()->sole()->scheduled_departure_at->format('Y-m-d H:i'));
        $this->assertSame([['created'], ['updated']], $this->user->scheduleImports()->orderBy('id')->get()->map(fn (ScheduleImport $import): array => array_column($import->changes, 'outcome'))->all());
    }

    public function test_a_roster_that_cannot_be_read_does_not_stop_the_other(): void
    {
        $this->upload(['broken.pdf' => null, 'dec.pdf' => $this->roster(self::DECEMBER_ROWS)])
            ->assertRedirect(route('schedule.imports.roster', ['parseKey' => $this->parseKey('dec.pdf')]));

        $this->review('dec.pdf')->assertSee('This upload is my complete schedule');
        Livewire::test(RosterImportQueuePanel::class, ['current' => $this->parseKey('dec.pdf')])
            ->assertSee('broken.pdf')->assertSee('Not imported. No readable text was found in the PDF.');
    }

    public function test_reimporting_the_same_roster_is_recognised_and_changes_nothing(): void
    {
        $this->upload(['dec.pdf' => $this->roster(self::DECEMBER_ROWS)]);
        $this->review('dec.pdf')->call('apply')->assertHasNoErrors();
        $this->upload(['copy.pdf' => $this->roster(self::DECEMBER_ROWS)]);

        $this->review('copy.pdf')->assertSee('This source was already saved')->assertDontSee('data-apply-schedule-import', false);

        $this->assertDatabaseCount('schedule_imports', 1);
    }

    public function test_screenshots_of_one_roster_produce_one_review_that_names_each_file(): void
    {
        $this->upload(['page-one.png' => $this->roster("09 Wed06:10\tFO  256ANCHKG09:33 21:1077V"), 'page-two.png' => $this->roster("12 Sat\tFO   R1ANC 10:00 20:00")]);

        $this->assertCount(1, app(RosterImportQueue::class)->waiting());
        $review = $this->review('2 screenshots');
        $this->assertSame([['256 ANC–HKG', 'page-one.png'], ['R1 ANC', 'page-two.png']], array_map(
            static fn (array $record): array => [str_replace('CKS ', '', $record['title']), $record['source']],
            $review->viewData('preview')->additions,
        ));
        $review->call('apply')->assertHasNoErrors();
        $this->assertDatabaseCount('schedule_imports', 1);
        $this->assertSame(0, $this->user->scheduleImports()->sole()->observations()->where('decision', ObservationDecision::Pending)->count());
    }

    public function test_pdfs_and_screenshots_cannot_be_uploaded_together(): void
    {
        Livewire::test(ScheduleExtractor::class, ['reviewSchedule' => true])
            ->set('files', [UploadedFile::fake()->create('dec.pdf', 10, 'application/pdf'), UploadedFile::fake()->image('page.png')])
            ->call('extractRoster')
            ->assertHasErrors('files')->assertSee('Upload roster PDFs and screenshots separately.')->assertNoRedirect();
    }

    /**
     * Upload files whose text the real roster parser reads. A null text cannot be read.
     *
     * @param  array<string, ?string>  $texts  Roster text keyed by filename.
     */
    private function upload(array $texts): Testable
    {
        $this->mock(ScheduleInputResolver::class, function (MockInterface $mock) use ($texts): void {
            $mock->shouldReceive('resolve')->times(count($texts))->andReturnUsing(function (UploadedFile $file) use ($texts): array {
                $text = $texts[$file->getClientOriginalName()] ?? throw ExtractSourceResolutionException::forFile('No readable text was found in the PDF.');

                return ['source' => str_ends_with($file->getClientOriginalName(), '.pdf') ? 'pdf' : 'image', 'document_type' => 'published_roster', 'file' => null, 'mime' => null, 'raw_text' => $text, 'meta' => null];
            });
        });
        $isPdf = str_ends_with((string) array_key_first($texts), '.pdf');
        $component = Livewire::test(ScheduleExtractor::class, ['reviewSchedule' => true])->set('files', array_map(
            static fn (string $name): UploadedFile => $isPdf ? UploadedFile::fake()->create($name, 10, 'application/pdf') : UploadedFile::fake()->image($name),
            array_keys($texts),
        ));

        return $isPdf ? $component : $component->call('extractRoster');
    }

    private function parseKey(string $filename): string
    {
        return (string) array_column(app(RosterImportQueue::class)->entries(), 'parse_key', 'filename')[$filename];
    }

    private function review(string $filename): Testable
    {
        return Livewire::test(ScheduleImportReview::class, ['parseKey' => $this->parseKey($filename)]);
    }

    private function savedLeg(string $day): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->for($this->user)->create([
            'service_date' => $day, 'scheduled_departure_at' => $day.' 15:00:00', 'scheduled_arrival_at' => $day.' 21:30:00',
        ]);
    }

    private function roster(string $rows, string $month = 'December 2026', string $footer = "01Dec-31Dec2026\tJan - Dec", string $created = '01Dec2026 03:13', string $pages = '1 (  1)', bool $planningPeriod = true): string
    {
        return implode("\n", array_filter([
            'Published Roster',
            $planningPeriod ? "Planning period:{$month}Fleet:All fleetsRank:All ranks" : '',
            $rows,
            $footer,
            "Created {$created} (UTC) by 10001\t  {$pages}",
        ]));
    }
}
