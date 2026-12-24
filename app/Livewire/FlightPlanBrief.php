<?php

namespace App\Livewire;

use App\Actions\FlightPlan\BuildFlightPlanPageData;
use App\Actions\FlightPlan\HandleFlightPlanExtraction;
use App\Actions\FlightPlan\SaveUserRampFuel;
use App\Actions\ShouldPromptForCoffee;
use App\Enums\FlightPlanTask;
use App\Exceptions\FlightPlanResultSaveException;
use App\Exceptions\FlightRouteNotFoundException;
use App\Models\User;
use App\Services\Infrastructure\FlightPlanResultStore;
use App\Validation\FlightPlanValidationRules;
use App\View\Models\FlightReleasePageViewModel;
use App\View\Models\FlightReleasePageViewModelFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;
use RuntimeException;
use Throwable;

class FlightPlanBrief extends Component
{
    use WithFileUploads {
        _startUpload as protected startTemporaryUpload;
        _finishUpload as protected finishTemporaryUpload;
    }

    private const string EXTRACTION_COMPLETED_SESSION_KEY = 'flight-plan-brief.extraction-completed';

    private const string COFFEE_PROMPT_SESSION_KEY = 'flight-plan-brief.coffee-prompt';

    public ?TemporaryUploadedFile $flightRelease = null;

    public string $userRampFuelEntry = '';

    #[Locked]
    public ?string $flightPlanKey = null;

    #[Locked]
    public string $activeTask = FlightPlanTask::Overview->value;

    #[Locked]
    public bool $extractionJustCompleted = false;

    #[Locked]
    public bool $usesTaskRoutes = false;

    #[Locked]
    public bool $showReplacementUpload = false;

    protected HandleFlightPlanExtraction $handleFlightPlanExtraction;

    protected ShouldPromptForCoffee $shouldPromptForCoffee;

    protected FlightPlanResultStore $flightPlanResultStore;

    protected BuildFlightPlanPageData $buildFlightPlanPageData;

    protected FlightReleasePageViewModelFactory $flightReleasePageViewModelFactory;

    protected SaveUserRampFuel $saveUserRampFuelAction;

    private ?string $loadedKey = null;

    private ?User $loadedOwner = null;

    /** @var array<string, mixed>|null */
    private ?array $loadedResult = null;

    private ?int $loadedUserRampFuel = null;

    private ?FlightReleasePageViewModel $viewModel = null;

    /** @param array<int, array{name: string, size: int, type: string}> $fileInfo */
    #[Renderless]
    public function _startUpload(string $name, array $fileInfo, bool $isMultiple): void
    {
        $this->authorizedUser();
        abort_unless($name === 'flightRelease', 422);

        $this->recordUploadLifecycle('started', count($fileInfo));
        $this->startTemporaryUpload($name, $fileInfo, $isMultiple);
    }

    public function _finishUpload(string $name, mixed $tmpPath, bool $isMultiple, bool $append = true): void
    {
        $this->authorizedUser();
        abort_unless($name === 'flightRelease', 422);

        if ($tmpPath instanceof Collection) {
            $tmpPath = $tmpPath->all();
        }

        $fileCount = is_array($tmpPath) ? count($tmpPath) : 0;

        if (
            $isMultiple || ! is_array($tmpPath) || ! array_is_list($tmpPath)
            || $fileCount !== 1 || ! is_string($tmpPath[0]) || $tmpPath[0] === ''
        ) {
            $this->recordUploadLifecycle('completion_rejected', $fileCount);
            $this->_uploadErrored($name, json_encode([
                'errors' => ['files.0' => ['The upload could not be completed. Please select the file and try again.']],
            ], JSON_THROW_ON_ERROR), false);

            return;
        }

        $this->recordUploadLifecycle('completion_received', $fileCount, $tmpPath[0]);
        $this->finishTemporaryUpload($name, $tmpPath, $isMultiple, $append);
    }

