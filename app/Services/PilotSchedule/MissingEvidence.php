<?php

namespace App\Services\PilotSchedule;

/**
 * The inputs behind the duty and rest findings that lack data, most fundamental first. It reads
 * the findings `ScheduleCompliance` produced and never changes a rule or a result. An item with
 * a `field` is answered in the check's form; an item with only an `action` is resolved elsewhere.
 *
 * @phpstan-type Item array{label: string, field: ?string, action: ?string}
 */
final class MissingEvidence
{
    /** Schedule problems reported by `DutyHistory`, with where the pilot resolves each. */
    private const SCHEDULE_REASONS = [
        'Unresolved schedule change' => 'Resolve the items under Needs review.',
        'Conflicting source observations' => 'Correct the assignment, or import a roster without conflicts.',
        'Proposed assignment' => 'A proposed bid falls in the checked period. Import a roster that confirms it, or remove it.',
        'Missing, ambiguous or incomplete duty link' => 'Import the duty period for each nearby flight, or enter report and release in that flight’s own check.',
        'Leg outside reported duty or missing arrival' => 'Correct the flight times or import the duty period again.',
        'Missing duty times' => 'Correct the duty times or import a roster that shows them.',
        'Overlapping duty periods require review' => 'Correct or remove the overlapping duty.',
        'Verify reserve obligations' => 'Reserve duty needs separate review. No input is available here.',
        'Check R-1 combined duty and any subsequent assignment' => 'Combined R-1 duty needs separate review. No input is available here.',
        'Previous timed duty and release unavailable.' => 'Import a roster that includes the previous duty.',
    ];

    /**
     * @param  list<array{rule: string, status: string, detail: string}>  $findings
     * @param  array<string, mixed>  $facts  The effective facts the findings used.
     * @return list<Item>
     */
    public static function for(array $findings, array $facts): array
    {
        $unknown = array_filter($findings, static fn (array $finding): bool => $finding['status'] === ScheduleCompliance::UNKNOWN);

        if ($unknown === []) {
            return [];
        }

        $rules = implode("\n", array_column($unknown, 'rule'));
        $details = implode("\n", array_column($unknown, 'detail'));
        $rule = static fn (string $text): bool => str_contains($rules, $text);
        $detail = static fn (string $text): bool => str_contains($details, $text);
        $applicability = $rule('FAR §121.500');
        $relief = ! empty($facts['relief']);
        $needsCrew = empty($facts['crew']) && ! $relief
            && (($facts['authority'] ?? '') === 'flag' || $rule('FAR §§121.505–509') || $detail('Confirm operating pilots'));
        $inputs = [
            'report' => [! empty($facts['unlinked']) && (empty($facts['report']) || empty($facts['release'])), 'Duty report and release'],
            'authority' => [$applicability && empty($facts['authority']), 'Operating authority'],
            'cargo' => [$applicability && empty($facts['cargo']) && empty($facts['sameElection']), 'Cargo category for the Part 117 election'],
            'crew' => [$needsCrew, 'Number of operating pilots'],
            'agreement' => [$rule('CBA §28') && empty($facts['agreement']), 'Applicable agreement'],
            'utc' => [$detail('Verify the FAR day uses UTC'), 'FAR day basis'],
            'complete' => [empty($facts['complete']), 'Confirmation that surrounding duty and rest are complete'],
            'notice' => [$rule('· Notice'), 'How the 1-in-7 was assigned'],
            'pairing' => [$detail('Verify previous crew and entire pairing') && empty($facts['pairing']), 'Previous pairing, domestic or international'],
            'priorCrew' => [$detail('Verify previous crew and entire pairing') && empty($facts['priorCrew']), 'Pilots on the previous duty'],
            'flown' => [$detail('Need actual flying'), 'Actual flying before the rest'],
            'ground' => [$detail('Confirm actual uninterrupted rest start'), 'When ground rest began'],
            'checkin' => [$detail('Need company check-in') && empty($facts['checkin']), 'Company check-in time'],
            'room' => [$detail('Need company check-in') && empty($facts['room']), 'Room assignment time'],
            'contact' => [$detail('Need company check-in') && empty($facts['contact']), 'Company contact during rest'],
            'restart' => [$detail('Need rest restart time'), 'When rest restarted'],
            'beforeBreak' => [$detail('Verify intervening relief'), 'Relief between flights and flying before it'],
            'deck' => [$detail('Confirm scheduled deck time'), 'Peak flight deck time in 24 h'],
            'aloft' => [$detail('Confirm scheduled aloft time'), 'Peak time aloft in 24 h'],
            'concurrence' => [$rule('· Extension') && empty($facts['concurrence']), 'Crew concurrence for the extension'],
            'captains' => [$rule('· Captains'), 'Captains on board'],
        ];
        $items = [];

        foreach ($inputs as $field => [$missing, $label]) {
            if ($missing) {
                $items[] = ['label' => $label, 'field' => $field, 'action' => null];
            }
        }

        if ($applicability && ! empty($facts['authority']) && (! empty($facts['cargo']) || ! empty($facts['sameElection'])) && ! $needsCrew) {
            $items[] = ['label' => 'Dated Part 117 election', 'field' => null, 'action' => 'An administrator sets this under Schedule tools, Company settings. Checks start on Sep 28, 2023.'];
        }

        foreach (self::SCHEDULE_REASONS as $reason => $action) {
            if ($detail($reason)) {
                $items[] = ['label' => rtrim($reason, '.'), 'field' => null, 'action' => $action];
            }
        }

        if ($rule('FAR / CBA · Duty and rest') && empty($facts['unlinked'])) {
            $items[] = ['label' => 'Timed duty with report and release', 'field' => null, 'action' => 'Correct this assignment’s times or import a roster that shows them.'];
        }

        return $items;
    }
}
