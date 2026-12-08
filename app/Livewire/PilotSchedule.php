<?php

namespace App\Livewire;

use App\Actions\PilotSchedule\ResolvePendingObservation;
use App\DTOs\ScheduleObservationData;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleObservation;
use App\Models\User;
use App\Services\PilotSchedule\ScheduleWriter;
use App\View\Models\PilotScheduleTimelineViewModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Plan → Schedule: the pilot's persistent timeline, observations left for review, and
 * calendar downloads.
 */
class PilotSchedule extends Component
{
    private const PENDING_LIMIT = 10;

    #[Url]
    public string $month = '';

    protected ResolvePendingObservation $resolvePendingObservation;

    protected ScheduleWriter $scheduleWriter;

    public function boot(ResolvePendingObservation $resolvePendingObservation, ScheduleWriter $scheduleWriter): void
    {
        $this->resolvePendingObservation = $resolvePendingObservation;
        $this->scheduleWriter = $scheduleWriter;
    }

    public function mount(): void
    {
        $this->authorizedUser();
        $this->month = $this->monthStart()->format('Y-m');
    }

    public function resolve(int $observationId, string $decision): void
    {
        $user = $this->authorizedUser();

        if (! in_array($decision, [ScheduleWriter::DECISION_NEW, ResolvePendingObservation::DECISION_DISMISS], true)
            && preg_match('/\A(?:leg|activity):[0-9a-z]{26}\z/', $decision) !== 1) {
            $this->addError('review', 'Choose how to resolve this item.');

            return;
        }

        $observation = ScheduleObservation::query()->ownedBy($user)->pendingReview()->findOrFail($observationId);

        try {
            $outcome = $this->resolvePendingObservation->handle($user, $observation, $decision);
        } catch (ValidationException $exception) {
            $this->addError('review', $exception->validator->errors()->first());

            return;
        }

        session()->flash('status', 'Review item '.strtolower($outcome->label()).'.');
    }

    public function render(): View
    {
        $user = $this->authorizedUser();
        $month = $this->monthStart();
        $range = [$month, $month->endOfMonth()->startOfDay()];
        $legs = $user->pilotFlightLegs()->with(['trip', 'duty', 'baselineObservation', 'logbookEntry', 'selectedRelease'])->whereBetween('service_date', $range)
            ->orderBy('scheduled_departure_at')->orderBy('public_id')->get();
        $activities = $user->scheduleActivities()->with(['trip', 'legs'])->whereBetween('service_date', $range)
            ->orderBy('service_date')->orderBy('public_id')->get();
        $pendingQuery = ScheduleObservation::query()->ownedBy($user)->pendingReview();

        return view('livewire.pilot-schedule', [
            'timeline' => PilotScheduleTimelineViewModel::build($month, $legs, $activities, canLog: $user->canUsePilotLogbook(), canOpenReleases: $user->canSaveFlightReleases()),
            'pendingCount' => (clone $pendingQuery)->count(),
            'pending' => $pendingQuery->with('import')->orderBy('id')->limit(self::PENDING_LIMIT)->get()
                ->map(fn (ScheduleObservation $observation): array => $this->pendingItem($user, $observation))->all(),
            'imports' => $user->scheduleImports()->latest('id')->limit(5)->get(),
            'hasSchedule' => $user->pilotFlightLegs()->exists() || $user->scheduleActivities()->exists(),
            'canImportRoster' => $user->canUseScheduleExtractor(),
            'canUseBids' => $user->canUseCrewBids(),
        ]);
    }

    /**
     * @return array{id: int, label: string, source: string, reason: ?string, options: list<array{decision: string, label: string}>}
     */
    private function pendingItem(User $user, ScheduleObservation $observation): array
    {
        $data = ScheduleObservationData::fromArray($observation->occurrence_key, $observation->payload);
        $item = $this->resolvePendingObservation->candidates($user, $observation);
        $options = array_map(fn (PilotFlightLeg|ScheduleActivity $record): array => [
            'decision' => $this->scheduleWriter->decisionReference($record),
            'label' => 'Apply to '.($record instanceof PilotFlightLeg
                ? $record->displayDesignator().' '.$record->routeLabel().' · '.$record->scheduled_departure_at->utc()->format('M j H:i').'Z'
                : ($record->details['title'] ?? $record->kind->label()).' · '.($record->starts_at !== null ? $record->starts_at->utc()->format('M j H:i').'Z' : $record->service_date->format('M j'))),
        ], array_values(array_filter([$item->target, ...$item->candidates])));
        $when = $data->startsAt !== null ? $data->startsAt->utc()->format('M j H:i').'Z' : CarbonImmutable::parse($data->serviceDate)->format('M j');

        return [
            'id' => $observation->id,
            'label' => $data->label().' · '.$when,
            'source' => $observation->import->label,
            'reason' => $item->reason,
            'options' => [...$options, ['decision' => ScheduleWriter::DECISION_NEW, 'label' => 'Add as a new assignment'], ['decision' => ResolvePendingObservation::DECISION_DISMISS, 'label' => 'Dismiss']],
        ];
    }

    private function monthStart(): CarbonImmutable
    {
        return preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $this->month) === 1
            ? CarbonImmutable::parse($this->month.'-01', 'UTC')
            : CarbonImmutable::now('UTC')->startOfMonth();
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-schedule');

        return $user;
    }
}