    private function recordUploadLifecycle(string $phase, int $fileCount, ?string $reference = null): void
    {
        if ($phase !== 'completion_rejected' && ! config('livewire.upload_diagnostics')) {
            return;
        }

        Log::log($phase === 'completion_rejected' ? 'warning' : 'info', 'Flight release upload lifecycle.', [
            'phase' => $phase,
            'component_id' => $this->getId(),
            'file_count' => $fileCount,
            'has_temporary_file' => $this->flightRelease !== null,
            'reference_hash' => $reference === null ? null : hash_hmac('sha256', $reference, (string) config('app.key')),
        ]);
    }

    public function boot(
        HandleFlightPlanExtraction $handleFlightPlanExtraction,
        ShouldPromptForCoffee $shouldPromptForCoffee,
        FlightPlanResultStore $flightPlanResultStore,
        BuildFlightPlanPageData $buildFlightPlanPageData,
        FlightReleasePageViewModelFactory $flightReleasePageViewModelFactory,
        SaveUserRampFuel $saveUserRampFuelAction,
    ): void {
        $this->handleFlightPlanExtraction = $handleFlightPlanExtraction;
        $this->shouldPromptForCoffee = $shouldPromptForCoffee;
        $this->flightPlanResultStore = $flightPlanResultStore;
        $this->buildFlightPlanPageData = $buildFlightPlanPageData;
        $this->flightReleasePageViewModelFactory = $flightReleasePageViewModelFactory;
        $this->saveUserRampFuelAction = $saveUserRampFuelAction;
    }

    public function mount(?string $task = null, bool $usesTaskRoutes = false): void
    {
        $this->usesTaskRoutes = $usesTaskRoutes || request()->routeIs(
            'flight-release.index',
            'flight-release.task',
        );

        $user = auth()->user();

        if (! $user instanceof User || ! $this->canAccessFlightRelease($user)) {
            return;
        }

        $latest = $this->flightPlanResultStore->latest($user);
        if ($latest !== null && Str::isUlid($latest->result_key)) {
            $this->flightPlanKey = $latest->result_key;
            $this->loadedKey = $latest->result_key;
            $this->loadedOwner = $user;
            $payload = $latest->getAttribute('payload');
            $this->loadedResult = is_array($payload) ? $payload : null;
            $userRampFuel = $latest->getAttribute('user_ramp_fuel');
            $this->loadedUserRampFuel = is_int($userRampFuel) ? $userRampFuel : null;
            $this->userRampFuelEntry = $this->currentViewModel()->overviewUserRampFuelEntry();
        }

        if ($this->flightPlanKey === null) {
            if ($this->usesTaskRoutes && $task !== null) {
                $this->redirect(route('flight-release.index'), navigate: true);
            }

            return;
        }

        if ($task === null) {
            if ($this->usesTaskRoutes) {
                $this->navigateToTask(FlightPlanTask::Overview);
            }

            return;
        }

        $selectedTask = FlightPlanTask::fromRouteSlug($task);

        abort_unless(
            $selectedTask !== null && $this->currentViewModel()->isTaskVisible($selectedTask),
            404,
        );

        $this->activeTask = $selectedTask->value;
        $this->restorePostExtractionState();
    }

    public function hydrate(): void
    {
        if (! $this->usesTaskRoutes || $this->flightPlanKey === null) {
            return;
        }

        $user = auth()->user();

        if (! $user instanceof User || ! $this->canAccessFlightRelease($user) || $this->loadResult($user, $this->flightPlanKey) !== null) {
            return;
        }

        $this->forgetBrief();
        $this->reset(['flightRelease', 'flightPlanKey', 'activeTask', 'extractionJustCompleted', 'showReplacementUpload', 'userRampFuelEntry']);
        $this->redirect(route('flight-release.index'), navigate: true);
    }

