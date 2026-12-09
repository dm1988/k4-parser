<?php

namespace App\Livewire;

use App\Actions\Logbook\ResolveLogbookDuplicate;
use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntry;
use App\Models\User;
use App\Services\Logbook\LogbookDuplicateFinder;
use App\Services\Logbook\LogbookTotals;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use App\View\Presenters\Logbook\FlightMatchPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Fly → Logbook: entries by date with filters for type, aircraft, and confirmation status,
 * and totals from confirmed revisions only. Likely duplicate entries are listed above the
 * totals until the pilot calls them separate flights or marks one as the duplicate.
 */
class Logbook extends Component
{
    use WithPagination;

    #[Url]
    public string $kind = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $tail = '';

    public function mount(): void
    {
        $this->authorizedUser();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['kind', 'status', 'tail'], true)) {
            $this->resetPage();
        }
    }

    public function markSeparate(ResolveLogbookDuplicate $resolve, string $firstId, string $secondId, int $firstRevisionId, int $secondRevisionId): void
    {
        $user = $this->authorizedUser();
        $this->resolveDuplicate(fn () => $resolve->separate($user, $this->ownedEntry($user, $firstId), $this->ownedEntry($user, $secondId), $firstRevisionId, $secondRevisionId),
            'Marked as separate flights. Both entries count.');
    }

    /**
     * Marks one entry of a pair as a duplicate of the other. Nothing is deleted.
     */
    public function markDuplicate(ResolveLogbookDuplicate $resolve, string $duplicateId, string $keptId, int $duplicateRevisionId, int $keptRevisionId): void
    {
        $user = $this->authorizedUser();
        $this->resolveDuplicate(fn () => $resolve->markDuplicate($user, $this->ownedEntry($user, $duplicateId), $this->ownedEntry($user, $keptId), $duplicateRevisionId, $keptRevisionId),
            'Marked as a duplicate. It is kept with its history and no longer counts; restore it from the entry.');
    }

    public function render(LogbookTotals $totals, LogbookDuplicateFinder $duplicates, FlightMatchPresenter $matches): View
    {
        $user = $this->authorizedUser();
        $kind = LogbookEntryKind::tryFrom($this->kind);
        $tail = ScheduleObservationNormalizer::tail($this->tail);
        $entries = $user->logbookEntries()->with(['currentRevision', 'leg'])
            ->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind))
            ->when($this->status === 'draft', fn (Builder $query) => $query->whereNull('current_revision_id'))
            ->when($this->status === 'confirmed', fn (Builder $query) => $query->whereNotNull('current_revision_id')->whereNull('draft'))
            ->when($this->status === 'amending', fn (Builder $query) => $query->whereNotNull('current_revision_id')->whereNotNull('draft'))
            ->when(trim($this->tail) !== '', fn (Builder $query) => $query->whereHas('currentRevision', fn (Builder $revision) => $revision->where('tail_number', $tail ?? '')))
            ->orderByDesc('flight_date')->orderByDesc('id')
            ->paginate(50);

        return view('livewire.logbook', [
            'entries' => $entries,
            'totals' => $totals->forUser($user),
            'duplicates' => $matches->duplicatePairs($duplicates->pairs($user)),
            'kinds' => LogbookEntryKind::cases(),
            'exportQuery' => array_filter(['kind' => $kind?->value, 'tail' => $tail]),
            'canUsePayAudit' => $user->canUsePayAudit(),
        ]);
    }

    private function resolveDuplicate(callable $decision, string $message): void
    {
        try {
            $decision();
        } catch (ValidationException $exception) {
            $this->addError('duplicates', (string) $exception->validator->errors()->first());

            return;
        }

        session()->flash('status', $message);
    }

    private function ownedEntry(User $user, string $publicId): LogbookEntry
    {
        return $user->logbookEntries()->where('public_id', $publicId)->firstOrFail();
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-logbook');

        return $user;
    }
}
