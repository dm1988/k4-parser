<?php

namespace App\Livewire;

use App\Actions\PayAudit\RecordDeadheadCarrier;
use App\Actions\PayAudit\RecordPayAuditBatch;
use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\RecordPayAuditInput;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Actions\PayAudit\SavePayAuditRun;
use App\Enums\CompensationContext;
use App\Enums\PayAuditInputType;
use App\Enums\PayAuditSelectionMode;
use App\Models\CompensationPeriodRevision;
use App\Models\PayAuditInput;
use App\Models\User;
use App\Services\PayAudit\PayAuditPreparation;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayPeriodCatalog;
use App\View\Models\PayAuditReportViewModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Review → Audits → Pay: generates the audit from confirmed logbook revisions for a published
 * payroll month or exact UTC dates, lets the pilot confirm flights the logbook cannot place, and
 * saves an immutable run. It reads the logbook and never writes to it.
 *
 * Preparation comes first: its tasks are recomputed from saved records on every render, and the
 * last selection is kept in the session, so opening the page again resumes the same period.
 */
class PayAudit extends Component
{
    #[Url]
    public string $mode = '';

    #[Url]
    public string $month = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $cutoff = '';

    /** Whether the daily table, summary and rules are shown below the preparation steps. */
    #[Url(as: 'details', except: false)]
    public bool $showDetails = false;

    /** The session key holding the last selection that resolved. */
    public const SESSION_SELECTION = 'pay_audit.selection';

    #[Locked]
    public ?string $reviewEntry = null;

    #[Locked]
    public ?string $reviewLeg = null;

    #[Locked]
    public ?string $reviewDate = null;

    #[Locked]
    public ?string $reviewType = null;

    #[Locked]
    public ?int $reviewExpectedId = null;

    public string $reviewValue = '';

    public string $reviewSource = '';

    public string $reviewReason = '';

    /** When the pilot reported for duty on a day off, in UTC, as a datetime-local field sends it. */
    public string $reviewStartsAt = '';

    /** When the pilot was released from duty on a day off, in UTC. */
    public string $reviewEndsAt = '';

    /** The date and statement selected by the pilot. */
    public string $dayDate = '';

    public string $dayQuestion = 'day_status';

    /** The statement being recorded for several Days or deadheads at once. */
    #[Locked]
    public ?string $bulkType = null;

    /**
     * What the pilot can select, with each option's evidence and current answer.
     *
     * @var list<array{subject: string, label: string, detail: ?string, current: ?string}>
     */
    #[Locked]
    public array $bulkOptions = [];

    /** @var list<string> */
    public array $bulkSelected = [];

    public string $bulkValue = '';

    public string $bulkSource = '';

    public string $bulkReason = '';

    /**
     * The changes the pilot reviewed, saved exactly as shown.
     *
     * @var list<array{subject: string, current: ?string, expected_id: ?int, change: 'new'|'changed'|'unchanged'}>
     */
    #[Locked]
    public array $bulkPreview = [];

    /** What the last batch saved, shown until another form opens. */
    #[Locked]
    public ?string $bulkStatus = null;

    public function mount(PayPeriodCatalog $catalog): void
    {
        $this->authorizedUser();
        $today = CarbonImmutable::now('UTC');
        $months = $catalog->months(CompensationContext::Kalitta);
        $remembered = session(self::SESSION_SELECTION);

        if ($this->mode === '' && $this->month === '' && $this->from === '' && $this->to === '' && $this->cutoff === '' && is_array($remembered)) {
            foreach (['mode', 'month', 'from', 'to', 'cutoff'] as $field) {
                $this->{$field} = is_string($remembered[$field] ?? null) ? $remembered[$field] : '';
            }
        }

        if ($this->mode === '') {
            $this->mode = $months->isEmpty() ? PayAuditSelectionMode::ExactDates->value : PayAuditSelectionMode::PayrollMonth->value;
        }

        if ($this->month === '' && $months->isNotEmpty()) {
            $current = $months->first(fn (CompensationPeriodRevision $month): bool => $month->contains($today->toDateString()))
                ?? $months->first(fn (CompensationPeriodRevision $month): bool => $month->starts_on->lessThanOrEqualTo($today))
                ?? $months->last();
            $this->month = $current->label;
        }

        if ($this->from === '' && $this->to === '') {
            $this->from = $today->startOfMonth()->toDateString();
            $this->to = $today->endOfMonth()->toDateString();
        }
    }

