<?php

namespace App\Livewire;

use App\Models\BidPackage;
use App\Models\CrewBidSnapshot;
use App\Models\User;
use App\Services\CrewBids\PredictCrewBidLines;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** @phpstan-import-type WorkspacePrediction from PredictCrewBidLines */
#[Isolate]
class CrewBidPredictions extends Component
{
    #[Locked]
    public int $packageId;

    #[Locked]
    public string $seat;

    /** @var list<string> */
    #[Locked]
    public array $selections = [];

    /** @var WorkspacePrediction|null */
    private ?array $initialPrediction = null;

    public function boot(): void
    {
        abort_unless(config('features.crew_bids.enabled', true), 404);
        Gate::authorize('use-crew-bids');
    }

    /**
     * @param  list<string>  $selections
     * @param  WorkspacePrediction|null  $initialPrediction
     */
    public function mount(int $packageId, string $seat, array $selections, ?array $initialPrediction = null): void
    {
        $this->packageId = $packageId;
        $this->seat = $seat;
        $this->selections = $selections;
        $this->initialPrediction = $initialPrediction;
    }

    public function render(PredictCrewBidLines $predictions): View
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        abort_unless(in_array($this->seat, ['CA', 'FO'], true), 404);
        $package = BidPackage::query()->whereNotNull('published_at')->findOrFail($this->packageId);
        abort_if($package->archived_at !== null && ! $package->workspaces()->where('user_id', $user->id)->where('seat', $this->seat)->exists(), 404);

        $prediction = $this->initialPrediction;
        if ($prediction === null) {
            $prediction = $predictions->forUser($package, CrewBidSnapshot::forPackage($package, $this->seat), $this->seat, $user, $this->selections);
            $this->dispatch('bid-projections-updated',
                packageId: $this->packageId,
                seat: $this->seat,
                selections: $this->selections,
                lines: $predictions->cardProjections($prediction['lines']),
            );
        }

        return view('livewire.crew-bid-predictions', [
            'package' => $package,
            'monthLabel' => CarbonImmutable::parse($package->period.'-01', 'UTC')->format('F Y'),
            'prediction' => $prediction,
        ]);
    }
}
