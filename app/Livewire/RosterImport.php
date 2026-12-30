<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * A page with a fresh roster upload form, so the next import starts without the previous
 * file or its review decisions.
 */
class RosterImport extends Component
{
    public function render(): View
    {
        Gate::authorize('use-pilot-schedule');
        Gate::authorize('use-schedule-extractor');

        return view('livewire.roster-import');
    }
}
