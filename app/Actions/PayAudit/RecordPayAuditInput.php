<?php

namespace App\Actions\PayAudit;

use App\Enums\CompensationContext;
use App\Enums\PayAuditInputType;
use App\Models\LogbookEntry;
use App\Models\PayAuditInput;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records a pilot's audit assertion about one of their confirmed logbook entries. The active
 * assertion is superseded, never edited, and a form opened before another tab changed it is
 * rejected. The logbook itself is never written.
 */
class RecordPayAuditInput
{
    /**
     * @param  array{value?: mixed, source?: mixed, reason?: mixed}  $input
     * @param  ?int  $expectedActiveId  The active assertion the form was opened with, or null for none.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $entryPublicId, PayAuditInputType $type, array $input, ?int $expectedActiveId, CompensationContext $context = CompensationContext::Kalitta): PayAuditInput
    {
        $entry = $user->logbookEntries()->where('public_id', $entryPublicId)->with('currentRevision')->first();
        abort_if($entry === null, 404);
        $revision = $entry->currentRevision;

        if ($revision === null) {
            throw ValidationException::withMessages(['review' => 'Confirm this logbook entry before using it in a pay audit.']);
        }

        $validated = Validator::make($input, [
            'value' => ['required', Rule::in($type->values())],
            'source' => ['required', 'string', 'max:200'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'source.required' => 'Name the source, such as your roster or the company schedule.',
            'reason.required' => 'Give a reason.',
        ])->validate();

        if ($type === PayAuditInputType::BlockBasis && ($revision->total_seconds === null || ($revision->out_at !== null && $revision->in_at !== null))) {
            throw ValidationException::withMessages(['review' => 'Only an entry with a reported total and no OUT and IN times needs this confirmation.']);
        }

        $key = PayAuditInput::activeKey($user, $context, $entry, $type);

        try {
            return DB::transaction(function () use ($user, $entry, $revision, $type, $validated, $expectedActiveId, $context, $key): PayAuditInput {
                $active = PayAuditInput::query()->where('active_key', $key)->lockForUpdate()->first();

                if ($active?->id !== $expectedActiveId) {
                    throw ValidationException::withMessages(['review' => 'This flight\'s audit confirmation changed in another tab. Reload to see it.']);
                }

                $active?->update(['active_key' => null, 'superseded_at' => now()]);

                return PayAuditInput::query()->create([
                    'user_id' => $user->id,
                    'context' => $context,
                    'logbook_entry_id' => $entry->id,
                    'logbook_entry_revision_id' => $revision->id,
                    'type' => $type,
                    'value' => $validated['value'],
                    'source' => trim((string) $validated['source']),
                    'reason' => trim((string) $validated['reason']),
                    'active_key' => $key,
                    'supersedes_id' => $active?->id,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['review' => 'This flight\'s audit confirmation changed in another tab. Reload to see it.']);
        }
    }

    /**
     * The active assertion's ID, captured when a review form opens.
     */
    public static function activeId(User $user, LogbookEntry $entry, PayAuditInputType $type, CompensationContext $context = CompensationContext::Kalitta): ?int
    {
        $id = PayAuditInput::query()->where('active_key', PayAuditInput::activeKey($user, $context, $entry, $type))->value('id');

        return $id === null ? null : (int) $id;
    }
}
