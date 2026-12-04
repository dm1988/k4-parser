<?php

namespace App\ValueObjects;

/**
 * A normalized flight designator such as `K4 255-2`, `CKS101`, or a bare `255`. The
 * carrier and suffix are optional; leading zeros are kept because no source rule
 * establishes zero-padding equivalence.
 */
final readonly class FlightDesignator
{
    private function __construct(
        public ?string $carrier,
        public string $number,
        public ?string $suffix,
        public string $original,
    ) {}

    public static function parse(?string $value): ?self
    {
        $original = trim((string) $value);
        $normalized = strtoupper(preg_replace('/\s+/', ' ', $original) ?? '');

        if (preg_match('/\A(?:((?:[A-Z][A-Z0-9]|[0-9][A-Z])[A-Z]?)\s?)?(\d{1,5})(?:\s?[-\/]\s?([A-Z0-9]{1,2})|([A-Z]))?\z/', $normalized, $match) !== 1) {
            return null;
        }

        $suffix = ($match[3] ?? '') !== '' ? $match[3] : (($match[4] ?? '') !== '' ? $match[4] : null);

        return new self(
            carrier: $match[1] !== '' ? $match[1] : null,
            number: $match[2],
            suffix: $suffix,
            original: $original,
        );
    }

    public function display(): string
    {
        return trim(($this->carrier ?? '').' '.$this->number).($this->suffix !== null ? '-'.$this->suffix : '');
    }
}
