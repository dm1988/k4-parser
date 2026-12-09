<?php

namespace App\Livewire;

use App\Actions\Logbook\ConfirmLogbookEntry;
use App\Actions\Logbook\ResolveLogbookDuplicate;
use App\Actions\Logbook\SaveLogbookDraft;
use App\DTOs\FlightRecord;
use App\Enums\FlightParticipation;
use App\Enums\LogbookEntryKind;
use App\Enums\LogbookEntrySource;
use App\Enums\PayAuditSelectionMode;
use App\Enums\ScheduleDisposition;
use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Logbook\FlightRecordCandidates;
use App\Services\Logbook\LogbookDuration;
use App\Services\Logbook\LogbookEntryFields;
use App\Validation\LogbookEntryValidationRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Fly → Logbook entry: create, draft, confirm, and amend one entry. Details copied from the
 * schedule or a saved release are labelled with their source and never become actual times.
 * A flight the schedule shows as proposed, cancelled, or removed is recorded only after the
 * pilot confirms flying it; the confirmed revision keeps that schedule status as evidence.
 *
 * Opened from the pay audit, the editor keeps the audit's period and cutoff through each save
 * so the pilot can return to the same audit. A save is accepted once per page, so a repeated
 * click or a queued retry cannot record the entry twice.
 */
class LogbookEntryEditor extends Component
{
    /** @var array<string, string> */
    public array $form = [];

    public string $amendmentReason = '';

    /** The pilot's confirmation that a flight the schedule does not show as scheduled was flown. */
    public bool $flownDespiteSchedule = false;

    /** The leg to log, from `?leg=`; read once when a new entry opens. */
    #[Url]
    public string $leg = '';

    /**
     * The pay audit selection to return to: `mode`, `month`, `from`, `to`, and `cutoff`.
     *
     * @var array<string, mixed>
     */
    #[Url]
    public array $audit = [];

    #[Locked]
    public ?string $entryId = null;

    /** Set once a save or confirmation succeeds; later submissions from this page are ignored. */
    #[Locked]
    public bool $submitted = false;

    #[Locked]
    public ?string $legId = null;

    #[Locked]
    public ?int $version = null;

    /** @var array<string, string> */
    #[Locked]
    public array $prefilledFrom = [];

    protected ConfirmLogbookEntry $confirmLogbookEntry;

    protected SaveLogbookDraft $saveLogbookDraft;

    public function boot(ConfirmLogbookEntry $confirmLogbookEntry, SaveLogbookDraft $saveLogbookDraft): void
    {
        $this->confirmLogbookEntry = $confirmLogbookEntry;
        $this->saveLogbookDraft = $saveLogbookDraft;
    }

    public function mount(?string $entry = null): void
    {
        $user = $this->authorizedUser();
        $this->form = LogbookEntryFields::blank();

        if ($entry !== null) {
            $record = $this->ownedEntry($user, $entry);
            $this->entryId = $record->public_id;
            $this->legId = $record->leg?->public_id;
            $this->version = $record->version;
            $this->form = [...$this->form, ...($record->draft ?? ($record->currentRevision === null ? [] : LogbookEntryFields::fromRevision($record->currentRevision)))];

            return;
        }

        $this->form['kind'] = LogbookEntryKind::Flight->value;
        $this->form['flight_date'] = CarbonImmutable::now('UTC')->toDateString();
        if ($this->leg !== '') {
            $leg = $user->pilotFlightLegs()->where('public_id', $this->leg)->firstOrFail();
            $existing = $user->logbookEntries()->where('pilot_flight_leg_id', $leg->id)->value('public_id');

            if (is_string($existing)) {
                $this->redirect($this->entryUrl($existing), navigate: true);

                return;
            }

            $this->legId = $leg->public_id;
            $this->prefillFromLeg($leg);
        }
    }

