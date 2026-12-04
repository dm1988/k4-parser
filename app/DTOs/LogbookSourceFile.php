<?php

namespace App\DTOs;

/**
 * A parsed logbook export: its logical records keyed by record number, file-level notes, and
 * a blocking error when record boundaries cannot be trusted.
 */
final readonly class LogbookSourceFile
{
    /**
     * @param  list<string>  $headers
     * @param  array<int, array<string, string>|null>  $records  Null marks a record whose field count did not match the header.
     * @param  list<string>  $notes
     */
    public function __construct(
        public array $headers,
        public array $records,
        public array $notes = [],
        public ?string $blockingError = null,
    ) {}
}
