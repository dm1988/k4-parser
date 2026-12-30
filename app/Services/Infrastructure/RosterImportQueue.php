<?php

namespace App\Services\Infrastructure;

/**
 * The rosters this session uploaded for review, each with its own preview and receipt. It holds
 * only references: the evidence stays in the owner-checked result cache and expires with it.
 *
 * @phpstan-type Entry array{parse_key: ?string, filename: string, created_at: ?string, error: ?string, receipt: ?string}
 */
class RosterImportQueue
{
    private const string SESSION_KEY = 'roster_import_queue';

    private const int LIMIT = 10;

    public function __construct(private readonly EngineResultCache $engineResultCache) {}

    /**
     * Add one upload's rosters. Failures from an earlier upload are dropped; saved rosters stay
     * so their receipts remain at hand.
     *
     * @param  list<array{parse_key?: string, filename: string, created_at?: ?string, error?: string}>  $rosters
     * @return ?string The parse key of the roster to review first.
     */
    public function add(array $rosters): ?string
    {
        $added = array_map(static fn (array $roster): array => [
            'parse_key' => $roster['parse_key'] ?? null,
            'filename' => $roster['filename'],
            'created_at' => $roster['created_at'] ?? null,
            'error' => $roster['error'] ?? null,
            'receipt' => null,
        ], $rosters);
        $kept = array_filter($this->entries(), static fn (array $entry): bool => $entry['error'] === null);
        session([self::SESSION_KEY => array_slice([...$kept, ...$added], -self::LIMIT)]);
        $keys = array_column($added, 'parse_key');

        foreach ($this->waiting() as $entry) {
            if (in_array($entry['parse_key'], $keys, true)) {
                return $entry['parse_key'];
            }
        }

        return null;
    }

    /**
     * Saved and failed rosters, then those waiting for review, without previews that expired.
     *
     * @return list<Entry>
     */
    public function entries(): array
    {
        $stored = session(self::SESSION_KEY, []);
        $isWaiting = static fn (array $entry): bool => $entry['receipt'] === null && $entry['error'] === null;
        $finished = array_filter($stored, static fn (array $entry): bool => ! $isWaiting($entry));
        $waiting = array_values(array_filter($stored, fn (array $entry): bool => $isWaiting($entry)
            && $this->engineResultCache->evidence((string) $entry['parse_key']) !== null));

        // Overlapping revisions must be applied oldest first; without every creation time, keep the upload order.
        if (! in_array(null, array_column($waiting, 'created_at'), true)) {
            usort($waiting, static fn (array $left, array $right): int => $left['created_at'] <=> $right['created_at']);
        }

        return [...array_values($finished), ...$waiting];
    }

    /**
     * @return list<Entry>
     */
    public function waiting(): array
    {
        return array_values(array_filter($this->entries(), static fn (array $entry): bool => $entry['receipt'] === null && $entry['error'] === null));
    }

    public function markSaved(string $parseKey, string $receipt): void
    {
        session([self::SESSION_KEY => array_map(
            static fn (array $entry): array => $entry['parse_key'] === $parseKey ? [...$entry, 'receipt' => $receipt] : $entry,
            session(self::SESSION_KEY, []),
        )]);
    }

    public function remove(string $parseKey): void
    {
        session([self::SESSION_KEY => array_values(array_filter(
            session(self::SESSION_KEY, []),
            static fn (array $entry): bool => $entry['parse_key'] !== $parseKey || $entry['receipt'] !== null,
        ))]);
    }
}
