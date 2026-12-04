<?php

namespace App\Livewire;

use App\Enums\ReleaseLinkStatus;
use App\Models\FlightDelay;
use App\Models\FlightReleaseRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Infrastructure\FlightPlanResultStore;
use App\Services\PilotSchedule\ReleaseLegMatcher;
use App\Services\PilotSchedule\ReleaseLinker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Fly → Dispatch → Saved releases: every release the pilot saved to the timeline, with its
 * link to a leg, the selected revision for that leg, and its own reopen and delete actions.
 */
class SavedFlightReleases extends Component
{
    use WithPagination;

    /** Shows a single saved release, as opened from search or another workflow. */
    #[Url]
    public string $release = '';

    protected ReleaseLinker $linker;

    protected ReleaseLegMatcher $matcher;

    protected FlightPlanResultStore $store;

    public function boot(ReleaseLinker $linker, ReleaseLegMatcher $matcher, FlightPlanResultStore $store): void
    {
        $this->linker = $linker;
        $this->matcher = $matcher;
        $this->store = $store;
    }

    public function mount(): void
    {
        $this->authorizedUser();
    }

    public function link(string $releaseId, string $legId): void
    {
        $user = $this->authorizedUser();
        $release = $this->release($user, $releaseId);
        $leg = $this->matcher->suggestions($user, $release)->first(fn (PilotFlightLeg $leg): bool => $leg->public_id === $legId);

        if ($leg === null) {
            $this->addError('releases', 'That flight is no longer available for this release. Reload and choose again.');

            return;
        }

        DB::transaction(fn () => $this->linker->link($release, $leg));
        session()->flash('status', 'Linked '.$release->displayDesignator().' to '.$leg->displayDesignator().' '.$leg->routeLabel().' on '.$leg->service_date->format('M j').'.');
    }

    public function select(string $releaseId): void
    {
        $user = $this->authorizedUser();
        $release = $this->release($user, $releaseId);

        if ($release->link_status !== ReleaseLinkStatus::Linked) {
            $this->addError('releases', 'Link this release to a flight before selecting it.');

            return;
        }

        DB::transaction(fn () => $this->linker->select($release));
        session()->flash('status', 'Selected '.$release->displayDesignator().' recall '.($release->recall_number ?? 'unknown').' for its flight.');
    }

    public function unlink(string $releaseId): void
    {
        $user = $this->authorizedUser();
        $release = $this->release($user, $releaseId);
        DB::transaction(fn () => $this->linker->unlink($release));
        session()->flash('status', 'Unlinked '.$release->displayDesignator().'. The saved release is still available.');
    }

    public function delete(string $releaseId): void
    {
        $user = $this->authorizedUser();
        $release = $this->release($user, $releaseId);
        $release->delete();
        session()->flash('status', 'Deleted the saved copy of '.$release->displayDesignator().'. Your active brief and delay reports were not changed.');
    }

    /**
     * Opens a saved release in Flight Plan Brief. This replaces the active brief, exactly as a
     * new upload would.
     */
    public function reopen(string $releaseId): void
    {
        $user = $this->authorizedUser();
        $release = $this->release($user, $releaseId);
        $this->store->restore($user, $release->source_flight_plan_key ?? (string) Str::ulid(), $release->payload);
        $this->redirect(route('flight-release.index'), navigate: true);
    }

    public function render(): View
    {
        $user = $this->authorizedUser();
        $releases = $user->flightReleaseRevisions()->with('leg')
            ->when($this->release !== '', fn ($query) => $query->where('public_id', $this->release))
            ->orderByDesc('flight_date')->orderByDesc('id')->paginate(25);
        $delays = FlightDelay::query()->whereBelongsTo($user)
            ->whereIn('flight_plan_key', $releases->getCollection()->pluck('source_flight_plan_key')->filter()->all())
            ->pluck('id', 'flight_plan_key');

        return view('livewire.saved-flight-releases', [
            'releases' => $releases,
            'suggestions' => $releases->getCollection()
                ->reject(fn (FlightReleaseRevision $release): bool => $release->link_status === ReleaseLinkStatus::Linked)
                ->mapWithKeys(fn (FlightReleaseRevision $release): array => [$release->id => $this->matcher->suggestions($user, $release)]),
            'delays' => $delays,
            'canLog' => $user->canUsePilotLogbook(),
        ]);
    }

    private function release(User $user, string $publicId): FlightReleaseRevision
    {
        return $user->flightReleaseRevisions()->where('public_id', $publicId)->firstOrFail();
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-flight-release');
        Gate::authorize('save-flight-releases');

        return $user;
    }
}
