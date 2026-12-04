<?php

namespace Tests\Unit\Services\PilotSchedule;

use App\Enums\ReleaseStatus;
use App\Models\FlightReleaseRevision;
use App\Services\PilotSchedule\ReleaseLinker;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class ReleaseOrderingTest extends TestCase
{
    #[TestWith(['4321', '00002', 'not_marked_preliminary', '4321', '00001', 'not_marked_preliminary', true])]
    #[TestWith(['4321', '00001', 'not_marked_preliminary', '4321', '00002', 'not_marked_preliminary', false])]
    #[TestWith(['4321', '00003', 'not_marked_preliminary', '4321', '00003', 'preliminary', true])]
    #[TestWith(['4321', '00003', 'preliminary', '4321', '00003', 'not_marked_preliminary', null])]
    #[TestWith(['4321', '00003', 'not_marked_preliminary', '4321', '00003', 'not_marked_preliminary', null])]
    #[TestWith(['9999', '00009', 'not_marked_preliminary', '4321', '00001', 'not_marked_preliminary', null])]
    #[TestWith([null, '00009', 'not_marked_preliminary', null, '00001', 'not_marked_preliminary', null])]
    #[TestWith(['4321', null, 'not_marked_preliminary', '4321', '00001', 'not_marked_preliminary', null])]
    public function test_only_source_evidence_orders_two_releases(?string $trip, ?string $recall, string $status, ?string $selectedTrip, ?string $selectedRecall, string $selectedStatus, ?bool $expected): void
    {
        $candidate = new FlightReleaseRevision(['trip_number' => $trip, 'recall_number' => $recall, 'release_status' => ReleaseStatus::from($status)]);
        $selected = new FlightReleaseRevision(['trip_number' => $selectedTrip, 'recall_number' => $selectedRecall, 'release_status' => ReleaseStatus::from($selectedStatus)]);

        $this->assertSame($expected, ReleaseLinker::supersedes($candidate, $selected));
    }
}
