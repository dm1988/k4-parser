<?php

namespace App\Livewire;

use App\Actions\Extract\HandleExtractExecution;
use App\Actions\ShouldPromptForCoffee;
use App\DTOs\ExtractedResultData;
use App\Enums\ScheduleEventType;
use App\Exceptions\ExtractSourceResolutionException;
use App\Models\User;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\Infrastructure\RosterImportQueue;
use App\Services\Schedule\JcaScheduleProcessor;
use App\Validation\ExtractValidationRules;
use App\View\Models\Extract\ExtractPageViewModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;

class ScheduleExtractor extends Component
{
    use WithFileUploads;

    private const VIEW_UPLOAD = 'upload';

    private const VIEW_RESULTS = 'results';

    #[Locked]
    public string $view = self::VIEW_UPLOAD;

    #[Locked]
    public bool $reviewSchedule = false;

    /** @var list<TemporaryUploadedFile> */
    public array $files = [];

    public string $text = '';

    /** @var list<string> */
    public array $eventTypes = [];

    #[Locked]
    public ?string $parseKey = null;

    /** @var list<array{filename: string, error: string}> */
    #[Locked]
    public array $failedFiles = [];

    protected HandleExtractExecution $handleExtractExecution;

    protected JcaScheduleProcessor $jcaScheduleProcessor;

    protected EngineResultCache $engineResultCache;

    protected ShouldPromptForCoffee $shouldPromptForCoffee;

    protected RosterImportQueue $rosterImportQueue;

    public function boot(
        HandleExtractExecution $handleExtractExecution,
        JcaScheduleProcessor $jcaScheduleProcessor,
        EngineResultCache $engineResultCache,
        ShouldPromptForCoffee $shouldPromptForCoffee,
        RosterImportQueue $rosterImportQueue,
    ): void {
        $this->rosterImportQueue = $rosterImportQueue;
        $this->handleExtractExecution = $handleExtractExecution;
        $this->jcaScheduleProcessor = $jcaScheduleProcessor;
        $this->engineResultCache = $engineResultCache;
        $this->shouldPromptForCoffee = $shouldPromptForCoffee;
    }

    public function mount(bool $reviewSchedule = false): void
    {
        $this->reviewSchedule = $reviewSchedule;

        if ($this->reviewSchedule) {
            $this->authorizedUser();

            return;
        }

        $result = $this->engineResultCache->latest();
        $viewModel = ExtractPageViewModel::fromResult($result);

        $this->eventTypes = $viewModel->selectedTypes;
        $this->parseKey = $result?->parseKey;
        $this->view = $result === null ? self::VIEW_UPLOAD : self::VIEW_RESULTS;
    }

    public function extractRoster(): void
    {
        $user = $this->authorizedUser();

        $validated = $this->validate($this->rules(), $this->messages());
        $files = $this->resolveValidatedFiles($validated);
        $text = is_string($validated['text'] ?? null) && filled($validated['text'])
            ? $validated['text']
            : null;
        $eventTypes = $this->reviewSchedule ? [] : array_values(array_filter(
            is_array($validated['eventTypes'] ?? null) ? $validated['eventTypes'] : [],
            static fn (mixed $eventType): bool => is_string($eventType),
        ));
        $this->eventTypes = $eventTypes;
        $sourceType = $this->resolveSourceType($files);
        $this->failedFiles = [];

        if ($this->reviewSchedule) {
            $this->queueRosters($user, $files, $text, $sourceType);

            return;
        }

        try {
            $parseKey = $this->extractOne($user, $files, $text, $eventTypes, $sourceType);
        } catch (ExtractSourceResolutionException $exception) {
            $this->addExtractErrors($exception);

            $this->view = self::VIEW_UPLOAD;

            return;
        }

        if ($parseKey === null) {
            $this->addError('files', 'No calendar events were found in that schedule. Try another file or adjust the event filters.');
            $this->view = self::VIEW_UPLOAD;

            return;
        }

        $this->reset('files');
        $this->resetValidation();
        $this->view = self::VIEW_RESULTS;

        if ($this->failedFiles !== []) {
            $this->dispatch('open-modal', name: 'schedule-extraction-errors');
        } elseif ($this->shouldPromptForCoffee->handle($user)) {
            $this->dispatch('open-modal', name: 'buy-me-a-coffee');
        }
    }

    /**
     * Extract an upload for review. Each PDF is a roster of its own; screenshots, like pasted
     * text, are parts of one roster. A roster that fails does not stop the others.
     *
     * @param  list<UploadedFile>  $files
     */
    private function queueRosters(User $user, array $files, ?string $text, string $sourceType): void
    {
        $rosters = $sourceType === 'pdf' ? array_map(static fn (UploadedFile $file): array => [$file], $files) : [$files];
        $queued = [];

        foreach ($rosters as $roster) {
            $filename = match (count($roster)) {
                0 => 'Pasted text',
                1 => $roster[0]->getClientOriginalName(),
                default => count($roster).' screenshots',
            };

            try {
                $parseKey = $this->extractOne($user, $roster, $text, [], $sourceType);
                $error = 'No calendar events were found in that schedule. Try another file.';
            } catch (ExtractSourceResolutionException $exception) {
                if (count($rosters) === 1) {
                    $this->addExtractErrors($exception);

                    return;
                }

                $parseKey = null;
                $error = $exception->getMessage();
            }

            if ($parseKey === null) {
                $this->addError('files', count($rosters) === 1 ? $error : $filename.': '.$error);
                $queued[] = ['filename' => $filename, 'error' => $error];

                continue;
            }

            $created = $this->engineResultCache->evidence($parseKey)['document']['created_at'] ?? [];
            $queued[] = ['parse_key' => $parseKey, 'filename' => $filename, 'created_at' => count($created) === 1 ? $created[0] : null];
        }

        if (array_filter($queued, static fn (array $roster): bool => isset($roster['parse_key'])) === []) {
            return;
        }

        $this->parseKey = $this->rosterImportQueue->add($queued);
        $this->reset('files');
        $this->resetValidation();
        $this->redirectRoute('schedule.imports.roster', ['parseKey' => $this->parseKey], navigate: true);
    }

