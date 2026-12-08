<?php

namespace App\Actions\FlightPlan;

use App\DTOs\SavedReleaseOutcome;
use App\Enums\ReleaseLinkStatus;
use App\Models\Aircraft;
use App\Models\FlightPlanResult;
use App\Models\FlightReleaseRevision;
use App\Models\User;
use App\Services\FlightPlan\SavedReleaseFields;
use App\Services\PilotSchedule\ReleaseLinker;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a copy of the owner's active brief as a durable release revision and links it to a
 * leg when its identity is established. Identical release content saves once per owner, so a
 * repeated or simultaneous save returns the existing revision.
 */
class SaveReleaseToTimeline
{
    public function __construct(private ReleaseLinker $linker) {}

    public function handle(User $user, string $flightPlanKey): SavedReleaseOutcome
    {
        $result = FlightPlanResult::query()->whereBelongsTo($user)->where('result_key', $flightPlanKey)->first();
        $payload = $result?->getAttribute('payload');

        if (! is_array($payload)) {
            throw ValidationException::withMessages(['saveToTimeline' => 'This brief was replaced or cleared. Reopen the current brief and try again.']);
        }

        $fields = SavedReleaseFields::fromPayload($payload);
        $fingerprints = SavedReleaseFields::fingerprints($payload);
        $existing = $this->existing($user, $fingerprints);

        if ($existing !== null) {
            return new SavedReleaseOutcome($existing, replayed: true);
        }

        try {
            $release = DB::transaction(function () use ($user, $flightPlanKey, $fields, $payload): FlightReleaseRevision {
                if (DB::connection()->getDriverName() !== 'sqlite') {
                    User::query()->whereKey($user->id)->lockForUpdate()->first();
                }

                // On SQLite the insert is the first statement, so the write lock is held before
                // any leg is read; the unique fingerprint rejects a concurrent identical save.
                $release = $user->flightReleaseRevisions()->create([
                    ...$fields,
                    'source_flight_plan_key' => $flightPlanKey,
                    'aircraft_id' => $fields['tail_number'] === null ? null : Aircraft::query()->byTailNumber($fields['tail_number'])->value('id'),
                    'link_status' => ReleaseLinkStatus::Unmatched,
                    'payload' => $payload,
                ]);

                return $this->linker->autoLink($user, $release);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            return new SavedReleaseOutcome($this->existing($user, $fingerprints) ?? throw $exception, replayed: true);
        }

        return new SavedReleaseOutcome($release->load('leg'), replayed: false);
    }

    /**
     * The owner's saved copy of this release under the current or a previous application key.
     * A copy found under a previous key takes the current fingerprint, so later saves find it
     * directly once the previous key is retired.
     *
     * @param  non-empty-list<string>  $fingerprints  The current key's fingerprint first.
     */
    private function existing(User $user, array $fingerprints): ?FlightReleaseRevision
    {
        $matches = $user->flightReleaseRevisions()->with('leg')->whereIn('fingerprint', $fingerprints)->get();
        $existing = $matches->firstWhere('fingerprint', $fingerprints[0]) ?? $matches->first();

        if ($existing !== null && $existing->fingerprint !== $fingerprints[0]) {
            $existing->update(['fingerprint' => $fingerprints[0]]);
        }

        return $existing;
    }
}
