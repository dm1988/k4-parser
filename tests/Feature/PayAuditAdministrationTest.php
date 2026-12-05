<?php

namespace Tests\Feature;

use App\Enums\CompensationContext;
use App\Filament\Resources\PayCalendars\Pages\CreatePayCalendar;
use App\Filament\Resources\PayCalendars\Pages\EditPayCalendar;
use App\Filament\Resources\PayCalendars\Pages\ListPayCalendars;
use App\Filament\Resources\PayCalendars\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\PayCalendars\RelationManagers\PeriodsRelationManager;
use App\Models\CompensationPeriod;
use App\Models\PayCalendar;
use App\Models\PayCalendarDocument;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_publish_a_payroll_month_and_correct_it_with_a_reason(): void
    {
        $admin = $this->makeAdminUser();
        $this->actingAs($admin);
        Livewire::test(CreatePayCalendar::class)
            ->fillForm(['context' => CompensationContext::Kalitta->value, 'year' => 2026, 'notes' => 'Synthetic test calendar'])
            ->call('create')
            ->assertHasNoFormErrors();
        $calendar = PayCalendar::query()->sole();

        $this->periods($calendar)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['label' => '2026-11', 'date_basis' => 'UTC', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30'])
            ->assertHasNoFormErrors();
        $period = CompensationPeriod::query()->sole();

        $this->assertNull($period->publishedRevision);

        $this->periods($calendar)->callAction(TestAction::make('publish')->table($period), ['reason' => null])->assertHasNoFormErrors()->assertNotified();
        $this->periods($calendar)->callAction(TestAction::make(EditAction::class)->table($period), ['ends_on' => '2026-11-29'])->assertHasNoFormErrors();
        $this->periods($calendar)->callAction(TestAction::make('publish')->table($period), ['reason' => null])->assertHasFormErrors(['reason' => 'required']);
        $this->periods($calendar)->callAction(TestAction::make('publish')->table($period), ['reason' => 'Corrected from the 2026 company calendar'])->assertHasNoFormErrors();

        $revisions = $period->revisions()->orderBy('revision')->get();
        $this->assertSame([[1, '2026-11-30', null], [2, '2026-11-29', 'Corrected from the 2026 company calendar']], $revisions->map(fn ($revision): array => [$revision->revision, $revision->ends_on->toDateString(), $revision->reason])->all());
        $this->assertSame([$admin->id, $admin->id], $revisions->pluck('published_by')->all());
    }

    public function test_publishing_rejects_an_overlap_and_the_form_rejects_a_duplicate_month(): void
    {
        $this->actingAs($this->makeAdminUser());
        $calendar = PayCalendar::factory()->create(['year' => 2026]);
        CompensationPeriod::factory()->for($calendar, 'calendar')->published()->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        $overlapping = CompensationPeriod::factory()->for($calendar, 'calendar')->create(['label' => '2026-12', 'starts_on' => '2026-11-28', 'ends_on' => '2026-12-31']);

        $this->periods($calendar)->callAction(TestAction::make('publish')->table($overlapping), ['reason' => null])
            ->assertNotified('Not published');
        $this->periods($calendar)->callAction(TestAction::make(CreateAction::class)->table(), ['label' => '2026-11', 'date_basis' => 'UTC', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30'])
            ->assertHasFormErrors(['label' => 'unique']);
        $this->periods($calendar)->callAction(TestAction::make(CreateAction::class)->table(), ['label' => '2027-01', 'date_basis' => 'UTC', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31'])
            ->assertHasFormErrors(['label' => 'regex']);

        $this->assertSame(0, $overlapping->revisions()->count());
        $this->assertSame(2, $calendar->periods()->count());
    }

    public function test_admins_upload_and_publish_calendar_pdfs_and_replacing_one_needs_a_reason(): void
    {
        Storage::fake('local');
        $this->actingAs($this->makeAdminUser());
        $calendar = PayCalendar::factory()->create(['year' => 2026]);

        $this->documents($calendar)->callAction(TestAction::make('upload')->table(), ['file' => UploadedFile::fake()->createWithContent('renamed.pdf', 'plain text')]);
        $this->assertSame(0, $calendar->documents()->count());

        $this->documents($calendar)->callAction(TestAction::make('upload')->table(), ['file' => UploadedFile::fake()->createWithContent('2026 calendar.pdf', '%PDF-1.4 synthetic first')])->assertNotified('PDF uploaded');
        $first = $calendar->documents()->sole();
        Storage::disk('local')->assertExists($first->path);
        $this->documents($calendar)->callAction(TestAction::make('upload')->table(), ['file' => UploadedFile::fake()->createWithContent('copy.pdf', '%PDF-1.4 synthetic first')])->assertNotified('Not uploaded');

        $this->documents($calendar)->callAction(TestAction::make('publish')->table($first), ['reason' => null])->assertNotified('PDF published');
        $this->documents($calendar)->callAction(TestAction::make('upload')->table(), ['file' => UploadedFile::fake()->createWithContent('2026 calendar v2.pdf', '%PDF-1.4 synthetic second')]);
        $second = $calendar->documents()->latest('id')->firstOrFail();

        $this->documents($calendar)->callAction(TestAction::make('publish')->table($second), ['reason' => null])->assertHasFormErrors(['reason' => 'required']);
        $this->assertFalse($second->refresh()->isPublished());
        $this->documents($calendar)->callAction(TestAction::make('publish')->table($second), ['reason' => 'Company reissued the calendar'])->assertHasNoFormErrors();

        $this->assertTrue($first->refresh()->isPublished());
        $this->assertSame('Company reissued the calendar', $second->refresh()->publication_reason);
        $this->assertSame($second->id, $calendar->refresh()->publishedDocument?->id);
    }

    public function test_only_admins_can_manage_payroll_calendars(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ListPayCalendars::class)->assertForbidden();
    }

    public function test_pilots_open_only_published_calendar_pdfs_when_they_can_use_the_pay_audit(): void
    {
        Storage::fake('local');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        $calendar = PayCalendar::factory()->create();
        $published = PayCalendarDocument::factory()->for($calendar, 'calendar')->published()->create(['path' => 'pay-calendars/1/published.pdf']);
        $draft = PayCalendarDocument::factory()->for($calendar, 'calendar')->create(['path' => 'pay-calendars/1/draft.pdf']);
        Storage::disk('local')->put($published->path, '%PDF-1.4 synthetic');
        Storage::disk('local')->put($draft->path, '%PDF-1.4 synthetic');
        $pilot = User::factory()->create();

        $this->actingAs($pilot)->get(route('audits.pay.calendars.show', $published))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('audits.pay.calendars.show', $draft))->assertNotFound();

        config(['features.pay_audit.for_all_users' => false]);
        $this->get(route('audits.pay.calendars.show', $published))->assertNotFound();
    }

    private function periods(PayCalendar $calendar): Testable
    {
        return Livewire::test(PeriodsRelationManager::class, ['ownerRecord' => $calendar, 'pageClass' => EditPayCalendar::class]);
    }

    private function documents(PayCalendar $calendar): Testable
    {
        return Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $calendar, 'pageClass' => EditPayCalendar::class]);
    }

    private function makeAdminUser(): User
    {
        $user = User::factory()->create();

        $user->forceFill([
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        return $user->refresh();
    }
}