    /**
     * Extract one roster and keep its evidence for review.
     *
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $eventTypes
     * @return ?string The parse key, or null when the roster shows no events.
     *
     * @throws ExtractSourceResolutionException
     *
     * @phpstan-impure
     */
    private function extractOne(User $user, array $files, ?string $text, array $eventTypes, string $sourceType): ?string
    {
        $payload = $this->handleExtractExecution->handle(
            userId: $user->id,
            sourceType: $sourceType,
            parserType: $sourceType === 'image' ? 'screenshot' : 'unknown',
            file: $files,
            operation: fn (): array => $this->jcaScheduleProcessor->extractRoster($files, $text, $eventTypes),
        );
        $result = $payload['result'];

        if (($result->parsed['calendar_events'] ?? []) === []) {
            return null;
        }

        $this->parseKey = $result->parseKey;
        $this->failedFiles = $payload['failed_files'] ?? [];
        $this->engineResultCache->putEvidence((string) $result->parseKey, [
            'conflict_count' => count($payload['parsed']['merge_conflicts'] ?? []),
            'events' => array_values($payload['parsed']['calendar_events'] ?? []),
            'failed_file_count' => count($this->failedFiles),
            'failed_files' => $this->failedFiles,
            'files' => array_filter(array_column($payload['parsed']['sources'] ?? [], 'filename', 'id')),
            'document' => $payload['parsed']['roster_document'] ?? [],
            'source' => $sourceType === 'pasted_text' ? 'text' : $sourceType,
            'extract_request_id' => $payload['extract_request_id'],
        ]);

        return (string) $result->parseKey;
    }

    public function updatedFiles(): void
    {
        $this->resetValidation(['files', 'files.*']);

        $isPdf = static fn (mixed $file): bool => $file instanceof TemporaryUploadedFile && $file->getMimeType() === 'application/pdf';

        if ($this->reviewSchedule && $this->files !== [] && array_all($this->files, $isPdf)) {
            $this->extractRoster();
        }
    }

    public function updatedText(): void
    {
        $this->resetValidation('text');
    }

    public function extractAnotherRoster(): void
    {
        $this->authorizedUser();

        $this->view = self::VIEW_UPLOAD;
        $this->resetRosterForm();
    }

    public function placeholder(): string
    {
        return '<div><p role="status" class="text-sm text-[#4A5568] dark:text-slate-300">Loading import form…</p></div>';
    }

    public function render(): View
    {
        $user = auth()->user();
        $canUsePilotSchedule = $user?->canUsePilotSchedule() ?? false;

        return view('livewire.schedule-extractor', [
            'available' => ($user?->canUseScheduleExtractor() ?? false)
                && (! $this->reviewSchedule || $canUsePilotSchedule),
            'canSaveToSchedule' => $this->parseKey !== null && $canUsePilotSchedule
                && $this->engineResultCache->evidence($this->parseKey) !== null,
            'filterOptions' => ScheduleEventType::filterable(),
            'bugReportAddress' => (string) config('mail.admin_address', ''),
            'viewModel' => $this->view === self::VIEW_RESULTS
                ? ExtractPageViewModel::fromResult($this->currentResult())
                : null,
        ]);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return ExtractValidationRules::rosterRules(eventTypesField: 'eventTypes', separatePdfs: $this->reviewSchedule);
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ExtractValidationRules::rosterMessages(eventTypesField: 'eventTypes');
    }

    private function currentResult(): ?ExtractedResultData
    {
        if ($this->parseKey !== null) {
            $result = $this->engineResultCache->get($this->parseKey);

            if ($result !== null) {
                return $result;
            }
        }

        return $this->engineResultCache->latest();
    }

    private function resetRosterForm(): void
    {
        $this->reset(['files', 'text', 'failedFiles']);
        $this->resetValidation();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<UploadedFile>
     */
    private function resolveValidatedFiles(array $validated): array
    {
        $files = $validated['files'] ?? [];

        if (! is_array($files)) {
            return [];
        }

        return array_values(array_filter(
            $files,
            static fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
    }

    /** @param list<UploadedFile> $files */
    private function resolveSourceType(array $files): string
    {
        if ($files === []) {
            return 'pasted_text';
        }

        return match ($files[0]->getMimeType()) {
            'application/pdf' => 'pdf',
            'image/jpeg',
            'image/png',
            'image/webp' => 'image',
            default => throw new LogicException('Validated upload has an unsupported MIME type.'),
        };
    }

    private function addExtractErrors(ExtractSourceResolutionException $exception): void
    {
        foreach ($exception->errors() as $key => $messages) {
            $livewireKey = $this->livewireErrorKey($key);

            foreach ((array) $messages as $message) {
                $this->addError($livewireKey, (string) $message);
            }
        }
    }

    private function livewireErrorKey(string $key): string
    {
        if ($key === 'file') {
            return 'files';
        }

        if ($key === 'event_types') {
            return 'eventTypes';
        }

        if (str_starts_with($key, 'event_types.')) {
            return 'eventTypes.'.substr($key, strlen('event_types.'));
        }

        return $key;
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 401);

        Gate::authorize('use-schedule-extractor');

        if ($this->reviewSchedule) {
            Gate::authorize('use-pilot-schedule');
        }

        return $user;
    }
}
