<?php

namespace Tests\Feature;

use App\Enums\LogbookImportOutcome;
use App\Enums\LogbookImportStatus;
use App\Livewire\Logbook;
use App\Livewire\LogbookImportReview;
use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntry;
use App\Models\LogbookImport;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Logbook\LogbookTotals;
use Database\Seeders\PilotFlightAcceptanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SeedPilotFlightAcceptanceCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_prepares_a_disposable_owner_without_changing_other_records_or_account_access(): void
    {
        $this->freezeTime();
        $user = User::factory()->admin()->create(['email' => 'acceptance@example.test']);
        $account = $user->fresh()->getRawOriginal();
        $other = LogbookEntry::factory()->confirmed(['total_seconds' => 5400])->create();
        $otherFacts = $other->currentRevision->fresh()->getRawOriginal();

        $this->artisan('pilot:seed-acceptance', ['email' => $user->email])->assertSuccessful();

        $this->assertSame($account, $user->fresh()->getRawOriginal());
        $this->assertSame($otherFacts, $other->currentRevision->fresh()->getRawOriginal());
        $this->assertSame(55, $user->logbookEntries()->count());
        $this->assertSame(2, $user->pilotFlightLegs()->count());
        $this->assertSame(4, $user->flightReleaseRevisions()->count());
        $this->assertSame(1, $user->flightReleaseRevisions()->whereNotNull('selected_for_leg_id')->count());
        $this->assertSame(1, $user->logbookImports()->count());
        $this->assertSame([
            'flight' => 183600, 'simulator' => 7200, 'positioning' => 1800, 'ground' => 900,
        ], array_map(static fn (array $total): ?int => $total['durations']['total_seconds'], app(LogbookTotals::class)->forUser($user)));

        $import = $user->logbookImports()->sole();
        $this->assertSame(106, $import->record_count);
        $this->assertSame(['new' => 101, 'duplicate' => 1, 'changed' => 1, 'possible_match' => 1, 'needs_review' => 1, 'invalid' => 1], $import->summary['preview']);
        $this->assertSame(LogbookImportStatus::Preview, $import->status);
        $this->assertSame(0, $import->rows()->whereNotNull('applied_at')->count());

        $this->artisan('pilot:seed-acceptance', ['email' => $user->email])
            ->expectsOutput('The account already has lifecycle data. Use a separate empty .test account; nothing was changed.')
            ->assertFailed();
        $this->assertSame(55, $user->logbookEntries()->count());
        $this->assertSame(106, $import->rows()->count());
    }

    public function test_preview_selection_filters_and_pagination_leave_the_import_unapplied(): void
    {
        $user = $this->seededUser();
        $import = $user->logbookImports()->sole();
        $simulator = $import->rows()->where('record_number', 101)->sole();

        Livewire::actingAs($user)->test(LogbookImportReview::class, ['import' => $import->public_id])
            ->assertSee('Selected · 101')
            ->assertSee('Flight 100 · 100:00')
            ->assertSee('Simulator 1 · 2:00')
            ->call('setPage', 2)
            ->assertViewHas('rows', fn ($rows): bool => $rows->currentPage() === 2 && $rows->count() === 6)
            ->set('show', 'needs_review')
            ->assertViewHas('rows', fn ($rows): bool => $rows->currentPage() === 1 && $rows->count() === 1)
            ->assertSee('The record covers more than one leg')
            ->set('show', 'invalid')
            ->assertSee('The flight date is missing or is not YYYY-MM-DD.')
            ->set('show', '')
            ->call('clearSelection')
            ->assertSet('selected', [])
            ->assertSee('Nothing selected.')
            ->call('selectOutcome', 'new')
            ->call('selectOutcome', 'changed')
            ->assertSee('Selected · 102')
            ->assertSee('Flight 101 · 102:00')
            ->call('selectOutcome', 'possible_match')
            ->assertSee('Selected · 103')
            ->assertSee('Flight 102 · 103:00')
            ->set('selected', [$simulator->id])
            ->assertSet('selected', [$simulator->id])
            ->assertSee('Simulator 1 · 2:00')
            ->call('clearSelection')
            ->assertSet('selected', []);

        $this->assertSame(LogbookImportStatus::Preview, $import->fresh()->status);
        $this->assertSame(0, $import->rows()->whereNotNull('applied_at')->count());
        $this->assertSame(55, $user->logbookEntries()->count());
        $this->assertSame(LogbookImportOutcome::New, $simulator->outcome);
    }

    public function test_prepared_logbook_totals_pagination_preview_links_and_linked_search_are_usable(): void
    {
        $user = $this->seededUser();
        $import = $user->logbookImports()->sole();

        Livewire::actingAs($user)->test(Logbook::class)
            ->assertSee('51:00')
            ->assertSee('Simulator')
            ->assertSee('Positioning')
            ->assertSee('Ground')
            ->call('setPage', 2)
            ->assertViewHas('entries', fn ($entries): bool => $entries->currentPage() === 2 && $entries->count() === 5)
            ->set('kind', 'simulator')
            ->assertViewHas('entries', fn ($entries): bool => $entries->currentPage() === 1 && $entries->count() === 1);

        $this->actingAs($user)->get(route('logbook.imports.create'))->assertOk()
            ->assertSee(PilotFlightAcceptanceSeeder::SOURCE)
            ->assertSee(route('logbook.imports.show', $import->public_id), false);
        $response = $this->get(route('flights.search', ['flight' => 'ZZ9001']))->assertOk()
            ->assertSee('data-search-match="schedule"', false)
            ->assertSee('data-search-match="dispatch"', false)
            ->assertSee('data-search-match="logbook"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'data-search-result='));
    }

    #[TestWith(['production'])]
    #[TestWith(['staging'])]
    public function test_it_refuses_environments_outside_local_and_testing(string $environment): void
    {
        $this->app->instance('env', $environment);

        $this->artisan('pilot:seed-acceptance', ['email' => 'acceptance@example.test'])
            ->expectsOutput('Acceptance data is available only in local or testing. Nothing was changed.')
            ->assertFailed();

        $this->assertDatabaseCount('logbook_entries', 0);
        $this->assertDatabaseCount('users', 0);
        $this->app->instance('env', 'testing');
    }

    #[TestWith(['person@example.com'])]
    #[TestWith(['not-an-email'])]
    public function test_it_refuses_addresses_that_are_not_dedicated_test_accounts(string $email): void
    {
        $this->artisan('pilot:seed-acceptance', ['email' => $email])
            ->expectsOutput('Use an existing dedicated .test account. Nothing was changed.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('logbook_imports', 0);
    }

    public function test_it_does_not_create_a_missing_account_or_grant_lifecycle_access(): void
    {
        $this->artisan('pilot:seed-acceptance', ['email' => 'missing@example.test'])
            ->expectsOutput('Create the dedicated .test account first. This command does not create accounts or credentials.')
            ->assertFailed();

        $user = User::factory()->create(['email' => 'acceptance@example.test']);
        $account = $user->fresh()->getRawOriginal();

        $this->artisan('pilot:seed-acceptance', ['email' => $user->email])
            ->expectsOutput('The dedicated account needs existing lifecycle access. No permissions were changed.')
            ->assertFailed();

        $this->assertSame($account, $user->fresh()->getRawOriginal());
        $this->assertDatabaseCount('logbook_entries', 0);
    }

    #[TestWith(['leg'])]
    #[TestWith(['release'])]
    #[TestWith(['entry'])]
    #[TestWith(['import'])]
    public function test_it_refuses_an_account_with_existing_lifecycle_data(string $kind): void
    {
        $user = User::factory()->admin()->create(['email' => 'acceptance@example.test']);
        $record = match ($kind) {
            'leg' => PilotFlightLeg::factory()->for($user)->create(),
            'release' => FlightReleaseRevision::factory()->for($user)->create(),
            'entry' => LogbookEntry::factory()->for($user)->create(),
            'import' => LogbookImport::factory()->for($user)->create(),
        };
        $original = $record->fresh()->getRawOriginal();

        $this->artisan('pilot:seed-acceptance', ['email' => $user->email])
            ->expectsOutput('The account already has lifecycle data. Use a separate empty .test account; nothing was changed.')
            ->assertFailed();

        $this->assertSame($original, $record->fresh()->getRawOriginal());
        $this->assertSame($kind === 'import' ? 1 : 0, $user->logbookImports()->count());
    }

    private function seededUser(): User
    {
        $this->freezeTime();
        $user = User::factory()->admin()->create(['email' => 'acceptance@example.test']);
        $this->artisan('pilot:seed-acceptance', ['email' => $user->email])->assertSuccessful();

        return $user;
    }
}