    /**
     * Switching to exact dates starts from the published month's bounds, without changing it.
     */
    public function updatedMode(PayPeriodCatalog $catalog): void
    {
        $this->resetErrorBag();

        if ($this->mode === PayAuditSelectionMode::ExactDates->value && $this->month !== '') {
            $month = $catalog->month(CompensationContext::Kalitta, $this->month);

            if ($month !== null) {
                $this->from = $month->starts_on->toDateString();
                $this->to = $month->ends_on->toDateString();
            }
        }
    }

    public function generate(): void
    {
        $this->authorizedUser();
        $this->resetErrorBag();
        $this->closeReview();
        $this->cancelBulk();
    }

    public function saveRun(ResolvePayAuditSelection $resolve, SavePayAuditRun $save): void
    {
        $user = $this->authorizedUser();
        $run = $save->handle($user, $resolve->handle($this->selectionInput()));

        $this->redirectRoute('audits.pay.runs.show', ['run' => $run], navigate: true);
    }

    public function startReview(string $entryPublicId, string $type): void
    {
        $user = $this->authorizedUser();
        $inputType = PayAuditInputType::tryFrom($type);
        $entry = $user->logbookEntries()->where('public_id', $entryPublicId)->first();
        abort_unless(in_array($inputType, [PayAuditInputType::Inclusion, PayAuditInputType::BlockBasis], true) && $entry !== null, 404);

        $this->keepReportUnlessErrorsShown();
        $this->closeReview();
        $this->resetErrorBag();
        $this->reviewEntry = $entry->public_id;
        $this->reviewType = $inputType->value;
        $active = $this->activeReview(PayAuditInput::activeKey($user, CompensationContext::Kalitta, $entry, $inputType));
        $this->reviewValue = $inputType === PayAuditInputType::BlockBasis ? 'reported_total' : 'include';

        if ($inputType === PayAuditInputType::Inclusion || $active?->logbook_entry_revision_id === $entry->current_revision_id) {
            $this->prefillReview($active);
        }
    }

    /**
     * Opens the carrier confirmation for one of the pilot's deadhead legs (§5.H.1).
     */
    public function startDeadheadReview(string $legPublicId): void
    {
        $user = $this->authorizedUser();
        $leg = $user->pilotFlightLegs()->active()->where('public_id', $legPublicId)->first();
        abort_if($leg === null, 404);

        $this->keepReportUnlessErrorsShown();
        $this->closeReview();
        $this->resetErrorBag();
        $this->reviewLeg = $leg->public_id;
        $this->reviewType = PayAuditInputType::DeadheadCarrier->value;
        $active = $this->activeReview(PayAuditInput::activeLegKey($user, CompensationContext::Kalitta, $leg, PayAuditInputType::DeadheadCarrier));

        if ($active?->pilot_flight_leg_revision === $leg->revision) {
            $this->prefillReview($active);
        }
    }

    /**
     * Opens a statement about one UTC Day: whether it was a Scheduled Duty Free Day Off (§5.L) or
     * a company-assigned one-in-seven (§5.D.6).
     */
    public function startDayReview(string $type, ?string $date = null): void
    {
        $user = $this->authorizedUser();
        $inputType = PayAuditInputType::tryFrom($type);
        abort_unless(in_array($inputType, RecordPayAuditDay::TYPES, true), 404);
        $date ??= $this->dayDate;

        if (CarbonImmutable::hasFormat($date, 'Y-m-d') === false) {
            $this->addError('dayDate', 'Choose a Day.');

            return;
        }

        $this->keepReportUnlessErrorsShown();
        $this->closeReview();
        $this->resetErrorBag();
        $this->dayDate = $date;
        $this->dayQuestion = $inputType->value;
        $this->reviewDate = $date;
        $this->reviewType = $inputType->value;
        $this->prefillReview($this->activeReview(PayAuditInput::activeDateKey($user, CompensationContext::Kalitta, $date, $inputType)));
    }