    public function saveDraft(): void
    {
        $user = $this->authorizedUser();

        if ($this->submitted) {
            return;
        }

        $form = $this->validatedForm();

        if (! $this->scheduleDiscrepancyResolved($user)) {
            return;
        }

        try {
            $entry = $this->saveLogbookDraft->handle($user, $this->entry($user), $form, $this->version, $this->leg($user));
        } catch (ValidationException $exception) {
            $this->addError('form', (string) $exception->validator->errors()->first());

            return;
        }

        $this->submitted = true;
        session()->flash('status', $entry->isConfirmed() ? 'Amendment draft saved. Your logbook keeps using the confirmed entry until you confirm it.' : 'Draft saved.');
        $this->redirect($this->entryUrl($entry->public_id), navigate: true);
    }

    public function confirm(): void
    {
        $user = $this->authorizedUser();

        if ($this->submitted) {
            return;
        }

        $form = $this->validatedForm();
        $this->validate(['amendmentReason' => ['nullable', 'string', 'max:500']], [], ['amendmentReason' => 'amendment note']);

        if (! $this->scheduleDiscrepancyResolved($user)) {
            return;
        }

        try {
            $attributes = LogbookEntryFields::toAttributes($form);
            $entry = $this->entry($user);
            $discrepancy = $this->scheduleDiscrepancy($user, $entry);
            $leg = $entry === null ? $this->leg($user) : null;
            $evidence = $discrepancy === null ? null : ['schedule_status_when_logged' => $discrepancy->disposition->value, 'flown_confirmed_by_pilot' => true];
            $revision = $this->confirmLogbookEntry->handle($user, $entry, $attributes, $this->version, $leg === null ? LogbookEntrySource::Manual : LogbookEntrySource::Schedule, $this->amendmentReason, $leg, $evidence);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->messages() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            return;
        }

        $this->submitted = true;
        session()->flash('status', $revision->number === 1 ? 'Entry confirmed.' : 'Amendment confirmed as revision '.$revision->number.'. Earlier revisions are kept.');
        $this->redirect($this->entryUrl($revision->entry->public_id), navigate: true);
    }

    public function useCalculatedTimes(): void
    {
        $this->authorizedUser();

        foreach (LogbookEntryFields::actualDurations(LogbookEntryFields::toAttributes($this->validatedForm())) as $field => $seconds) {
            if ($this->form[$field] === '') {
                $this->form[$field] = LogbookDuration::clock($seconds);
            }
        }
    }

    public function discardDraft(): void
    {
        $user = $this->authorizedUser();
        $entry = $this->entry($user);

        if ($entry === null || $this->version === null) {
            $this->redirect(route('logbook.index'), navigate: true);

            return;
        }

        try {
            $remaining = $this->saveLogbookDraft->discard($user, $entry, $this->version);
        } catch (ValidationException $exception) {
            $this->addError('form', (string) $exception->validator->errors()->first());

            return;
        }

        session()->flash('status', $remaining === null ? 'Draft discarded.' : 'Amendment discarded. The confirmed entry is unchanged.');
        $this->redirect($remaining === null ? ($this->auditReturnUrl() ?? route('logbook.index')) : $this->entryUrl($remaining->public_id), navigate: true);
    }

    public function linkLeg(string $legId): void
    {
        $user = $this->authorizedUser();
        $entry = $this->entry($user);
        $leg = $entry === null ? null : $this->linkableLegs($user, $entry)->first(fn (PilotFlightLeg $leg): bool => $leg->public_id === $legId);

        if ($entry === null || $leg === null || $this->version === null) {
            $this->addError('form', 'That flight is no longer available to link. Reload and choose again.');

            return;
        }

        $this->updateLink($user, $entry, $leg, 'Linked to '.$leg->displayDesignator().' '.$leg->routeLabel().'.');
    }

