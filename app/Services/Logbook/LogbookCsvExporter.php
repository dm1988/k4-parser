<?php

namespace App\Services\Logbook;

use App\Models\LogbookEntryRevision;
use Carbon\CarbonImmutable;
use Illuminate\Support\LazyCollection;

/**
 * Writes confirmed logbook revisions as CSV. Blank stays blank, durations come in both
 * `H:MM` and decimal hours, instants are UTC, and text that a spreadsheet could evaluate as
 * a formula is prefixed with an apostrophe.
 */
class LogbookCsvExporter
{
    /**
     * @param  LazyCollection<int, LogbookEntryRevision>  $revisions
     * @param  resource  $stream
     */
    public function write(LazyCollection $revisions, $stream, bool $includeRemarks): void
    {
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $this->headers($includeRemarks), escape: '');

        foreach ($revisions as $revision) {
            fputcsv($stream, array_map($this->cell(...), $this->row($revision, $includeRemarks)), escape: '');
        }
    }

    /**
     * @return list<string>
     */
    private function headers(bool $includeRemarks): array
    {
        $headers = ['Date (UTC)', 'Type', 'Flight', 'From', 'To', 'Tail', 'Aircraft type', 'Time basis', 'OUT (UTC)', 'OFF (UTC)', 'ON (UTC)', 'IN (UTC)'];

        foreach (LogbookEntryRevision::DURATIONS as $label) {
            $headers[] = $label.' (H:MM)';
            $headers[] = $label.' (hours)';
        }

        return [...$headers, 'Pilot flying', ...array_values(LogbookEntryRevision::COUNTS), 'Approaches', 'Revision', 'Confirmed at (UTC)', 'Source', ...($includeRemarks ? ['Remarks'] : [])];
    }

    /**
     * @return list<string|int|null>
     */
    private function row(LogbookEntryRevision $revision, bool $includeRemarks): array
    {
        $row = [
            $revision->flight_date->toDateString(),
            $revision->kind->label(),
            $revision->flight_designator,
            $revision->origin,
            $revision->destination,
            $revision->tail_number,
            $revision->aircraft_type,
            $revision->time_basis,
            $this->instant($revision->out_at),
            $this->instant($revision->off_at),
            $this->instant($revision->on_at),
            $this->instant($revision->in_at),
        ];

        foreach (array_keys(LogbookEntryRevision::DURATIONS) as $column) {
            $row[] = LogbookDuration::clock($revision->{$column});
            $row[] = LogbookDuration::decimal($revision->{$column});
        }

        $row[] = match ($revision->pilot_flying) {
            true => 'PF',
            false => 'PM',
            null => '',
        };

        foreach (array_keys(LogbookEntryRevision::COUNTS) as $column) {
            $row[] = $revision->{$column};
        }

        return [
            ...$row,
            implode('; ', $revision->approaches ?? []),
            $revision->number,
            $this->instant($revision->confirmed_at),
            $revision->source->label(),
            ...($includeRemarks ? [$revision->remarks] : []),
        ];
    }

    private function instant(?CarbonImmutable $instant): string
    {
        return $instant?->utc()->format('Y-m-d H:i') ?? '';
    }

    private function cell(string|int|null $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
