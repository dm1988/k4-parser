<?php

namespace App\DTOs;

use App\Enums\ReleaseLinkStatus;
use App\Models\FlightReleaseRevision;

final readonly class SavedReleaseOutcome
{
    public function __construct(
        public FlightReleaseRevision $release,
        public bool $replayed,
    ) {}

    public function message(): string
    {
        $release = $this->release;
        $saved = $this->replayed ? 'This release is already saved to your timeline.' : 'Saved to your timeline.';

        return $saved.' '.match ($release->link_status) {
            ReleaseLinkStatus::Linked => $release->isSelected()
                ? 'Linked to '.$this->legLabel().' as the selected release.'
                : 'Linked to '.$this->legLabel().'. The release already selected for that flight was kept; choose this one in Saved releases if it applies.',
            ReleaseLinkStatus::NeedsReview => 'It matches more than one flight or a changed time, so choose its flight in Saved releases.',
            ReleaseLinkStatus::Unmatched => 'No flight in your schedule matches yet. You can link it later in Saved releases.',
        };
    }

    private function legLabel(): string
    {
        $leg = $this->release->leg;

        return $leg === null ? 'your flight' : $leg->displayDesignator().' '.$leg->routeLabel().' on '.$leg->service_date->format('M j');
    }
}
