<?php

namespace App\DTOs;

/**
 * An imported bid package awaiting publication, with the counts and source coverage shown in its preview.
 */
final readonly class BidPackageDraftPreview
{
    /**
     * @param  array<string, bool>  $coverage  Whether each source document was imported, keyed by source.
     */
    public function __construct(
        public BidPackageSummary $package,
        public int $lineCount,
        public int $tripCount,
        public array $coverage,
    ) {}
}
