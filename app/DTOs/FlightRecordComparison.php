<?php

namespace App\DTOs;

/**
 * How two flight records compare, field by field, and whether the evidence is enough to
 * call them the same flight. Each field is `same`, `equivalent` (an IATA/ICAO or carrier
 * alias, or overlapping times), `unverified` (codes that could not be resolved, or a suffix
 * on one side only), `differs`, or `unknown` (missing on a side).
 *
 * @phpstan-type Field array{key: string, label: string, state: 'same'|'equivalent'|'unverified'|'differs'|'unknown', first: string, second: string}
 */
final readonly class FlightRecordComparison
{
    /**
     * @param  list<Field>  $fields
     * @param  list<string>  $evidence  Plain reasons the records look like one flight.
     */
    public function __construct(
        public array $fields,
        public bool $likely,
        public array $evidence,
    ) {}

    /**
     * @return list<Field>
     */
    public function differences(): array
    {
        return array_values(array_filter($this->fields, static fn (array $field): bool => in_array($field['state'], ['differs', 'unverified'], true)));
    }

    public function state(string $key): ?string
    {
        foreach ($this->fields as $field) {
            if ($field['key'] === $key) {
                return $field['state'];
            }
        }

        return null;
    }
}
