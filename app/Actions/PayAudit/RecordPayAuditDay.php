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
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * Records a pilot's statement about one past UTC Day: whether it was a Scheduled Duty Free Day
 * Off (§5.D.2, §5.L), a company-assigned, unpaid one-in-seven (§5.D.6), which reserve the
 * pilot performed (§5.G, §25), whether it was a vacation or Personal Day (§5.I, §8), whether
 * the pilot was in Training (§5.N), whether the pilot was on sick leave (§7.C), or which Computer
 * Based Training the pilot completed (§5.N.4), or when the pilot reported and was released for
non-flight duty on a Scheduled Duty Free Day Off (§5.L.2). The statement
 * supersedes the active one for that Day and type, and is rejected when another tab changed it
 * first. Neither the logbook nor the schedule is written.
 */
class RecordPayAuditDay
{
    /** The Day statements this action records. */
    public const TYPES = [PayAuditInputType::DayStatus, PayAuditInputType::OneInSeven, PayAuditInputType::ReserveStatus, PayAuditInputType::VacationStatus, PayAuditInputType::TrainingStatus, PayAuditInputType::SickStatus, PayAuditInputType::CbtStatus, PayAuditInputType::DayOffDuty];

    /** What each statement is called in the stale-form message. */
    private const NAMES = ['day_status' => 'day-off', 'one_in_seven' => 'one-in-seven', 'reserve_status' => 'reserve', 'vacation_status' => 'vacation', 'training_status' => 'training', 'sick_status' => 'sick leave', 'cbt_status' => 'Computer Based Training', 'day_off_duty' => 'day-off duty'];

    /** The longest duty period a day-off duty statement accepts, to catch a mistyped date. */
    private const MAXIMUM_DUTY_HOURS = 48;

    /** How report and release are entered: UTC, as a datetime-local field sends them. */
    private const DUTY_FORMAT = 'Y-m-d\\TH:i';

    /**
     * @param  array{value?: mixed, source?: mixed, reason?: mixed, starts_at?: mixed, ends_at?: mixed}  $input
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
            'starts_at' => ['exclude_unless:value,reported', 'required', 'date_format:'.self::DUTY_FORMAT],
            'ends_at' => ['exclude_unless:value,reported', 'required', 'date_format:'.self::DUTY_FORMAT, 'after:starts_at'],
        ], [
            'date.before_or_equal' => 'Only a Day that has started can be recorded.',
            'value.required' => 'Choose an answer.',
            'source.required' => 'Name the source, such as your awarded line, a crew scheduling message or your Scheduling Portal.',
            'reason.required' => 'Give a reason.',
            'starts_at.required' => 'Enter when you reported, in UTC.',
            'ends_at.required' => 'Enter when you were released, in UTC.',
            'ends_at.after' => 'Release must be after report.',
        ])->after(function (ValidationValidator $validator) use ($date): void {
            if ($validator->errors()->isNotEmpty() || ! isset($validator->getData()['starts_at'], $validator->getData()['ends_at']) || ($validator->getData()['value'] ?? null) !== 'reported') {
                return;
            }

            $this->checkDutyPeriod($validator, $date);
        })->validate();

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
                    'duty_started_at' => isset($validated['starts_at']) ? CarbonImmutable::createFromFormat(self::DUTY_FORMAT, (string) $validated['starts_at'], 'UTC') : null,
                    'duty_ended_at' => isset($validated['ends_at']) ? CarbonImmutable::createFromFormat(self::DUTY_FORMAT, (string) $validated['ends_at'], 'UTC') : null,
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
     * A reported duty period must touch the Day it is recorded on, have ended, and be no longer
     * than a duty period can plausibly run.
     */
    private function checkDutyPeriod(ValidationValidator $validator, string $date): void
    {
        $startsAt = CarbonImmutable::createFromFormat(self::DUTY_FORMAT, (string) $validator->getData()['starts_at'], 'UTC');
        $endsAt = CarbonImmutable::createFromFormat(self::DUTY_FORMAT, (string) $validator->getData()['ends_at'], 'UTC');
        $dayStart = CarbonImmutable::parse($date, 'UTC')->startOfDay();

        if ($startsAt === null || $endsAt === null) {
            return;
        }

        if ($startsAt->gte($dayStart->addDay()) || $endsAt->lte($dayStart)) {
            $validator->errors()->add('starts_at', 'The duty period must fall at least partly on '.$date.' (UTC).');
        } elseif ($endsAt->isAfter(CarbonImmutable::now('UTC'))) {
            $validator->errors()->add('ends_at', 'Release cannot be in the future.');
        } elseif ($startsAt->diffInHours($endsAt) > self::MAXIMUM_DUTY_HOURS) {
            $validator->errors()->add('ends_at', 'A duty period longer than '.self::MAXIMUM_DUTY_HOURS.' hours is not accepted. Check the dates.');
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
