<?php

namespace App\Livewire;

use App\Livewire\Concerns\FindsScheduleAssignments;
use App\Services\PilotSchedule\PilotScheduleTimeline;
use App\Services\PilotSchedule\SavedEventCard;
use Livewire\Attributes\Async;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Returns the saved details of one assignment to the Schedule page without rendering the month.
 * The page mounts it once; Alpine asks for an entry and keeps the result.
 */
class ScheduleEntryDetails extends Component
{
    use FindsScheduleAssignments;

    public function mount(): void
    {
        $this->authorizedUser();
    }

    #[Async]
    #[Renderless]
    public function show(string $reference, SavedEventCard $savedEventCard): string
    {
        $user = $this->authorizedUser();
        $record = $this->assignment($user, $reference);

        return view('schedule.saved-event-card', [
            'card' => $savedEventCard->forAssignment($user, $record),
            'schedule' => $record->service_date->toDateString().' · '.PilotScheduleTimeline::time($record),
        ])->render();
    }

    public function render(): string
    {
        return '<div hidden></div>';
    }
}
