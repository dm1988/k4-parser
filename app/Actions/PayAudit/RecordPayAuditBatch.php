<?php

namespace App\Actions\PayAudit;

use App\Enums\CompensationContext;
use App\Enums\FlightParticipation;
use App\Enums\PayAuditInputType;
use App\Models\PayAuditInput;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records one answer, with one shared source, for several Days or deadhead legs the pilot
 * selected. The pilot first previews each subject's current answer and the change; saving writes
 * the changed ones through the same single-subject actions, all or none, and is refused when any
 * subject changed after the preview. Unchanged subjects are skipped. Nothing is inferred: every
 * subject and the answer come from the pilot.
 *
 * @phpstan-type Change array{subject: string, current: ?string, expected_id: ?int, change: 'new'|'changed'|'unchanged'}
 */
class RecordPayAuditBatch
{
    /**
     * Day statements a batch can record. Duty on a day off is left out: each Day needs its own
     * report and release times.
     */
    public const DAY_TYPES = [PayAuditInputType::DayStatus, PayAuditInputType::OneInSeven, PayAuditInputType::ReserveStatus, PayAuditInputType::VacationStatus, PayAuditInputType::TrainingStatus, PayAuditInputType::SickStatus, PayAuditInputType::CbtStatus];

    /** The most subjects one batch records, about two contract Months of Days. */
    public const MAX_SUBJECTS = 62;

    public function __construct(
        private RecordPayAuditDay $recordDay,
        private RecordDeadheadCarrier $recordCarrier,
    ) {}

    public static function supports(?PayAuditInputType $type): bool
    {
        return $type === PayAuditInputType::DeadheadCarrier || in_array($type, self::DAY_TYPES, true);
    }

    /**
     * Each selected subject's active answer and what saving would change.
     *
     * @param  list<string>  $subjects  UTC dates, or deadhead leg public IDs.
     * @param  array{value?: mixed, source?: mixed, reason?: mixed}  $input
     * @return list<Change>
     *
     * @throws ValidationException
     */
    public function preview(User $user, PayAuditInputType $type, array $subjects, array $input, CompensationContext $context = CompensationContext::Kalitta): array
    {
        abort_unless(self::supports($type), 404);

        Validator::make(['subjects' => $subjects, ...$input], [
            'subjects' => ['required', 'array', 'max:'.self::MAX_SUBJECTS],
            'subjects.*' => ['required', 'string', 'distinct'],
            'value' => ['required', Rule::in($type->values())],
            'source' => ['required', 'string', 'max:200'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'subjects.required' => $type === PayAuditInputType::DeadheadCarrier ? 'Select at least one deadhead.' : 'Select at least one Day.',
            'subjects.max' => 'Select '.self::MAX_SUBJECTS.' or fewer at a time.',
            'value.required' => 'Choose an answer.',
            'source.required' => 'Name the source that covers every selected item.',
        ])->validate();

        $today = CarbonImmutable::now('UTC')->toDateString();
        $changes = [];

        foreach ($subjects as $subject) {
            if ($type === PayAuditInputType::DeadheadCarrier) {
                $leg = $user->pilotFlightLegs()->active()->where('public_id', $subject)->where('participation', FlightParticipation::Deadhead)->first();
                abort_if($leg === null, 404);
                $key = PayAuditInput::activeLegKey($user, $context, $leg, $type);
            } else {
                if (! CarbonImmutable::hasFormat($subject, 'Y-m-d') || $subject > $today) {
                    throw ValidationException::withMessages(['subjects' => 'Only Days that have started can be recorded.']);
                }

                $key = PayAuditInput::activeDateKey($user, $context, $subject, $type);
            }

            $active = PayAuditInput::query()->where('active_key', $key)->first();
            $changes[] = [
                'subject' => $subject,
                'current' => $active?->value,
                'expected_id' => $active?->id,
                'change' => match (true) {
                    $active === null => 'new',
                    $active->value === $input['value'] => 'unchanged',
                    default => 'changed',
                },
            ];
        }

        return $changes;
    }

    /**
     * Saves the previewed changes, all or none.
     *
     * @param  list<Change>  $changes  As preview returned them.
     * @param  array{value?: mixed, source?: mixed, reason?: mixed}  $input
     * @return int How many answers were recorded.
     *
     * @throws ValidationException
     */
    public function handle(User $user, PayAuditInputType $type, array $changes, array $input, CompensationContext $context = CompensationContext::Kalitta): int
    {
        abort_unless(self::supports($type), 404);
        $toSave = array_values(array_filter($changes, fn (array $change): bool => $change['change'] !== 'unchanged'));

        return DB::transaction(function () use ($user, $type, $toSave, $input, $context): int {
            foreach ($toSave as $change) {
                $type === PayAuditInputType::DeadheadCarrier
                    ? $this->recordCarrier->handle($user, $change['subject'], $input, $change['expected_id'], $context)
                    : $this->recordDay->handle($user, $change['subject'], $type, $input, $change['expected_id'], $context);
            }

            return count($toSave);
        });
    }
}