    /**
     * Counts an entry the pilot had marked as a duplicate again.
     */
    public function restoreDuplicate(ResolveLogbookDuplicate $resolve): void
    {
        $user = $this->authorizedUser();
        $entry = $this->entry($user);

        if ($entry === null || $this->version === null) {
            return;
        }

        try {
            $resolve->restore($user, $entry, $this->version);
        } catch (ValidationException $exception) {
            $this->addError('form', (string) $exception->validator->errors()->first());

            return;
        }

        session()->flash('status', 'Restored. This entry counts in totals again; check the logbook for a possible duplicate.');
        $this->redirect($this->entryUrl($entry->public_id), navigate: true);
    }

    public function unlinkLeg(): void
    {
        $user = $this->authorizedUser();
        $entry = $this->entry($user);

        if ($entry !== null && $this->version !== null) {
            $this->updateLink($user, $entry, null, 'Unlinked from the schedule. The entry is unchanged.');
        }
    }

    public function render(FlightRecordCandidates $candidates): View
    {
        $user = $this->authorizedUser();
        $entry = $this->entry($user);
        $leg = $entry === null ? $this->leg($user) : $entry->leg;
        $actuals = $this->previewActuals();
        $linkableLegs = $entry !== null && $entry->leg === null ? $this->linkableLegs($user, $entry) : collect();
        $suggestedLegId = $linkableLegs->isNotEmpty() && $entry?->currentRevision !== null
            ? $candidates->forRecords($user, [0 => FlightRecord::fromRevision($entry->currentRevision)])[0]['leg']
            : null;

        return view('livewire.logbook-entry-editor', [
            'entry' => $entry,
            'scheduleLeg' => $leg,
            'release' => $leg === null ? null : $user->flightReleaseRevisions()->where('selected_for_leg_id', $leg->id)->first(),
            'revisions' => $entry?->revisions()->orderByDesc('number')->get() ?? collect(),
            'discrepancies' => LogbookEntryFields::discrepancies($actuals),
            'canUseCalculatedTimes' => collect(LogbookEntryFields::actualDurations($actuals))
                ->keys()->contains(fn (string $field): bool => ($this->form[$field] ?? '') === ''),
            'amendmentChanges' => $this->amendmentChanges($entry),
            'linkableLegs' => $linkableLegs->sortByDesc(fn (PilotFlightLeg $candidate): bool => $candidate->id === $suggestedLegId)->values(),
            'suggestedLegId' => $suggestedLegId,
            'duplicateOf' => $entry?->duplicateOf,
            'kinds' => LogbookEntryKind::cases(),
            'scheduleDiscrepancy' => $this->scheduleDiscrepancy($user, $entry),
            'isPositioning' => ($this->form['kind'] ?? '') === LogbookEntryKind::Positioning->value,
            'actualTimes' => $this->actualTimes($actuals),
            'calculatedTimes' => array_map(LogbookDuration::clock(...), LogbookEntryFields::actualDurations($actuals)),
            'payNeeds' => $this->payNeeds($actuals, $leg),
            'auditReturnHref' => $this->auditReturnUrl(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function validatedForm(): array
    {
        /** @var array<string, mixed> $submitted Livewire accepts any client value here. */
        $submitted = [...LogbookEntryFields::blank(), ...array_intersect_key($this->form, LogbookEntryFields::blank())];
        $this->form = array_map(static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $submitted);
        $this->validate(LogbookEntryValidationRules::rules(), LogbookEntryValidationRules::messages(), LogbookEntryValidationRules::attributes());

        return $this->form;
    }

    /**
     * @return array<string, mixed>
     */
    private function previewActuals(): array
    {
        try {
            validator(['form' => $this->form], LogbookEntryValidationRules::rules())->validate();

            return LogbookEntryFields::toAttributes($this->form);
        } catch (ValidationException) {
            return [];
        }
    }

    /**
     * @return array<string, array{before: string, after: string}>
     */
    private function amendmentChanges(?LogbookEntry $entry): array
    {
        if ($entry?->currentRevision === null) {
            return [];
        }

        $changes = [];

        foreach (LogbookEntryFields::fromRevision($entry->currentRevision) as $field => $before) {
            /** @var mixed $after Livewire can receive unvalidated values from the browser. */
            $after = $this->form[$field] ?? '';
            if (is_string($after) && ($after = trim($after)) !== $before) {
                $changes[$field] = ['before' => $before, 'after' => $after];
            }
        }

        return $changes;
    }

    /**
     * Each recorded actual time as a full UTC instant, flagging the times that rolled past the
     * flight date, so an overnight arrival shows its own date.
     *
     * @param  array<string, mixed>  $actuals
     * @return list<array{label: string, at: string, nextDay: bool}>
     */
    private function actualTimes(array $actuals): array
    {
        $times = [];

        foreach (LogbookEntryFields::CLOCKS as $field => $attribute) {
            $at = $actuals[$attribute] ?? null;

            if ($at instanceof CarbonImmutable && ($actuals['flight_date'] ?? null) instanceof CarbonImmutable) {
                $times[] = ['label' => strtoupper($field), 'at' => $at->utc()->format('D M j H:i').'Z', 'nextDay' => ! $at->utc()->isSameDay($actuals['flight_date'])];
            }
        }

        return $times;
    }

    /**
     * What the pay audit can use from this entry as entered, and what it still lacks. Only
     * actual OUT and IN establish block; planned times are never used.
     *
     * @param  array<string, mixed>  $actuals
     * @return list<array{met: bool, text: string}>
     */
    private function payNeeds(array $actuals, ?PilotFlightLeg $leg): array
    {
        $kind = LogbookEntryKind::tryFrom((string) ($this->form['kind'] ?? ''));

        if ($kind === LogbookEntryKind::Simulator || $kind === LogbookEntryKind::Ground) {
            return [['met' => true, 'text' => $kind->label().' entries are not used for flight block pay.']];
        }

        $block = LogbookEntryFields::actualDurations($actuals)['total'] ?? null;
        $needs = [[
            'met' => $block !== null,
            'text' => $block !== null
                ? 'Actual block '.LogbookDuration::clock($block).' from OUT and IN.'
                : 'OUT and IN in UTC. Without them the pay audit cannot use this flight\'s block.',
        ]];

        if ($kind === LogbookEntryKind::Positioning) {
            $needs[] = ['met' => $leg !== null, 'text' => $leg !== null
                ? 'Linked to your schedule, so the pay audit can credit it as a deadhead.'
                : 'Link to a deadhead leg on your schedule. Unlinked positioning is not credited as deadhead.'];
        } else {
            $needs[] = ['met' => $leg !== null, 'text' => $leg !== null
                ? 'Linked to your schedule, so the pay audit counts it as Kalitta flying.'
                : 'Link to your schedule, or confirm it in the pay audit, so it counts as Kalitta flying.'];
        }

        return $needs;
    }

    /**
     * The pay audit selection carried from the audit, keeping only well-formed values.
     *
     * @return array<string, string>
     */
    private function auditQuery(): array
    {
        $query = [];

        foreach (['mode', 'month', 'from', 'to', 'cutoff'] as $key) {
            $value = $this->audit[$key] ?? null;
            $valid = is_string($value) && match ($key) {
                'mode' => PayAuditSelectionMode::tryFrom($value) !== null,
                'month' => preg_match('/\A[\w \-]{1,40}\z/u', $value) === 1,
                default => preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1,
            };

            if ($valid) {
                $query[$key] = $value;
            }
        }

        return isset($query['mode']) ? $query : [];
    }

    private function auditReturnUrl(): ?string
    {
        $query = $this->auditQuery();

        return $query === [] ? null : route('audits.pay', $query);
    }

    private function entryUrl(string $publicId): string
    {
        return route('logbook.entries.show', array_filter(['entry' => $publicId, 'audit' => $this->auditQuery()]));
    }

    /**
     * The linked flight whose schedule status disagrees with logging it as flown, until the
     * entry's first confirmation. Amendments of a confirmed entry need no new confirmation.
     */
    private function scheduleDiscrepancy(User $user, ?LogbookEntry $entry): ?PilotFlightLeg
    {
        $leg = $entry === null ? $this->leg($user) : $entry->leg;

        return $leg === null || $leg->disposition === ScheduleDisposition::Scheduled || $entry?->isConfirmed() === true ? null : $leg;
    }

    private function scheduleDiscrepancyResolved(User $user): bool
    {
        $discrepancy = $this->scheduleDiscrepancy($user, $this->entry($user));

        if ($discrepancy === null || $this->flownDespiteSchedule) {
            return true;
        }

        $this->addError('flownDespiteSchedule', 'Confirm that you flew this flight. Your schedule shows it as '.strtolower($discrepancy->disposition->label()).'.');

        return false;
    }

    private function prefillFromLeg(PilotFlightLeg $leg): void
    {
        $release = FlightReleaseRevision::query()->where('user_id', $leg->user_id)->where('selected_for_leg_id', $leg->id)->first();
        $this->form = [
            ...$this->form,
            'kind' => $leg->participation === FlightParticipation::Deadhead ? LogbookEntryKind::Positioning->value : LogbookEntryKind::Flight->value,
            'flight_date' => $leg->service_date->toDateString(),
            'flight' => (string) $leg->flight_designator,
            'origin' => $leg->origin,
            'destination' => $leg->destination,
            'tail_number' => (string) ($release->tail_number ?? $leg->tail_number),
            'aircraft_type' => (string) $release?->aircraft_type,
        ];
        $this->prefilledFrom = array_filter([
            'flight' => $leg->flight_designator === null ? null : 'From schedule',
            'origin' => 'From schedule',
            'destination' => 'From schedule',
            'flight_date' => 'From schedule',
            'tail_number' => $release?->tail_number !== null ? 'From release' : ($leg->tail_number !== null ? 'From schedule' : null),
            'aircraft_type' => $release?->aircraft_type !== null ? 'From release' : null,
        ]);
    }

    private function updateLink(User $user, LogbookEntry $entry, ?PilotFlightLeg $leg, string $message): void
    {
        try {
            $entry = $this->saveLogbookDraft->linkLeg($user, $entry, $leg, (int) $this->version);
        } catch (ValidationException $exception) {
            $this->addError('form', (string) $exception->validator->errors()->first());

            return;
        }

        session()->flash('status', $message);
        $this->redirect($this->entryUrl($entry->public_id), navigate: true);
    }

    /**
     * Owned active legs around the entry date that have no logbook entry yet.
     *
     * @return Collection<int, PilotFlightLeg>
     */
    private function linkableLegs(User $user, LogbookEntry $entry): Collection
    {
        return $user->pilotFlightLegs()->active()
            ->whereBetween('service_date', [$entry->flight_date->subDay(), $entry->flight_date->addDay()])
            ->whereNotIn('id', $user->logbookEntries()->whereNotNull('pilot_flight_leg_id')->select('pilot_flight_leg_id'))
            ->orderBy('scheduled_departure_at')->orderBy('public_id')->limit(10)->get();
    }

    private function entry(User $user): ?LogbookEntry
    {
        return $this->entryId === null ? null : $this->ownedEntry($user, $this->entryId);
    }

    private function leg(User $user): ?PilotFlightLeg
    {
        return $this->legId === null ? null : $user->pilotFlightLegs()->where('public_id', $this->legId)->first();
    }

    private function ownedEntry(User $user, string $publicId): LogbookEntry
    {
        return $user->logbookEntries()->with(['currentRevision', 'leg'])->where('public_id', $publicId)->firstOrFail();
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-logbook');

        return $user;
    }
}
