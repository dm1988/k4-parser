<?php

namespace App\Livewire;

use App\Enums\ObservationDecision;
use App\Models\ScheduleImport;
use App\Models\User;
use App\Services\Infrastructure\RosterImportQueue;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What one saved import did to the pilot's schedule: its source, coverage, outcome counts,
 * and each change it made.
 */
class ScheduleImportReceipt extends Component
{
    #[Locked]
    public string $importId = '';

    public function mount(string $import): void
    {
        $this->importId = $import;
    }

    public function render(RosterImportQueue $queue): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-schedule');
        $import = $user->scheduleImports()->where('public_id', $this->importId)->firstOrFail();
        $summary = $import->summary;

        return view('livewire.schedule-import-receipt', [
            'import' => $import,
            'counts' => [
                ['Added', $summary['created'] ?? 0],
                ['Updated', $summary['updated'] ?? 0],
                ['No change', $summary['unchanged'] ?? 0],
                ['Needs review', $summary['pending'] ?? 0],
                ['Cancelled', $summary['cancelled'] ?? 0],
            ],
            'combined' => $summary['duplicates combined'] ?? 0,
            'changeGroups' => $this->changeGroups($import),
            'canImportRoster' => $user->canUseScheduleExtractor(),
            'next' => $user->canUseScheduleExtractor() ? ($queue->waiting()[0] ?? null) : null,
        ]);
    }

    /**
     * The recorded changes in the order a pilot checks them, or null for an import saved
     * before changes were recorded.
     *
     * @return array<string, list<array{outcome: string, assignment: string, details: list<string>}>>|null
     */
    private function changeGroups(ScheduleImport $import): ?array
    {
        if ($import->changes === null) {
            return null;
        }

        $labels = [
            'cancelled' => 'Cancelled',
            ObservationDecision::Pending->value => 'Left for review',
            ObservationDecision::Updated->value => 'Updated',
            ObservationDecision::Created->value => 'Added',
        ];
        $groups = [];

        foreach ($labels as $outcome => $label) {
            $changes = array_values(array_filter($import->changes, static fn (array $change): bool => $change['outcome'] === $outcome));

            if ($changes !== []) {
                $groups[$label] = $changes;
            }
        }

        return $groups;
    }
}