    private function activeReview(string $key): ?PayAuditInput
    {
        $input = PayAuditInput::query()->where('active_key', $key)->first();
        $this->reviewExpectedId = $input?->id;

        return $input;
    }

    private function prefillReview(?PayAuditInput $input): void
    {
        if ($input !== null) {
            $this->reviewValue = $input->value;
            $this->reviewSource = (string) $input->source;
            $this->reviewReason = (string) $input->reason;
            $this->reviewStartsAt = $input->duty_started_at?->utc()->format('Y-m-d\TH:i') ?? '';
            $this->reviewEndsAt = $input->duty_ended_at?->utc()->format('Y-m-d\TH:i') ?? '';
        }
    }

    public function submitReview(RecordPayAuditInput $record, RecordDeadheadCarrier $recordCarrier, RecordPayAuditDay $recordDay): void
    {
        $user = $this->authorizedUser();
        $type = PayAuditInputType::tryFrom((string) $this->reviewType);
        $isDay = in_array($type, RecordPayAuditDay::TYPES, true);
        $subject = match (true) {
            $isDay => $this->reviewDate,
            $type === PayAuditInputType::DeadheadCarrier => $this->reviewLeg,
            default => $this->reviewEntry,
        };
        abort_if($type === null || $subject === null, 404);
        $this->resetErrorBag();
        $input = ['value' => $this->reviewValue, 'source' => $this->reviewSource, 'reason' => $this->reviewReason];

        if ($type === PayAuditInputType::DayOffDuty) {
            $input = [...$input, 'starts_at' => $this->reviewStartsAt, 'ends_at' => $this->reviewEndsAt];
        }

        try {
            match (true) {
                $isDay => $recordDay->handle($user, $subject, $type, $input, $this->reviewExpectedId),
                $type === PayAuditInputType::DeadheadCarrier => $recordCarrier->handle($user, $subject, $input, $this->reviewExpectedId),
                default => $record->handle($user, $subject, $type, $input, $this->reviewExpectedId),
            };
        } catch (ValidationException $exception) {
            $this->setErrorBag(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [match ($key) {
                'value', 'source', 'reason' => 'review'.ucfirst($key),
                'starts_at' => 'reviewStartsAt',
                'ends_at' => 'reviewEndsAt',
                default => $key,
            } => $messages])->all());

            return;
        }

