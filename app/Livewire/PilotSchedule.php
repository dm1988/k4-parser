<?php

namespace App\Livewire;

use App\Actions\PilotSchedule\CorrectScheduleAssignment;
use App\Actions\PilotSchedule\RemoveScheduleAssignment;
use App\Actions\PilotSchedule\ResolvePendingObservation;
use App\Actions\PilotSchedule\RestoreScheduleAssignment;
use App\DTOs\ScheduleObservationData;
use App\Enums\FlightParticipation;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleObservation;
use App\Models\User;
use App\Services\PilotSchedule\MissingEvidence;
use App\Services\PilotSchedule\NextScheduledAssignment;
use App\Services\PilotSchedule\PilotScheduleTimeline;
use App\Services\PilotSchedule\SavedEventCard;
use App\Services\PilotSchedule\ScheduleCompliance;
use App\Services\PilotSchedule\ScheduleCorrections;
use App\Services\PilotSchedule\ScheduleEvidence;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use App\Services\PilotSchedule\ScheduleWriter;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Plan → Schedule: the pilot's persistent timeline, observations left for review, calendar
 * downloads, and the pilot's own corrections, removals, and restorations of assignments.
 */
class PilotSchedule extends Component
{
    private const PENDING_LIMIT = 10;

    private const DATETIME_INPUT = 'Y-m-d\TH:i';

    #[Url]
    public string $month = '';

    #[Locked]
    public ?string $expandedEvent = null;

    /** The `leg:{public_id}` or `activity:{public_id}` reference being corrected. */
    #[Locked]
    public ?string $editing = null;

    #[Locked]
    public int $editingRevision = 0;

    /** @var array<string, string|null> */
    public array $correction = [];

    public string $correctionReason = '';

    #[Locked]
    public ?string $checking = null;

    /** @var array<string,mixed> */
    public array $facts = [];

    /** @var list<array{rule:string,status:string,detail:string}> */
    #[Locked]
    public array $findings = [];

    /** @var array<string,mixed> */
    public array $company = [];

    /** @var array<string,mixed> */
    #[Locked]
    public array $inherited = [];

    #[Locked]
    public string $evidenceVersion = '';

    protected ResolvePendingObservation $resolvePendingObservation;

    protected ScheduleWriter $scheduleWriter;

    protected ScheduleCorrections $scheduleCorrections;

    public function boot(ResolvePendingObservation $resolvePendingObservation, ScheduleWriter $scheduleWriter, ScheduleCorrections $scheduleCorrections): void
    {
        $this->resolvePendingObservation = $resolvePendingObservation;
        $this->scheduleWriter = $scheduleWriter;
        $this->scheduleCorrections = $scheduleCorrections;
    }

    public function mount(): void
    {
        $this->authorizedUser();
        $this->month = $this->monthStart()->format('Y-m');
    }

