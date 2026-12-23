<?php

namespace Tests\Unit\Enums;

use App\Enums\MaintenanceListingStatus;
use App\Enums\TaskTone;
use PHPUnit\Framework\TestCase;

class MaintenanceListingStatusTest extends TestCase
{
    public function test_it_separates_listed_none_listed_and_not_present_sources(): void
    {
        $this->assertSame(MaintenanceListingStatus::Listed, MaintenanceListingStatus::fromSource(sectionPresent: true, itemCount: 2));
        $this->assertSame(MaintenanceListingStatus::Listed, MaintenanceListingStatus::fromSource(sectionPresent: false, itemCount: 1));
        $this->assertSame(MaintenanceListingStatus::NoneListed, MaintenanceListingStatus::fromSource(sectionPresent: true, itemCount: 0));
        $this->assertSame(MaintenanceListingStatus::NotPresent, MaintenanceListingStatus::fromSource(sectionPresent: false, itemCount: 0));
    }

    public function test_only_a_confirmed_empty_section_is_labelled_as_good(): void
    {
        $this->assertSame('Items listed', MaintenanceListingStatus::Listed->label());
        $this->assertSame('None listed', MaintenanceListingStatus::NoneListed->label());
        $this->assertSame('Not present', MaintenanceListingStatus::NotPresent->label());
        $this->assertSame(TaskTone::Warning, MaintenanceListingStatus::Listed->tone());
        $this->assertSame(TaskTone::Success, MaintenanceListingStatus::NoneListed->tone());
        $this->assertSame(TaskTone::Danger, MaintenanceListingStatus::NotPresent->tone());
    }
}
