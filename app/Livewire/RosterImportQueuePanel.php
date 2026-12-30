<?php

namespace App\Livewire;

use App\Services\Infrastructure\RosterImportQueue;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The rosters uploaded in this session: saved ones with their receipts, and those still
 * waiting for their own review.
 */
class RosterImportQueuePanel extends Component
{
    /** The roster or receipt the surrounding page shows. */
    #[Locked]
    public string $current = '';

    protected RosterImportQueue $queue;

    public function boot(RosterImportQueue $queue): void
    {
        $this->queue = $queue;
    }

    public function remove(string $parseKey): void
    {
        $this->authorizeUse();
        $this->queue->remove($parseKey);
    }

    public function render(): View
    {
        $this->authorizeUse();
        $entries = $this->queue->entries();
        $others = array_filter($entries, fn (array $entry): bool => ! in_array($this->current, [$entry['parse_key'], $entry['receipt']], true));

        return view('livewire.roster-import-queue-panel', ['entries' => $others === [] ? [] : $entries]);
    }

    private function authorizeUse(): void
    {
        Gate::authorize('use-pilot-schedule');
        Gate::authorize('use-schedule-extractor');
    }
}
