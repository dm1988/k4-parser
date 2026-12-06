<?php

namespace App\Actions\PayAudit;

use App\Enums\CompensationContext;
use App\Enums\FlightParticipation;
use App\Enums\PayAuditInputType;
use App\Models\PayAuditInput;
use App\Models\PilotFlightLeg;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records whether one of the pilot's deadhead legs was on a passenger or a non-passenger carrier,
 * which decides the §5.H.1 basis. The assertion is tied to the leg revision it was made against,
 * supersedes the active one, and is rejected when another tab changed it first. The schedule is
 * never written.
 */
class RecordDeadheadCarrier
{
    /**
     * @param  array{value?: mixed, source?: mixed, reason?: mixed}  $input
     * @param  ?int  $expectedActiveId  The active assertion the form was opened with, or null for none.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $legPublicId, array $input, ?int $expectedActiveId, CompensationContext $context = CompensationContext::Kalitta): PayAuditInput
    {
        $leg = $user->pilotFlightLegs()->active()->where('public_id', $legPublicId)->first();
        abort_if($leg === null, 404);

        if ($leg->participation !== FlightParticipation::Deadhead) {
            throw ValidationException::withMessages(['review' => 'Only a deadhead leg needs its carrier confirmed.']);
        }

        $validated = Validator::make($input, [
            'value' => ['required', Rule::in(PayAuditInputType::DeadheadCarrier->values())],
            'source' => ['required', 'string', 'max:200'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'value.required' => 'Choose passenger or non-passenger carrier.',
            'source.required' => 'Name the source, such as your ticket or the company travel itinerary.',
            'reason.required' => 'Give a reason.',
        ])->validate();

        $key = PayAuditInput::activeLegKey($user, $context, $leg, PayAuditInputType::DeadheadCarrier);

        try {
            return DB::transaction(function () use ($user, $leg, $validated, $expectedActiveId, $context, $key): PayAuditInput {
                $active = PayAuditInput::query()->where('active_key', $key)->lockForUpdate()->first();

                if ($active?->id !== $expectedActiveId) {
                    throw ValidationException::withMessages(['review' => 'This deadhead\'s carrier confirmation changed in another tab. Reload to see it.']);
                }

                $active?->update(['active_key' => null, 'superseded_at' => now()]);

                return PayAuditInput::query()->create([
                    'user_id' => $user->id,
                    'context' => $context,
                    'pilot_flight_leg_id' => $leg->id,
                    'pilot_flight_leg_revision' => $leg->revision,
                    'type' => PayAuditInputType::DeadheadCarrier,
                    'value' => $validated['value'],
                    'source' => trim((string) $validated['source']),
                    'reason' => trim((string) $validated['reason']),
                    'active_key' => $key,
                    'supersedes_id' => $active?->id,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['review' => 'This deadhead\'s carrier confirmation changed in another tab. Reload to see it.']);
        }
    }

    /**
     * The active assertion's ID, captured when the form opens.
     */
    public static function activeId(User $user, PilotFlightLeg $leg, CompensationContext $context = CompensationContext::Kalitta): ?int
    {
        $id = PayAuditInput::query()->where('active_key', PayAuditInput::activeLegKey($user, $context, $leg, PayAuditInputType::DeadheadCarrier))->value('id');

        return $id === null ? null : (int) $id;
    }
}
