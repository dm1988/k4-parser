<?php

namespace App\Services\CrewBids;

use App\DTOs\BidAwardsPageData;
use App\Enums\DutyEventType;
use Carbon\CarbonImmutable;

/** Draws the award calendar as a one-page US Letter landscape PDF using the built-in Helvetica fonts. */
class AwardCalendarPdf
{
    private const int WIDTH = 792;

    private const int HEIGHT = 612;

    private const int MARGIN = 30;

    /** Detail text sizes, largest first. Busy days use a smaller size rather than dropping times. */
    private const array DETAIL_SIZES = [6.5, 5.8, 5.2];

    private const string NAVY = '0.106 0.212 0.365';

    private const string GOLD = '0.773 0.627 0.349';

    private const string TEXT = '0.043 0.055 0.078';

    private const string MUTED = '0.290 0.333 0.408';

    public function render(BidAwardsPageData $award): string
    {
        $columnWidth = (self::WIDTH - 2 * self::MARGIN) / 7;
        $crew = implode('  ·  ', array_map(static fn (array $person): string => $person['seat'].' '.$person['name'], $award->crew));
        $content = $this->text(self::MARGIN, 568, 16, $award->result->parsed['trip']['calendar_name'], self::NAVY, bold: true)
            .$this->text(self::MARGIN, 553, 8, 'Crew: '.$crew, self::MUTED);
        foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $column => $weekday) {
            $content .= $this->text(self::MARGIN + $column * $columnWidth + 4, 538, 8, $weekday, self::NAVY, bold: true);
        }

        $notes = $this->wrap(implode(' ', [
            'All dates and times are UTC. Gold borders mark next-month transition days. Occupied trip dates include layover/rest.',
            ...$award->warnings,
            'Created by K4 Extractor '.now('UTC')->format('Y-m-d H:i').' UTC. Not an official Kalitta document.',
        ]), 190);
        foreach ($notes as $index => $note) {
            $content .= $this->text(self::MARGIN, self::MARGIN + (count($notes) - 1 - $index) * 9 - 6, 7, $note, self::MUTED);
        }

        $top = 533;
        $bottom = self::MARGIN + count($notes) * 9;
        $rowHeight = ($top - $bottom) / ceil(($award->calendarOffset + count($award->days)) / 7);
        $details = $this->details($award->result->parsed['calendar_events']);
        foreach ($award->days as $index => $day) {
            $cell = $award->calendarOffset + $index;
            $content .= $this->day($day, $details[$day['date']] ?? [],
                self::MARGIN + ($cell % 7) * $columnWidth, $top - (intdiv($cell, 7) + 1) * $rowHeight, $columnWidth, $rowHeight);
        }

        return $this->document($content);
    }

    /**
     * Report, departure and release times in order for each date they fall on.
     *
     * @param  list<array<string, mixed>>  $events
     * @return array<string, list<string>>
     */
    private function details(array $events): array
    {
        $timed = [];
        foreach ($events as $event) {
            if (($event['metadata']['all_day'] ?? false) === true) {
                continue;
            }
            $start = CarbonImmutable::parse($event['start'])->utc();
            $end = CarbonImmutable::parse($event['end'])->utc();
            $dutyType = $event['metadata']['duty_type'] ?? null;
            if ($dutyType === DutyEventType::FlightDuty->value) {
                $timed[$start->format('Y-m-d')][] = $start->format('H:i').' Report';
                $timed[$end->format('Y-m-d')][] = $end->format('H:i').' Release';
            } else {
                $timed[$start->format('Y-m-d')][] = $start->format('H:i').'–'.$end->format('H:i').' '
                    .($dutyType === DutyEventType::Deadhead->value ? 'DH ' : '').$event['title'];
            }
        }
        foreach ($timed as &$lines) {
            usort($lines, static fn (string $left, string $right): int => substr($left, 0, 5) <=> substr($right, 0, 5));
        }

        return $timed;
    }

    /**
     * @param  array{date: string, day: string, weekday: string, label: string, transition: bool, status: string, activity: string}  $day
     * @param  list<string>  $details
     */
    private function day(array $day, array $details, float $x, float $y, float $width, float $height): string
    {
        $fill = match ($day['status']) {
            'duty' => '0.824 0.886 0.965',
            'occupied' => '0.918 0.945 0.984',
            'off' => '0.973 0.976 0.980',
            default => '1 1 1',
        };
        $content = sprintf("%s rg %s RG %.1f w %.2f %.2f %.2f %.2f re B\n", $fill, $day['transition'] ? self::GOLD : '0.796 0.835 0.882',
            $day['transition'] ? 1.5 : 0.5, $x + 1, $y + 1, $width - 2, $height - 2);
        $content .= $this->text($x + 5, $y + $height - 12, 8.5, $day['label'], self::TEXT, bold: true);
        if ($day['transition']) {
            $content .= $this->text($x + $width - 42, $y + $height - 12, 6.5, 'Transition', self::NAVY, bold: true);
        }

        $lines = [];
        $limit = 0;
        $size = self::DETAIL_SIZES[0];
        foreach (self::DETAIL_SIZES as $size) {
            $lines = [];
            foreach ([$day['activity'], ...$details] as $detail) {
                array_push($lines, ...$this->wrap($detail, (int) floor(175 / $size)));
            }
            $limit = max(1, (int) floor(($height - 17) / ($size * 1.2)));
            if (count($lines) <= $limit) {
                break;
            }
        }
        if (count($lines) > $limit) {
            $lines = [...array_slice($lines, 0, $limit - 1), '+ more in K4 Extractor'];
        }
        foreach ($lines as $index => $line) {
            $content .= $this->text($x + 5, $y + $height - 21 - $index * $size * 1.2, $size, $line, self::TEXT);
        }

        return $content;
    }

    /** @return list<string> */
    private function wrap(string $text, int $characters): array
    {
        return array_map(static fn (string $line): string => mb_convert_encoding($line, 'UTF-8', 'Windows-1252'),
            explode("\n", wordwrap($this->encode($text), $characters, "\n", true)));
    }

    private function text(float $x, float $y, float $size, string $text, string $color, bool $bold = false): string
    {
        return sprintf("BT %s rg /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $color, $bold ? 'F2' : 'F1', $size, $x, $y,
            str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->encode($text)));
    }

    /** The built-in fonts take single-byte Windows-1252 text. */
    private function encode(string $text): string
    {
        return mb_convert_encoding((string) preg_replace('/[[:cntrl:]]+/u', ' ', $text), 'Windows-1252', 'UTF-8');
    }

    private function document(string $content): string
    {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>', self::WIDTH, self::HEIGHT),
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream',
        ];
        $pdf = "%PDF-1.4\n";
        $references = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $references .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $size = count($objects) + 1;

        return $pdf."xref\n0 ".$size."\n".$references.'trailer << /Size '.$size." /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
