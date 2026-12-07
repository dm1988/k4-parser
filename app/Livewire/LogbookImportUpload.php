<?php

namespace App\Livewire;

use App\Actions\Logbook\PreviewLogbookImport;
use App\Enums\LogbookImportStatus;
use App\Models\LogbookImport;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Fly → Logbook → Import: upload a LogTen Pro "Export Flights (Tab)" report and confirm the
 * time basis of its clock times before any instant is generated.
 */
class LogbookImportUpload extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $export = null;

    public string $timeBasis = 'UTC';

    public string $sourceLogbook = 'LogTen Pro';

    public function mount(): void
    {
        $user = $this->authorizedUser();
        $imports = $user->logbookImports()
            ->where('source_format', LogbookImport::FORMAT_LOGTEN_TAB)
            ->where('status', '!=', LogbookImportStatus::Discarded);
        $lastPreviewId = session()->get('logten.last-preview.'.$user->id);
        $lastPreview = is_string($lastPreviewId) ? (clone $imports)->where('public_id', $lastPreviewId)->first() : null;
        $lastPreview ??= $imports->latest('id')->first();

        if ($lastPreview !== null) {
            $this->sourceLogbook = $lastPreview->source_logbook;
            $this->timeBasis = $lastPreview->time_basis;
        }
    }

    public function preview(PreviewLogbookImport $previewLogbookImport): void
    {
        $user = $this->authorizedUser();
        $validated = $this->validate([
            'export' => ['required', 'file', 'max:20480', 'extensions:txt,tsv,tab'],
            'timeBasis' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'sourceLogbook' => ['required', 'string', 'max:64'],
        ], [
            'export.extensions' => 'Upload the tab-delimited .txt file from LogTen Pro Export Flights (Tab).',
        ]);

        try {
            $import = $previewLogbookImport->handle($user, $validated['export']->getRealPath(), $validated['timeBasis'], trim($validated['sourceLogbook']));
        } catch (ValidationException $exception) {
            $this->addError('export', (string) $exception->validator->errors()->first());

            return;
        } finally {
            $this->export?->delete();
            $this->reset('export');
        }

        session()->put('logten.last-preview.'.$user->id, $import->public_id);
        $this->redirect(route('logbook.imports.show', $import->public_id), navigate: true);
    }

    public function render(): View
    {
        $user = $this->authorizedUser();

        return view('livewire.logbook-import-upload', [
            'imports' => $user->logbookImports()->latest('id')->limit(5)->get(),
            'timeZones' => timezone_identifiers_list(),
        ]);
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-logbook');

        return $user;
    }
}
