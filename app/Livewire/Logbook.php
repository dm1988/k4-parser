<?php

namespace App\Livewire;

use App\Enums\LogbookEntryKind;
use App\Models\User;
use App\Services\Logbook\LogbookTotals;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Fly → Logbook: entries by date with filters for type, aircraft, and confirmation status,
 * and totals from confirmed revisions only.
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

    public function render(LogbookTotals $totals): View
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
            'kinds' => LogbookEntryKind::cases(),
            'exportQuery' => array_filter(['kind' => $kind?->value, 'tail' => $tail]),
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
