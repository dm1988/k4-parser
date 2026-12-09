<?php

namespace App\Livewire;

use App\Actions\Logbook\ApplyLogbookImport;
use App\Enums\LogbookEntryKind;
use App\Enums\LogbookImportOutcome;
use App\Enums\LogbookImportStatus;
use App\Models\LogbookImport;
use App\Models\LogbookImportRow;
use App\Models\User;
use App\View\Presenters\Logbook\FlightMatchPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Reviews a logbook import before applying it. Every logical record has an outcome and a
 * reason; new records are selected by default, while changed records and possible
 * duplicates are applied only when the pilot selects them. A possible duplicate shows each
 * candidate entry with its differences and provenance, and can be matched to it instead.
 * A record that belongs to one schedule leg shows it, linked on apply unless the pilot
 * clears it.
 */
class LogbookImportReview extends Component
{
    use WithPagination;

    #[Locked]
    public string $importId = '';

    /** @var list<int> */
    public array $selected = [];

    /** @var list<int> Rows whose suggested schedule leg is linked when they are applied. */
    public array $linkLegs = [];

    #[Url]
    public string $show = '';

    public function mount(string $import): void
    {
        $record = $this->ownedImport($this->authorizedUser(), $import);
        $this->importId = $record->public_id;
        $this->selected = $this->unappliedIds($record, [LogbookImportOutcome::New]);
        $this->linkLegs = $record->rows()->whereNull('applied_at')->whereIn('outcome', [LogbookImportOutcome::New, LogbookImportOutcome::PossibleMatch])
            ->orderBy('id')->get()->filter(fn (LogbookImportRow $row): bool => is_int($row->normalized['leg'] ?? null))
            ->map(fn (LogbookImportRow $row): int => $row->id)->values()->all();
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function selectOutcome(string $outcome): void
    {
        $import = $this->ownedImport($this->authorizedUser(), $this->importId);
        $case = LogbookImportOutcome::tryFrom($outcome);

        if ($case !== null && $case->isSelectable()) {
            $this->selected = array_values(array_unique([...$this->selectedIds(), ...$this->unappliedIds($import, [$case])]));
        }
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function apply(ApplyLogbookImport $applyLogbookImport): void
    {
        $user = $this->authorizedUser();
        $import = $this->ownedImport($user, $this->importId);

        try {
            $counts = $applyLogbookImport->handle($user, $import, $this->selectedIds(), $this->ids($this->linkLegs));
        } catch (ValidationException $exception) {
            $this->addError('apply', (string) $exception->validator->errors()->first());

            return;
        }

        $this->selected = [];
        session()->flash('status', sprintf('Import applied: %d added, %d amended, %d already imported, %d skipped because the source changed since this preview.', $counts['created'], $counts['amended'], $counts['duplicate'], $counts['skipped']));
    }

    /**
     * Matches a possible duplicate to one of its candidate entries, keeping the entry's facts
     * or, with `amend`, recording the imported values as a new revision of it.
     */
    public function matchToEntry(ApplyLogbookImport $applyLogbookImport, int $rowId, string $entryId, int $revisionId, bool $amend = false): void
    {
        $user = $this->authorizedUser();
        $import = $this->ownedImport($user, $this->importId);
        $entry = $user->logbookEntries()->where('public_id', $entryId)->firstOrFail();

        try {
            $outcome = $applyLogbookImport->matchToEntry($user, $import, $rowId, $entry, $revisionId, $amend);
        } catch (ValidationException $exception) {
            $this->addError('apply', (string) $exception->validator->errors()->first());

            return;
        }

        $this->selected = array_values(array_diff($this->selectedIds(), [$rowId]));
        session()->flash('status', $outcome === 'amended'
            ? 'Matched to your entry and updated it with the imported values. The earlier revision is kept.'
            : 'Matched to your entry. Its facts are unchanged, and a later import of this record will be recognized.');
    }

    public function discard(): void
    {
        $import = $this->ownedImport($this->authorizedUser(), $this->importId);
        $import->rows()->whereNull('applied_at')->delete();
        $import->forceFill(['status' => LogbookImportStatus::Discarded])->save();
        session()->flash('status', 'Import discarded. Rows you had not applied were removed.');
        $this->redirect(route('logbook.imports.create'), navigate: true);
    }

    public function render(FlightMatchPresenter $matches): View
    {
        $import = $this->ownedImport($this->authorizedUser(), $this->importId);
        $outcome = LogbookImportOutcome::tryFrom($this->show);
        $rows = $import->rows()
            ->when($outcome !== null, fn (Builder $query) => $query->where('outcome', $outcome))
            ->orderBy('record_number')
            ->paginate(100);

        return view('livewire.logbook-import-review', [
            'import' => $import,
            'reconciliation' => $matches->importRows($this->authorizedUser(), $rows->getCollection()),
            'counts' => $import->rows()->toBase()->selectRaw('outcome, count(*) as total')->groupBy('outcome')->pluck('total', 'outcome')->map(fn (mixed $count): int => (int) $count)->all(),
            'appliedCount' => $import->rows()->whereNotNull('applied_at')->count(),
            'rows' => $rows,
            'selection' => $this->selectionTotals($import),
            'outcomes' => LogbookImportOutcome::cases(),
            'blocking' => $import->file_notes['blocking'] ?? null,
            'fileNotes' => $import->file_notes['notes'] ?? [],
        ]);
    }

    /**
     * @return array<string, array{label: string, entries: int, total: int}>
     */
    private function selectionTotals(LogbookImport $import): array
    {
        $totals = [];

        $import->rows()->whereIn('id', $this->selectedIds())->whereNull('applied_at')->orderBy('id')
            ->each(function (LogbookImportRow $row) use (&$totals): void {
                $attributes = $row->normalized['attributes'] ?? null;
                $kind = is_array($attributes) ? LogbookEntryKind::tryFrom((string) ($attributes['kind'] ?? '')) : null;

                if ($kind === null) {
                    return;
                }

                $totals[$kind->value] ??= ['label' => $kind->label(), 'entries' => 0, 'total' => 0];
                $totals[$kind->value]['entries']++;
                $totals[$kind->value]['total'] += (int) ($attributes['total_seconds'] ?? 0);
            }, 500);

        return $totals;
    }

    /**
     * @param  list<LogbookImportOutcome>  $outcomes
     * @return list<int>
     */
    private function unappliedIds(LogbookImport $import, array $outcomes): array
    {
        return $import->rows()->whereIn('outcome', $outcomes)->whereNull('applied_at')->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return list<int>
     */
    private function selectedIds(): array
    {
        return $this->ids($this->selected);
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<int>
     */
    private function ids(array $values): array
    {
        return array_values(array_unique(array_map('intval', array_filter($values, 'is_numeric'))));
    }

    private function ownedImport(User $user, string $publicId): LogbookImport
    {
        return $user->logbookImports()->where('public_id', $publicId)->firstOrFail();
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-logbook');

        return $user;
    }
}