        $this->closeReview();
    }

    /**
     * Opens the form that records one answer for several selected Days or deadheads.
     */
    public function startBulk(string $type, ResolvePayAuditSelection $resolve, PayAuditReportBuilder $builder, PayAuditPreparation $preparation): void
    {
        $user = $this->authorizedUser();
        $inputType = PayAuditInputType::tryFrom($type);
        abort_unless(RecordPayAuditBatch::supports($inputType), 404);
        $selection = $resolve->handle($this->selectionInput());

        $this->closeReview();
        $this->cancelBulk();
        $this->resetErrorBag();
        $this->bulkStatus = null;
        $this->bulkType = $inputType->value;
        $this->bulkOptions = $preparation->bulkOptions($user, $selection, $builder->build($user, $selection), $inputType);
    }

    /**
     * Shows each selected item's current answer and what saving would change, before anything
     * is saved.
     */
    public function previewBulk(RecordPayAuditBatch $batch): void
    {
        $user = $this->authorizedUser();
        $type = PayAuditInputType::tryFrom((string) $this->bulkType);
        abort_if($type === null, 404);
        $this->resetErrorBag();
        $offered = array_column($this->bulkOptions, 'subject');
        $selected = array_values(array_filter($offered, fn (string $subject): bool => in_array($subject, $this->bulkSelected, true)));

        try {
            $this->bulkPreview = $batch->preview($user, $type, $selected, $this->bulkInput());
        } catch (ValidationException $exception) {
            $this->setBulkErrors($exception);
        }
    }

    public function editBulk(): void
    {
        $this->bulkPreview = [];
    }

    public function saveBulk(RecordPayAuditBatch $batch): void
    {
        $user = $this->authorizedUser();
        $type = PayAuditInputType::tryFrom((string) $this->bulkType);
        abort_if($type === null || $this->bulkPreview === [], 404);
        $this->resetErrorBag();

        try {
            $saved = $batch->handle($user, $type, $this->bulkPreview, $this->bulkInput());
        } catch (ValidationException $exception) {
            $this->bulkPreview = [];
            $this->setBulkErrors($exception);

            return;
        }

        $this->cancelBulk();
        $this->bulkStatus = trans_choice('{0} Nothing changed: every selected item already had that answer.|{1} Saved :count answer.|[2,*] Saved :count answers.', $saved, ['count' => $saved]);
    }

    public function cancelBulk(): void
    {
        $this->bulkType = null;
        $this->bulkOptions = [];
        $this->bulkSelected = [];
        $this->bulkValue = '';
        $this->bulkSource = '';
        $this->bulkReason = '';
        $this->bulkPreview = [];
    }

    /**
     * @return array{value: string, source: string, reason: string}
     */
    private function bulkInput(): array
    {
        return ['value' => $this->bulkValue, 'source' => $this->bulkSource, 'reason' => $this->bulkReason];
    }

    private function setBulkErrors(ValidationException $exception): void
    {
        $this->setErrorBag(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [match (true) {
            in_array($key, ['value', 'source', 'reason'], true) => 'bulk'.ucfirst($key),
            str_starts_with($key, 'subjects') => 'bulkSelected',
            default => 'bulk',
        } => $messages])->all());
    }

    public function cancelReview(): void
    {
        $this->authorizedUser();
        $this->keepReportUnlessErrorsShown();
        $this->closeReview();
    }

    /**
     * The review forms are always on the page and shown on the client from the review properties,
     * so opening or closing one changes nothing the report is built from. Skipping the render
     * avoids rebuilding the report; it still runs when errors from an earlier attempt are on the
     * page, so the next render clears them.
     */
    private function keepReportUnlessErrorsShown(): void
    {
        if ($this->getErrorBag()->isEmpty()) {
            $this->skipRender();
        }
    }

    private function closeReview(): void
    {
        $this->reviewEntry = null;
        $this->reviewLeg = null;
        $this->reviewDate = null;
        $this->reviewType = null;
        $this->reviewExpectedId = null;
        $this->reviewValue = '';
        $this->reviewSource = '';
        $this->reviewReason = '';
        $this->reviewStartsAt = '';
        $this->reviewEndsAt = '';
    }

    public function render(PayPeriodCatalog $catalog, ResolvePayAuditSelection $resolve, PayAuditReportBuilder $builder, PayAuditPreparation $preparation): View
    {
        $user = $this->authorizedUser();
        $selection = null;
        $payload = null;

        try {
            $selection = $resolve->handle($this->selectionInput());
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }

        if ($selection !== null) {
            session()->put(self::SESSION_SELECTION, $this->selectionInput());
            $payload = $builder->build($user, $selection);
        }

        return view('livewire.pay-audit', [
            'months' => $catalog->months(CompensationContext::Kalitta),
            'resolved' => $selection,
            'report' => $payload === null ? null : PayAuditReportViewModel::make($payload),
            'preparation' => $selection === null ? null : $preparation->build($user, $selection, $payload),
            'runs' => $user->payAuditRuns()->latest('id')->limit(10)->get(),
            'modes' => PayAuditSelectionMode::cases(),
            'pilotName' => $user->name,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function selectionInput(): array
    {
        return ['mode' => $this->mode, 'month' => $this->month, 'from' => $this->from, 'to' => $this->to, 'cutoff' => $this->cutoff];
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pay-audit');

        return $user;
    }
}
