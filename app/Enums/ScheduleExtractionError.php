<?php

namespace App\Enums;

/** Why a schedule extraction failed. The values are part of the published API contract. */
enum ScheduleExtractionError: string
{
    case PdfWithoutText = 'pdf_without_text';
    case PdfTooLong = 'pdf_too_long';
    case UnsupportedDocument = 'unsupported_document';
    case UnreadableFile = 'unreadable_file';
    case NoEventsFound = 'no_events_found';
    case NoMatchingEvents = 'no_matching_events';
    case TemporarilyUnavailable = 'temporarily_unavailable';
    case ProcessingFailed = 'processing_failed';

    /**
     * @param  int|null  $filePosition  The 1-based upload position of the file to replace, when one file caused the failure.
     */
    public function message(?int $filePosition = null): string
    {
        return match ($this) {
            self::PdfWithoutText => 'This PDF has no readable text. Upload a text-based copy or screenshots of the schedule.',
            self::PdfTooLong => 'This PDF has too many pages. Upload a single roster or trip.',
            self::UnsupportedDocument => 'This PDF is not a supported schedule. Upload a Published Roster or Trip Information PDF.',
            self::UnreadableFile => $filePosition === null
                ? 'The file could not be read. Upload a clearer copy.'
                : "File {$filePosition} could not be read. Replace it with a clearer copy and try again.",
            self::NoEventsFound => $filePosition === null
                ? 'No calendar events were found in this schedule.'
                : "No calendar events were found in file {$filePosition}. Replace it and try again.",
            self::NoMatchingEvents => 'No events match the selected event types.',
            self::TemporarilyUnavailable => 'Schedule processing is temporarily unavailable. Try again later.',
            self::ProcessingFailed => 'The schedule could not be processed. Try again.',
        };
    }
}
