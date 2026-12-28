<?php

namespace App\Livewire;

use App\Actions\PilotSchedule\ApplyScheduleImport;
use App\DTOs\ScheduleImportSource;
use App\Enums\ReconciliationAction;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\CrewBids\AwardedBidSchedule;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\PilotSchedule\BidScheduleSource;
use App\Services\PilotSchedule\ReconciliationItem;
use App\Services\PilotSchedule\RosterScheduleSource;
use App\Services\PilotSchedule\ScheduleReconciler;
use App\Services\PilotSchedule\ScheduleWriter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Previews how a selected bid line, a verified award, or an extracted roster changes the
 * pilot's schedule. Nothing is saved until the pilot applies the preview; ambiguous matches
 * and removals need an explicit choice.
 */
class ScheduleImportReview extends Component
{
    public const SOURCE_ROSTER = 'roster';

    public const SOURCE_BID_LINE = 'bid-line';

    public const SOURCE_AWARD = 'award';

    #[Locked]
    public string $sourceType = self::SOURCE_ROSTER;

    #[Locked]
    public ?string $parseKey = null;

    #[Locked]
    public ?int $packageId = null;

    #[Locked]
    public ?string $lineId = null;

    #[Locked]
    public ?int $reportId = null;

    #[Locked]
    public string $fingerprint = '';

    public bool $complete = false;

    /** @var array<string, string> */
    public array $decisions = [];

    /** @var array<array-key, mixed> */
    public array $removals = [];

    protected BidScheduleSource $bidScheduleSource;

    protected RosterScheduleSource $rosterScheduleSource;

    protected ScheduleReconciler $reconciler;

    protected ApplyScheduleImport $applyScheduleImport;

    protected EngineResultCache $engineResultCache;

    protected ScheduleWriter $scheduleWriter;

    protected AwardedBidSchedule $awardedBidSchedule;

    public function boot(
        BidScheduleSource $bidScheduleSource,
        RosterScheduleSource $rosterScheduleSource,
        ScheduleReconciler $reconciler,
        ApplyScheduleImport $applyScheduleImport,
        EngineResultCache $engineResultCache,
        ScheduleWriter $scheduleWriter,
        AwardedBidSchedule $awardedBidSchedule,
    ): void {
        $this->bidScheduleSource = $bidScheduleSource;
        $this->rosterScheduleSource = $rosterScheduleSource;
        $this->reconciler = $reconciler;
        $this->applyScheduleImport = $applyScheduleImport;
        $this->engineResultCache = $engineResultCache;
        $this->scheduleWriter = $scheduleWriter;
        $this->awardedBidSchedule = $awardedBidSchedule;
    }

    public function mount(?string $parseKey = null, ?string $package = null, ?string $line = null, ?string $report = null): void
    {
        [$this->sourceType, $this->parseKey, $this->packageId, $this->lineId, $this->reportId] = match (true) {
            $parseKey !== null => [self::SOURCE_ROSTER, $parseKey, null, null, null],
            $package !== null && $line !== null => [self::SOURCE_BID_LINE, null, (int) $package, $line, null],
            $report !== null => [self::SOURCE_AWARD, null, null, null, (int) $report],
            default => abort(404),
        };
        $user = $this->authorizedUser();

        if ($this->sourceType === self::SOURCE_ROSTER) {
            return;
        }

        try {
            $source = $this->source($user);
        } catch (ValidationException) {
            return;
        }

        if ($source !== null) {
            $plan = $this->reconciler->plan($user, $source->kind, $source->observations, $source->removalScope);
            $this->removals = array_map(fn (PilotFlightLeg|ScheduleActivity $record): string => $this->scheduleWriter->decisionReference($record), $plan->removals);
        }
    }

    public function apply(): void
    {
        $user = $this->authorizedUser();

        try {
            $source = $this->source($user) ?? throw ValidationException::withMessages(['preview' => 'This upload has expired. Import the schedule again to save it.']);
            $outcome = $this->applyScheduleImport->handle(
                $user,
                $source,
                array_map(static fn (mixed $decision): string => (string) $decision, $this->decisions),
                array_values(array_map(static fn (mixed $reference): string => (string) $reference, $this->removals)),
                $this->fingerprint,
            );
        } catch (ValidationException $exception) {
            $this->addError('preview', $exception->validator->errors()->first());

            return;
        }

        $summary = collect($outcome->import->summary)->filter()->map(fn (int $count, string $outcome): string => $count.' '.$outcome)->implode(', ');
        session()->flash('status', $outcome->replayed
            ? 'This source was already saved on '.$outcome->import->created_at?->utc()->format('M j H:i').'Z. Your schedule was not changed.'
            : 'Saved '.$outcome->import->label.($summary !== '' ? ': '.$summary.'.' : '.'));

        $this->redirectRoute('schedule.index', array_filter(['month' => $outcome->import->coverage_starts_on?->format('Y-m')]));
    }

