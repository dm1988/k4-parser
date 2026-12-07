<?php

namespace App\Actions\PayAudit;

use App\Enums\CompensationContext;
use App\Enums\PayAuditInputType;
use App\Models\PayAuditInput;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records a pilot's statement about one past UTC Day: whether it was a Scheduled Duty Free Day
 * Off (§5.D.2, §5.L), a company-assigned, unpaid one-in-seven (§5.D.6), which reserve the
 * pilot performed (§5.G, §25), whether it was a vacation or Personal Day (§5.I, §8), whether
 * the pilot was in Training (§5.N), whether the pilot was on sick leave (§7.C), or which Computer
 * Based Training the pilot completed (§5.N.4). The statement
 * supersedes the active one for that Day and type, and is rejected when another tab changed it
 * first. Neither the logbook nor the schedule is written.
 */
class RecordPayAuditDay
{
    /** The Day statements this action records. */
    public const TYPES = [PayAuditInputType::DayStatus, PayAuditInputType::OneInSeven, PayAuditInputType::ReserveStatus, PayAuditInputType::VacationStatus, PayAuditInputType::TrainingStatus, PayAuditInputType::SickStatus, PayAuditInputType::CbtStatus];

    /** What each statement is called in the stale-form message. */
    private const NAMES = ['day_status' => 'day-off', 'one_in_seven' => 'one-in-seven', 'reserve_status' => 'reserve', 'vacation_status' => 'vacation', 'training_status' => 'training', 'sick_status' => 'sick leave', 'cbt_status' => 'Computer Based Training'];

    /**
     * @param  array{value?: mixed, source?: mixed, reason?: mixed}  $input
     * @param  ?int  $expectedActiveId  The active statement the form was opened with, or null for none.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $date, PayAuditInputType $type, array $input, ?int $expectedActiveId, CompensationContext $context = CompensationContext::Kalitta): PayAuditInput
    {
        abort_unless(in_array($type, self::TYPES, true), 404);

        $validated = Validator::make(['date' => $date, ...$input], [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now('UTC')->toDateString()],
            'value' => ['required', Rule::in($type->values())],
            'source' => ['required', 'string', 'max:200'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'date.before_or_equal' => 'Only a Day that has started can be recorded.',
            'value.required' => 'Choose an answer.',
            'source.required' => 'Name the source, such as your awarded line, a crew scheduling message or your Scheduling Portal.',
            'reason.required' => 'Give a reason.',
        ])->validate();

        $key = PayAuditInput::activeDateKey($user, $context, $date, $type);
        $stale = 'This Day\'s '.self::NAMES[$type->value].' statement changed in another tab. Reload to see it.';

        try {
            return DB::transaction(function () use ($user, $date, $type, $validated, $expectedActiveId, $context, $key, $stale): PayAuditInput {
                $active = PayAuditInput::query()->where('active_key', $key)->lockForUpdate()->first();

                if ($active?->id !== $expectedActiveId) {
                    throw ValidationException::withMessages(['review' => $stale]);
                }

                $active?->update(['active_key' => null, 'superseded_at' => now()]);

                return PayAuditInput::query()->create([
                    'user_id' => $user->id,
                    'context' => $context,
                    'subject_date' => $date,
                    'type' => $type,
                    'value' => $validated['value'],
                    'source' => trim((string) $validated['source']),
                    'reason' => trim((string) $validated['reason']),
                    'active_key' => $key,
                    'supersedes_id' => $active?->id,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['review' => $stale]);
        }
    }

    /**
     * The active statement's ID, captured when the form opens.
     */
    public static function activeId(User $user, string $date, PayAuditInputType $type, CompensationContext $context = CompensationContext::Kalitta): ?int
    {
        $id = PayAuditInput::query()->where('active_key', PayAuditInput::activeDateKey($user, $context, $date, $type))->value('id');

        return $id === null ? null : (int) $id;
    }
}
