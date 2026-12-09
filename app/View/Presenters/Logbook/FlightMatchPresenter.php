<?php

namespace App\View\Presenters\Logbook;

use App\DTOs\FlightRecord;
use App\DTOs\FlightRecordComparison;
use App\Models\LogbookEntry;
use App\Models\LogbookImportRow;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Logbook\FlightRecordMatcher;
use Illuminate\Support\Collection;

/**
 * Shapes possible matches for display: each side's identity and provenance, the field-by-field
 * comparison, and the evidence for calling them one flight. Used by the import review for
 * candidates of an imported record, and by the logbook for possible duplicate entries.
 *
 * @phpstan-import-type Field from FlightRecordComparison
 * @phpstan-import-type DuplicatePair from \App\Services\Logbook\LogbookDuplicateFinder
 *
 * @phpstan-type Side array{publicId: string, revisionId: int, href: string, title: string, date: string, provenance: string, schedule: ?string, scheduleHref: ?string, version: int}
 * @phpstan-type Candidate array{entry: Side, fields: list<Field>, evidence: string, differences: list<string>}
 * @phpstan-type Pair array{key: string, first: Side, second: Side, fields: list<Field>, evidence: string, differences: list<string>}
 */
class FlightMatchPresenter
{
    public function __construct(private FlightRecordMatcher $matcher) {}

    /**
     * Candidates and the suggested leg for each import row on the page, by row ID.
     *
     * @param  Collection<int, LogbookImportRow>  $rows
     * @return array<int, array{candidates: list<Candidate>, leg: ?array{label: string, href: string}}>
     */
    public function importRows(User $user, Collection $rows): array
    {
        $entryIds = $rows->flatMap(fn (LogbookImportRow $row): array => $row->applied_at === null ? ($row->normalized['matches'] ?? []) : [])->unique()->values();
        $legIds = $rows->map(fn (LogbookImportRow $row): mixed => $row->applied_at === null ? ($row->normalized['leg'] ?? null) : null)->filter(static fn (mixed $id): bool => is_int($id))->unique()->values();
        $entries = $entryIds->isEmpty() ? collect() : $user->logbookEntries()->confirmed()->counted()->whereKey($entryIds)->with(['currentRevision', 'leg'])->get()->keyBy('id');
        $legs = $legIds->isEmpty() ? collect() : $user->pilotFlightLegs()->active()->whereKey($legIds)->whereDoesntHave('logbookEntry')->get()->keyBy('id');
        $records = $rows->mapWithKeys(fn (LogbookImportRow $row): array => [$row->id => FlightRecord::fromAttributes($row->normalized['attributes'] ?? [])]);
        $this->matcher->prepare($user, [...$records->all(), ...$entries->map(fn (LogbookEntry $entry): FlightRecord => $this->record($entry))->all()]);
        $result = [];

        foreach ($rows as $row) {
            if ($row->applied_at !== null) {
                continue;
            }

            $candidates = collect($row->normalized['matches'] ?? [])
                ->map(fn (mixed $id): ?LogbookEntry => $entries->get($id))->filter()
                ->map(function (LogbookEntry $entry) use ($records, $row): array {
                    $comparison = $this->matcher->compare($records[$row->id], $this->record($entry));

                    return ['entry' => $this->side($entry), ...$this->comparison($comparison)];
                })->values()->all();
            $leg = $legs->get($row->normalized['leg'] ?? null);

            if ($candidates !== [] || $leg !== null) {
                $result[$row->id] = [
                    'candidates' => $candidates,
                    'leg' => $leg === null ? null : ['label' => $this->legLabel($leg), 'href' => $leg->scheduleUrl()],
                ];
            }
        }

        return $result;
    }

    /**
     * @param  list<DuplicatePair>  $pairs
     * @return list<Pair>
     */
    public function duplicatePairs(array $pairs): array
    {
        return array_map(fn (array $pair): array => [
            'key' => $pair['first']->public_id.'-'.$pair['second']->public_id,
            'first' => $this->side($pair['first']),
            'second' => $this->side($pair['second']),
            ...$this->comparison($pair['comparison']),
        ], $pairs);
    }

    public function legLabel(PilotFlightLeg $leg): string
    {
        return implode(' · ', array_filter([$leg->displayDesignator(), $leg->routeLabel(), $leg->service_date->format('M j, Y'), $leg->participation->label()]));
    }

    private function record(LogbookEntry $entry): FlightRecord
    {
        return FlightRecord::fromRevision($entry->currentRevision, $entry->pilot_flight_leg_id);
    }

    /**
     * @return Side
     */
    private function side(LogbookEntry $entry): array
    {
        $revision = $entry->currentRevision;

        return [
            'publicId' => $entry->public_id,
            'revisionId' => (int) $entry->current_revision_id,
            'href' => route('logbook.entries.show', $entry->public_id),
            'title' => implode(' · ', array_filter([$revision->displayDesignator(), $revision->routeLabel()])) ?: $revision->kind->label(),
            'date' => $revision->flight_date->format('M j, Y'),
            'provenance' => implode(' · ', array_filter([
                $revision->source->label(),
                'revision '.$revision->number,
                'confirmed '.$revision->confirmed_at->format('M j, Y'),
                $entry->hasDraft() ? 'amendment in progress' : null,
            ])),
            'schedule' => $entry->leg === null ? null : 'Linked to schedule: '.$this->legLabel($entry->leg),
            'scheduleHref' => $entry->leg?->scheduleUrl(),
            'version' => $entry->version,
        ];
    }

    /**
     * @return array{fields: list<Field>, evidence: string, differences: list<string>}
     */
    private function comparison(FlightRecordComparison $comparison): array
    {
        return [
            'fields' => $comparison->fields,
            'evidence' => ucfirst(implode(', ', $comparison->evidence)).'.',
            'differences' => array_map(static fn (array $field): string => strtolower($field['label']), $comparison->differences()),
        ];
    }
}