    public function extractFlightPlan(): void
    {
        $user = $this->authorizedUser();
        $validated = $this->validate(FlightPlanValidationRules::rules(), FlightPlanValidationRules::messages());
        $uploadedFile = $validated['flightRelease'] ?? null;

        if (! $uploadedFile instanceof UploadedFile) {
            throw new LogicException('Validated flight release upload is unavailable.');
        }

        try {
            $this->extractionJustCompleted = false;
            $this->stream(to: 'flight-plan-upload-status', content: 'Upload successful', replace: true);
            $this->streamProgress('Preparing your flight plan…');
            $this->flightPlanKey = $this->handleFlightPlanExtraction->handle($user, $uploadedFile, $this->streamProgress(...));
            $this->forgetBrief();
            $this->reset('userRampFuelEntry');
            $this->dispatch('offline-fuel-release-changed', ownerId: (string) $user->getKey(), flightPlanKey: $this->flightPlanKey);
            $this->activeTask = FlightPlanTask::Overview->value;
            $this->extractionJustCompleted = true;
        } catch (FlightRouteNotFoundException|FlightPlanResultSaveException $exception) {
            $this->resetFailedUpload();
            $this->addError('flightRelease', $exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            report(new RuntimeException('Flight plan extraction failed.', previous: $throwable));

            $this->resetFailedUpload();
            $this->addError('flightRelease', 'We could not process that flight release. Please try again.');

            return;
        }

        $this->reset(['flightRelease', 'showReplacementUpload']);
        $this->resetValidation();
        $shouldPromptForCoffee = $this->shouldPromptForCoffee->handle($user);

        if ($this->usesTaskRoutes) {
            session()->flash(self::EXTRACTION_COMPLETED_SESSION_KEY, true);

            if ($shouldPromptForCoffee) {
                session()->flash(self::COFFEE_PROMPT_SESSION_KEY, true);
            }

            $this->navigateToTask(FlightPlanTask::Overview);

            return;
        }

        $this->dispatch('scroll-to-release-summary');

        if ($shouldPromptForCoffee) {
            $this->dispatch('open-modal', name: 'buy-me-a-coffee');
        }
    }

    public function updatedFlightRelease(): void
    {
        $this->resetValidation('flightRelease');

        if ($this->flightRelease !== null) {
            $this->extractFlightPlan();
        }
    }

    public function extractAnotherFlightPlan(): void
    {
        $this->authorizedUser();

        $this->showReplacementUpload = $this->flightPlanKey !== null && ! $this->showReplacementUpload;
        $this->reset(['flightRelease', 'extractionJustCompleted']);
        $this->resetValidation();
    }

    public function clearResults(): void
    {
        $this->resetToUpload($this->authorizedUser());

        if ($this->usesTaskRoutes) {
            $this->redirect(route('flight-release.index'), navigate: true);
        }
    }

    public function saveUserRampFuel(): void
    {
        $user = $this->authorizedUser();
        $pageData = $this->flightPlanKey === null
            ? null
            : $this->buildFlightPlanPageData->handle($this->loadResult($user, $this->flightPlanKey));

        if ($pageData === null) {
            return;
        }

        $this->resetValidation('userRampFuelEntry');
        $rampFuel = $this->saveUserRampFuelAction->handle($user, $this->flightPlanKey, $pageData, $this->userRampFuelEntry);

        $this->forgetBrief();
        $this->userRampFuelEntry = $rampFuel === null ? '' : (string) (int) $rampFuel->amount;
    }

    public function clearUserRampFuel(): void
    {
        $this->userRampFuelEntry = '';
        $this->saveUserRampFuel();
    }

    public function selectTask(string $task): void
    {
        $this->authorizedUser();

        $selectedTask = FlightPlanTask::tryFrom($task);

        if (
            $selectedTask === null
            || $this->flightPlanKey === null
            || ! $this->currentViewModel()->isTaskVisible($selectedTask)
        ) {
            return;
        }

        $this->activeTask = $selectedTask->value;
        $this->navigateToTask($selectedTask);
    }

    public function render(): View
    {
        $viewModel = $this->currentViewModel();
        $user = auth()->user();
        $activeTask = FlightPlanTask::from($this->activeTask);
        $isResultsView = $viewModel->hasFlightPlan() && ! $this->showReplacementUpload;

        return view('livewire.flight-plan-brief', [
            'activeTaskCase' => $activeTask,
            'model' => $viewModel,
            'isResultsView' => $isResultsView,
            'tasks' => $viewModel->tasks(),
            'hasDelayHistory' => $user instanceof User && $this->canAccessFlightRelease($user)
                && $user->flightDelays()->exists(),
            'fuelCalculatorUrl' => $this->flightPlanKey === null
                ? null
                : route('flight-release.fuel-score', ['flightPlanKey' => $this->flightPlanKey]),
            'bugReportAddress' => (string) config('mail.admin_address', ''),
        ])->title($isResultsView ? $viewModel->pageTitle($activeTask) : 'Flight Plan Brief');
    }

    private function currentViewModel(): FlightReleasePageViewModel
    {
        $user = auth()->user();

        if (! $user instanceof User || $this->flightPlanKey === null || ! $this->canAccessFlightRelease($user)) {
            return $this->flightReleasePageViewModelFactory->make(null);
        }

        $result = $this->loadResult($user, $this->flightPlanKey);

        return $this->viewModel ??= $this->flightReleasePageViewModelFactory->make(
            $this->buildFlightPlanPageData->handle($result, $this->loadedUserRampFuel),
        );
    }

    /** @return array<string, mixed>|null */
    private function loadResult(User $user, string $key): ?array
    {
        if ($this->loadedKey !== $key || $this->loadedOwner !== $user) {
            $this->forgetBrief();
            $this->loadedResult = $this->flightPlanResultStore->get($user, $key);
            $this->loadedUserRampFuel = $this->loadedResult === null ? null : $this->flightPlanResultStore->userRampFuel($user, $key);
            $this->loadedKey = $key;
            $this->loadedOwner = $user;
        }

        return $this->loadedResult;
    }

    private function forgetBrief(): void
    {
        $this->loadedKey = null;
        $this->loadedOwner = null;
        $this->loadedResult = null;
        $this->loadedUserRampFuel = null;
        $this->viewModel = null;
    }

    private function resetToUpload(User $user): void
    {
        if ($this->flightPlanKey !== null) {
            $this->flightPlanResultStore->delete($user, $this->flightPlanKey);
        }

        $this->forgetBrief();
        $this->reset(['flightRelease', 'flightPlanKey', 'activeTask', 'extractionJustCompleted', 'showReplacementUpload', 'userRampFuelEntry']);
        $this->resetValidation();
        $this->dispatch('offline-fuel-release-changed', ownerId: (string) $user->getKey(), flightPlanKey: null);
    }

    private function resetFailedUpload(): void
    {
        $this->reset(['flightRelease', 'extractionJustCompleted', 'showReplacementUpload']);
        $this->resetValidation();
    }

    private function navigateToTask(FlightPlanTask $task): void
    {
        if (! $this->usesTaskRoutes) {
            return;
        }

        $this->redirect(route('flight-release.task', [
            'task' => $task->routeSlug(),
        ]), navigate: true);
    }

    private function restorePostExtractionState(): void
    {
        if (! $this->usesTaskRoutes || ! session()->pull(self::EXTRACTION_COMPLETED_SESSION_KEY, false)) {
            return;
        }

        $this->extractionJustCompleted = true;
        $this->dispatch('scroll-to-release-summary');

        if (session()->pull(self::COFFEE_PROMPT_SESSION_KEY, false)) {
            $this->dispatch('open-modal', name: 'buy-me-a-coffee');
        }
    }

    private function streamProgress(string $message): void
    {
        $this->stream(to: 'flight-plan-progress', content: e($message), replace: true);
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 401);
        abort_unless($user->hasVerifiedEmail(), 403);
        abort_unless((bool) config('features.flight_release.enabled', true), 404);

        Gate::authorize('use-flight-release');

        return $user;
    }

    private function canAccessFlightRelease(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && (bool) config('features.flight_release.enabled', true)
            && Gate::allows('use-flight-release');
    }
}
