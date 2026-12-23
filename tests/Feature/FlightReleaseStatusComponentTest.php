<?php

namespace Tests\Feature;

use App\Enums\FlightPlanTaskAvailability;
use App\Enums\TaskTone;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class FlightReleaseStatusComponentTest extends TestCase
{
    public function test_not_present_renders_as_a_red_badge(): void
    {
        $html = Blade::render(
            '<x-flight-release.status :availability="$availability" />',
            ['availability' => FlightPlanTaskAvailability::NotPresent],
        );

        $this->assertStringContainsString('Not present', $html);
        $this->assertStringContainsString(
            'bg-red-100 text-red-900 dark:bg-red-400/15 dark:text-red-200',
            $html,
        );
    }

    public function test_not_present_dot_uses_red_and_keeps_its_accessible_label(): void
    {
        $html = Blade::render(
            '<x-flight-release.status :availability="$availability" dot />',
            ['availability' => FlightPlanTaskAvailability::NotPresent],
        );

        $this->assertStringContainsString('aria-label="Not present"', $html);
        $this->assertStringContainsString('bg-red-500 dark:bg-red-400', $html);
    }

    public function test_available_remains_hidden_unless_explicitly_requested(): void
    {
        $hiddenHtml = Blade::render(
            '<x-flight-release.status :availability="$availability" />',
            ['availability' => FlightPlanTaskAvailability::Available],
        );
        $visibleHtml = Blade::render(
            '<x-flight-release.status :availability="$availability" :show-available="true" />',
            ['availability' => FlightPlanTaskAvailability::Available],
        );

        $this->assertStringNotContainsString('<span', $hiddenHtml);
        $this->assertStringContainsString('Available', $visibleHtml);
        $this->assertStringContainsString(FlightPlanTaskAvailability::Available->badgeColor(), $visibleHtml);
    }

    public function test_missing_data_is_never_shown_as_success_and_an_available_status_with_a_tone_is_shown(): void
    {
        $missingHtml = Blade::render(
            '<x-flight-release.status :availability="$availability" />',
            ['availability' => FlightPlanTaskAvailability::NotPresent],
        );
        $noneListedHtml = Blade::render(
            '<x-flight-release.status :availability="$availability" label="None listed" :tone="$tone" />',
            ['availability' => FlightPlanTaskAvailability::Available, 'tone' => TaskTone::Success],
        );

        $this->assertStringContainsString('Not present', $missingHtml);
        $this->assertStringContainsString(TaskTone::Danger->badgeColor(), $missingHtml);
        $this->assertStringContainsString('None listed', $noneListedHtml);
        $this->assertStringContainsString(TaskTone::Success->badgeColor(), $noneListedHtml);
    }

    public function test_an_explicit_tone_overrides_the_availability_tone(): void
    {
        $html = Blade::render(
            '<x-flight-release.status :availability="$availability" :tone="$tone" dot />',
            [
                'availability' => FlightPlanTaskAvailability::NotPresent,
                'tone' => TaskTone::Neutral,
            ],
        );

        $this->assertStringContainsString('aria-label="Not present"', $html);
        $this->assertStringContainsString(TaskTone::Neutral->dotColor(), $html);
        $this->assertStringNotContainsString(TaskTone::Danger->dotColor(), $html);
    }
}