    public function render(): View
    {
        $user = $this->authorizedUser();
        $error = null;
        $source = null;

        try {
            $source = $this->source($user);
        } catch (ValidationException $exception) {
            $error = $exception->validator->errors()->first();
        }

        $existing = $source === null ? null : $this->applyScheduleImport->existing($user, $source);
        $plan = $source === null || $existing !== null ? null : $this->reconciler->plan($user, $source->kind, $source->observations, $source->removalScope);
        $this->fingerprint = $plan->fingerprint ?? '';

        return view('livewire.schedule-import-review', [
            'source' => $source,
            'error' => $error,
            'expired' => $source === null && $error === null,
            'existing' => $existing,
            'plan' => $plan,
            'counts' => $plan?->counts(),
            'reviewItems' => $plan === null ? [] : array_values(array_filter($plan->items, static fn (ReconciliationItem $item): bool => $item->action === ReconciliationAction::Review)),
            'changedItems' => $plan === null ? [] : array_values(array_filter($plan->items, static fn (ReconciliationItem $item): bool => $item->action === ReconciliationAction::Update)),
            'newItems' => $plan === null ? [] : array_values(array_filter($plan->items, static fn (ReconciliationItem $item): bool => $item->action === ReconciliationAction::Create)),
            'canDeclareComplete' => $this->sourceType === self::SOURCE_ROSTER && $source !== null && $source->warnings === [],
            'lineFallback' => $error !== null && $this->sourceType === self::SOURCE_AWARD ? $this->lineFallback($user) : null,
            'reference' => fn (PilotFlightLeg|ScheduleActivity $record): string => $this->scheduleWriter->decisionReference($record),
            'describe' => fn (PilotFlightLeg|ScheduleActivity $record): string => $this->describe($record),
        ]);
    }

    private function source(User $user): ?ScheduleImportSource
    {
        return match ($this->sourceType) {
            self::SOURCE_ROSTER => $this->rosterSource(),
            self::SOURCE_BID_LINE => $this->bidScheduleSource->forLine($user, BidPackage::query()->findOrFail($this->packageId), (string) $this->lineId),
            self::SOURCE_AWARD => $this->bidScheduleSource->forAward($user, BidAwardReport::query()->with('package')->findOrFail($this->reportId)),
            default => abort(404),
        };
    }

    private function rosterSource(): ?ScheduleImportSource
    {
        $evidence = $this->parseKey === null ? null : $this->engineResultCache->evidence($this->parseKey);

        return $evidence === null ? null : $this->rosterScheduleSource->fromEvidence($evidence, $this->complete);
    }

    /**
     * An unverified award lookup can still be saved when the pilot explicitly selects the line.
     *
     * @return array{label: string, href: string}|null
     */
    private function lineFallback(User $user): ?array
    {
        $report = BidAwardReport::query()->with('package')->find($this->reportId);
        $employee = $this->awardedBidSchedule->employee($user);
        $award = $report === null || $employee === null ? null : ($report->awards[$employee] ?? null);
        $lines = $award === null || $report->package === null ? [] : $this->awardedBidSchedule->awardedLines($report->package, (string) $award['line']);

        if (count($lines) !== 1) {
            return null;
        }

        $line = reset($lines);

        return ['label' => 'Add '.$line['id'].' as a selected line', 'href' => route('schedule.imports.bid-line', ['package' => $report->bid_package_id, 'line' => $line['id']])];
    }

    /**
     * A saved assignment as the review lists it, noting when the pilot corrected it.
     */
    private function describe(PilotFlightLeg|ScheduleActivity $record): string
    {
        $corrected = ($record->corrected_fields ?? []) === [] ? '' : ' · corrected by you';

        if ($record instanceof PilotFlightLeg) {
            return $record->displayDesignator().' '.$record->routeLabel().' · '.$record->scheduled_departure_at->utc()->format('M j H:i').'Z · '.$record->disposition->label().$corrected;
        }

        $when = $record->starts_at !== null ? $record->starts_at->utc()->format('M j H:i').'Z' : $record->service_date->format('M j').' all day';

        return ($record->details['title'] ?? $record->kind->label()).' · '.$when.' · '.$record->disposition->label().$corrected;
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-schedule');

        if ($this->sourceType === self::SOURCE_ROSTER) {
            Gate::authorize('use-schedule-extractor');
        } else {
            Gate::authorize('use-crew-bids');
        }

        return $user;
    }
}