    public function resolve(int $observationId, string $decision): void
    {
        $this->closeCheck();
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

    public function edit(string $reference): void
    {
        $record = $this->assignment($this->authorizedUser(), $reference);
        $this->resetErrorBag();

        if ($record->disposition->isOffSchedule()) {
            $this->addError('correction', 'Restore this assignment before correcting it.');

            return;
        }

        $time = static fn (?CarbonImmutable $value): ?string => $value?->utc()->format(self::DATETIME_INPUT);
        $this->editing = $reference;
        $this->editingRevision = $record->revision;
        $this->correctionReason = '';
        $this->correction = $record instanceof PilotFlightLeg ? [
            'flight_designator' => $record->flight_designator,
            'origin' => $record->origin,
            'destination' => $record->destination,
            'scheduled_departure_at' => $time($record->scheduled_departure_at),
            'scheduled_arrival_at' => $time($record->scheduled_arrival_at),
            'tail_number' => $record->tail_number,
            'participation' => $record->participation->value,
        ] : [
            ...($record->all_day || $record->starts_at === null
                ? ['service_date' => $record->service_date->toDateString()]
                : ['starts_at' => $time($record->starts_at), 'ends_at' => $time($record->ends_at)]),
            'station' => $record->station,
        ];
    }

    public function cancelEdit(): void
    {
        $this->reset('editing', 'editingRevision', 'correction', 'correctionReason');
        $this->resetErrorBag();
    }

    public function saveCorrection(CorrectScheduleAssignment $correctScheduleAssignment): void
    {
        $this->closeCheck();
        $this->closeCheck();
        $user = $this->authorizedUser();
        abort_if($this->editing === null, 404);
        $record = $this->assignment($user, $this->editing);
        $this->validate($this->correctionRules($record));
        $values = array_map(static fn (?string $value): ?string => $value === null || trim($value) === '' ? null : trim($value), $this->correction);

        try {
            $outcome = $correctScheduleAssignment->handle($user, $record, $this->editingRevision, $values, $this->correctionReason);
        } catch (ValidationException $exception) {
            $this->addError('correction', $exception->validator->errors()->first());

            return;
        }

        session()->flash('status', $outcome === null ? 'Nothing changed.' : 'Saved your correction. The imported values stay in its history.');
        $this->cancelEdit();
    }

    public function remove(string $reference, int $revision, RemoveScheduleAssignment $removeScheduleAssignment): void
    {
        $this->closeCheck();
        $user = $this->authorizedUser();

        try {
            $removeScheduleAssignment->handle($user, $this->assignment($user, $reference), $revision);
        } catch (ValidationException $exception) {
            $this->addError('correction', $exception->validator->errors()->first());

            return;
        }

        if ($this->editing === $reference) {
            $this->cancelEdit();
        }

        session()->flash('status', 'Removed from your schedule. You can restore it from its history.');
    }

    public function restore(string $reference, int $revision, RestoreScheduleAssignment $restoreScheduleAssignment): void
    {
        $this->closeCheck();
        $user = $this->authorizedUser();

        try {
            $restoreScheduleAssignment->handle($user, $this->assignment($user, $reference), $revision);
        } catch (ValidationException $exception) {
            $this->addError('correction', $exception->validator->errors()->first());

            return;
        }

        session()->flash('status', 'Restored to your schedule.');
    }

    public function toggleEventDetails(string $reference): void
    {
        $this->authorizedUser();
        $this->expandedEvent = $this->expandedEvent === $reference ? null : $reference;
    }

    public function editPolicy(int $index): void
    {
        $user = $this->authorizedUser();
        abort_unless($user->isAdmin(), 403);
        $this->company = ScheduleEvidence::policies($user)[$index] ?? [];
    }

    public function savePolicy(): void
    {
        $user = $this->authorizedUser();
        abort_unless($user->isAdmin(), 403);
        $validated = $this->validate([
            'company.from' => 'required|date_format:Y-m-d',
            'company.until' => 'nullable|date_format:Y-m-d|after_or_equal:company.from',
            'company.authority' => 'nullable|in:standard,domestic,flag,other',
            'company.cargo' => 'nullable|in:government_contract_cargo,other_cargo',
            'company.government_contract_cargo' => 'nullable|in:yes,no,unknown,inherit',
            'company.other_cargo' => 'nullable|in:yes,no,unknown,inherit',
            'company.agreement' => 'nullable|in:kalitta2021',
            'company.utc' => 'boolean',
        ]);
        ScheduleEvidence::savePolicy($user, $validated['company']);
        $this->closeCheck();
        session()->flash('status', 'Company settings saved for '.ScheduleEvidence::airline($user).'.');
    }

    public function clearEvidence(): void
    {
        $event = $this->assignment($this->authorizedUser(), $this->checking ?? '');
        $event->compliance_overrides = null;
        $event->save();
        $this->closeCheck();
    }

    public function checkSchedule(string $reference, ScheduleCompliance $compliance): void
    {
        $user = $this->authorizedUser();
        $event = $this->assignment($user, $reference);
        $opening = $this->checking !== $reference;
        $version = ScheduleEvidence::version($event);
        $this->inherited = ScheduleEvidence::defaults($user, $event);
        if ($opening || $version !== $this->evidenceVersion) {
            $this->evidenceVersion = $version;
            $saved = $event->compliance_overrides;
            $this->facts = ($saved['version'] ?? null) === $version ? $saved['facts'] : [];
            $this->reset('findings');
            $this->resetValidation();
            $this->checking = $reference;
            if (! $opening) {
                $this->addError('facts', 'Assignment changed. Review the latest schedule before saving.');

                return;
            }
        }

        $rules = [
            'facts.travel' => 'nullable|date_format:Y-m-d\TH:i',
            'facts.authority' => 'nullable|in:standard,domestic,flag,other',
            'facts.cargo' => 'nullable|in:government_contract_cargo,other_cargo',
            'facts.crew' => 'nullable|integer|between:2,5',
            'facts.priorCrew' => 'nullable|integer|between:2,5',
            'facts.pairing' => 'nullable|in:domestic,international',
            'facts.contact' => 'nullable|in:clear,restart',
            'facts.notice' => 'nullable|in:valid,late',
            'facts.offBase' => 'nullable|in:yes,no',
            'facts.concurrence' => 'nullable|in:yes,no',
            'facts.captains' => 'nullable|in:two,one',
            'facts.flown' => 'nullable|integer|between:0,1440',
            'facts.extension' => 'nullable|integer|between:0,120',
            'facts.complete' => 'boolean',
            'facts.utc' => 'boolean',
            'facts.agreement' => 'boolean',
        ];
        foreach (['deck', 'aloft', 'breakAfter', 'beforeBreak', 'breakLength'] as $field) {
            $rules['facts.'.$field] = 'nullable|integer|between:0,1440';
        }
        foreach (['ground', 'checkin', 'room', 'assignment', 'restart', 'change'] as $field) {
            $rules['facts.'.$field] = 'nullable|date_format:Y-m-d\TH:i';
        }
        if (isset($this->inherited['unlinked']) && $event instanceof PilotFlightLeg) {
            $rules['facts.report'] = 'nullable|required_with:facts.release|date_format:Y-m-d\\TH:i|before_or_equal:'.$event->scheduled_departure_at->format(self::DATETIME_INPUT);
            $rules['facts.release'] = 'nullable|required_with:facts.report|date_format:Y-m-d\\TH:i|after:facts.report|after_or_equal:'.($event->scheduled_arrival_at ?? $event->scheduled_departure_at)->format(self::DATETIME_INPUT);
        }
        $this->findings = [];
        $this->facts = array_filter($this->facts, static fn (mixed $value): bool => $value !== '' && $value !== null);
        $validated = $this->validate($rules);
        $this->facts = $validated['facts'] ?? [];
        $effective = $this->facts + $this->inherited;
        $this->findings = $compliance->evaluate($user, $event, $effective);
        if (! $opening) {
            $persisted = $this->facts;
            unset($persisted['complete']);
            $event->compliance_overrides = $persisted ? ['version' => $version, 'facts' => $persisted] : null;
            $event->save();
        }
    }

    public function closeCheck(): void
    {
        $this->reset('checking', 'facts', 'findings', 'inherited', 'evidenceVersion');
    }

    public function render(): View
    {
        $user = $this->authorizedUser();
        $month = $this->monthStart();
        $range = [$month, $month->endOfMonth()->startOfDay()];
        $legs = $user->pilotFlightLegs()->with(['trip', 'duty', 'baselineObservation', 'corrections'])->where('disposition', '!=', ScheduleDisposition::Duplicate)->whereBetween('service_date', $range)
            ->orderBy('scheduled_departure_at')->orderBy('public_id')->get();
        $activities = $user->scheduleActivities()->with(['trip', 'legs', 'corrections'])->where('disposition', '!=', ScheduleDisposition::Duplicate)->whereBetween('service_date', $range)
            ->orderBy('service_date')->orderBy('public_id')->get();
        $pendingQuery = ScheduleObservation::query()->ownedBy($user)->pendingReview();

        $timeline = PilotScheduleTimeline::build($month, $legs, $activities, $this->scheduleCorrections);
        $calendar = [];
        $removed = false;
        $counts = ['all' => $timeline->entryCount, 'scheduled' => 0, 'proposed' => 0, 'inactive' => 0];
        foreach ($timeline->days as $day) {
            $calendar[$day['date']] = array_column($day['entries'], 'filter');
            foreach ($calendar[$day['date']] as $type) {
                $counts[$type]++;
            }
            $removed = $removed || in_array(true, array_column($day['entries'], 'removed'), true);
        }

        return view('livewire.pilot-schedule', [
            'timeline' => $timeline,
            'eventCard' => $this->expandedEvent === null ? null : app(SavedEventCard::class)->forAssignment(
                $user, $this->assignment($user, $this->expandedEvent),
            ),
            'nextAssignment' => NextScheduledAssignment::for($user, CarbonImmutable::now('UTC')),
            'missingEvidence' => MissingEvidence::for($this->findings, $this->facts + $this->inherited),
            'filters' => ['all' => 'All', 'scheduled' => 'Scheduled', 'proposed' => 'Proposed bids', 'inactive' => $removed ? 'Cancelled or removed' : 'Cancelled'],
            'monthStart' => $month,
            'counts' => $counts,
            'calendar' => $calendar,
            'admin' => $user->isAdmin(),
            'airline' => ScheduleEvidence::airline($user),
            'policies' => ScheduleEvidence::policies($user),
            'correctionFields' => $this->editing === null ? [] : $this->correctionFields(),
            'participations' => FlightParticipation::cases(),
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

    /**
     * The owner's assignment for a `leg:{public_id}` or `activity:{public_id}` reference.
     * Another pilot's reference is not found.
     */
    private function assignment(User $user, string $reference): PilotFlightLeg|ScheduleActivity
    {
        abort_unless(preg_match('/\A(leg|activity):([0-9a-z]{26})\z/', $reference, $match) === 1, 404);

        $query = $match[1] === 'leg' ? $user->pilotFlightLegs() : $user->scheduleActivities();

        return $query->where('public_id', $match[2])->firstOrFail();
    }

    /**
     * The inputs the open correction form shows, keyed by field, in display order.
     *
     * @return array<string, array{label: string, type: string}>
     */
    private function correctionFields(): array
    {
        $fields = [];

        foreach (array_keys(array_intersect_key($this->correction, ScheduleCorrections::LEG_FIELDS + ScheduleCorrections::ACTIVITY_FIELDS)) as $field) {
            $type = match ($field) {
                'scheduled_departure_at', 'scheduled_arrival_at', 'starts_at', 'ends_at' => 'datetime-local',
                'service_date' => 'date',
                'participation' => 'participation',
                default => 'text',
            };
            $fields[$field] = ['label' => $this->scheduleCorrections->label($field).($type === 'datetime-local' ? ' (UTC)' : ''), 'type' => $type];
        }

        return $fields;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function correctionRules(PilotFlightLeg|ScheduleActivity $record): array
    {
        $airport = 'regex:/\A[A-Za-z]{3,4}\z/';
        $instant = 'date_format:'.self::DATETIME_INPUT;
        $reason = ['correctionReason' => ['nullable', 'string', 'max:500']];

        if ($record instanceof ScheduleActivity) {
            return $reason + ($record->all_day || $record->starts_at === null
                ? ['correction.service_date' => ['required', 'date_format:Y-m-d'], 'correction.station' => ['nullable', $airport]]
                : ['correction.starts_at' => ['required', $instant], 'correction.ends_at' => ['nullable', $instant, 'after:correction.starts_at'], 'correction.station' => ['nullable', $airport]]);
        }

        return $reason + [
            'correction.flight_designator' => ['nullable', 'string', 'max:16', static function (string $attribute, mixed $value, Closure $fail): void {
                if (FlightDesignator::parse((string) $value) === null) {
                    $fail('Enter a flight such as K4 255 or CKS 101.');
                }
            }],
            'correction.origin' => ['required', $airport],
            'correction.destination' => ['required', $airport],
            'correction.scheduled_departure_at' => ['required', $instant],
            'correction.scheduled_arrival_at' => ['nullable', $instant, 'after:correction.scheduled_departure_at'],
            'correction.tail_number' => ['nullable', 'string', 'max:12', static function (string $attribute, mixed $value, Closure $fail): void {
                if (ScheduleObservationNormalizer::tail($value) === null) {
                    $fail('Enter a registration such as N773CK.');
                }
            }],
            'correction.participation' => ['required', Rule::enum(FlightParticipation::class)],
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
