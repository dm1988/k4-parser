<?php

namespace Tests\Unit\View\Models;

use App\DTOs\ScheduleValidity\ScheduleFindingData;
use App\DTOs\ScheduleValidity\ScheduleValidityData;
use App\Enums\ScheduleFindingSeverity;
use App\Enums\ScheduleValidityRule;
use App\Services\Schedule\Validity\DutyLimitCheck;
use App\View\Models\Extract\ScheduleValidityViewModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScheduleValidityViewModelTest extends TestCase
{
    #[DataProvider('measurements')]
    public function test_it_states_the_observed_time_and_its_distance_from_the_limit(ScheduleValidityRule $rule, int $observed, int $required, string $measure, ?string $difference, string $limit): void
    {
        $finding = ScheduleValidityViewModel::fromData($this->validity([$this->finding($rule, $observed, $required)]), [])->findings[0];

        $this->assertSame([$measure, $difference, $limit], [$finding->measure, $finding->difference, $finding->required]);
    }

    /** @return array<string, array{ScheduleValidityRule, int, int, string, ?string, string}> */
    public static function measurements(): array
    {
        return [
            'one minute short' => [ScheduleValidityRule::OneInSeven, 1439, 1440, 'Longest break 23 h 59 min', '1 min short', 'At least 24 h'],
            'rest inside the check-in margin' => [ScheduleValidityRule::MinimumRest, 675, 660, 'Rest of 11 h 15 min', '15 min to spare', 'At least 11 h'],
            'rest exactly at the limit' => [ScheduleValidityRule::MinimumRest, 660, 660, 'Rest of 11 h', 'No margin', 'At least 11 h'],
            'duty over the limit' => [ScheduleValidityRule::DutyLimit, 841, 840, 'Duty of 14 h 1 min', '1 min over', 'At most 14 h'],
        ];
    }

    public function test_findings_with_the_same_missing_evidence_share_one_entry_linked_from_each_event(): void
    {
        $findings = array_map(fn (string $key): ScheduleFindingData => $this->finding(ScheduleValidityRule::DutyLimit, 900, 840, ScheduleFindingSeverity::Caution, DutyLimitCheck::CREW_UNKNOWN_GROUP, $key), ['first', 'second']);
        $model = ScheduleValidityViewModel::fromData($this->validity($findings), ['first']);

        $this->assertCount(1, $model->findings);
        $this->assertSame('2 long duties, crew complement unknown', $model->findings[0]->measure);
        $this->assertNull($model->findings[0]->difference);
        $this->assertCount(2, $model->findings[0]->intervals);
        $this->assertSame([true, false], array_column($model->findings[0]->events, 'isVisible'));
        $this->assertSame('1 event behind these findings is hidden by your event filter.', $model->hiddenEventsLabel);
        $this->assertSame($model->findings[0]->id, $model->findingsFor('first')[0]['id']);
        $this->assertSame([], $model->findingsFor(null));
    }

    public function test_the_strip_places_the_measured_rest_and_the_required_end_in_the_window(): void
    {
        $strip = ScheduleValidityViewModel::fromData($this->validity([$this->finding(ScheduleValidityRule::MinimumRest, 600, 720)]), [])->findings[0]->strip;

        $this->assertNotNull($strip);
        $this->assertSame(['left' => 25.0, 'width' => 41.667, 'kind' => 'measured'], $strip['segments'][1]);
        $this->assertSame(75.0, $strip['marker']);
        $this->assertSame([['left' => 0.0, 'label' => 'Dec 31']], $strip['days']);
    }

    public function test_it_never_reports_a_clean_result_without_duties_to_check(): void
    {
        $this->assertSame('No dated duties were found, so duty and rest could not be checked.', ScheduleValidityViewModel::fromData(new ScheduleValidityData([], [], 0), [])->summary);
        $this->assertSame('No conflicts found in 1 duty period, Dec 31, 0000 Z to Jan 1, 0000 Z.', ScheduleValidityViewModel::fromData($this->validity([]), [])->summary);
        $this->assertFalse(ScheduleValidityViewModel::unevaluated()->isEvaluated);
    }

    /** @param list<ScheduleFindingData> $findings */
    private function validity(array $findings): ScheduleValidityData
    {
        return new ScheduleValidityData($findings, [], 1, '2026-12-31T00:00:00+00:00', '2027-01-01T00:00:00+00:00');
    }

    private function finding(
        ScheduleValidityRule $rule,
        int $observed,
        int $required,
        ScheduleFindingSeverity $severity = ScheduleFindingSeverity::Warning,
        ?string $group = null,
        string $eventKey = 'event',
    ): ScheduleFindingData {
        return new ScheduleFindingData(
            severity: $severity,
            rule: $rule,
            start: '2026-12-31T06:00:00+00:00',
            end: '2026-12-31T16:00:00+00:00',
            observedMinutes: $observed,
            requiredMinutes: $required,
            explanation: 'Explanation.',
            verify: 'Verify.',
            citation: '§18',
            events: [['key' => $eventKey, 'title' => 'Example', 'start' => '2026-12-31T16:00:00+00:00']],
            duties: [['start' => '2026-12-31T00:00:00+00:00', 'end' => '2026-12-31T06:00:00+00:00']],
            windowStart: '2026-12-31T00:00:00+00:00',
            windowEnd: '2027-01-01T00:00:00+00:00',
            group: $group,
        );
    }
}
