<?php

namespace App\Actions\PayAudit;

use App\Models\PayCalendarDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Publishes an uploaded calendar PDF to pilots. Replacing a published PDF needs a reason, and
 * the replaced file stays on record for saved runs that name it.
 */
class PublishPayCalendarDocument
{
    /**
     * @throws ValidationException
     */
    public function handle(User $admin, PayCalendarDocument $document, ?string $reason): PayCalendarDocument
    {
        Gate::forUser($admin)->authorize('update', $document);
        $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;

        return DB::transaction(function () use ($admin, $document, $reason): PayCalendarDocument {
            $document = PayCalendarDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->isPublished()) {
                throw ValidationException::withMessages(['reason' => 'This PDF is already published.']);
            }

            $replacing = PayCalendarDocument::query()->where('pay_calendar_id', $document->pay_calendar_id)->whereNotNull('published_at')->exists();

            if ($replacing && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Give a reason for replacing the published PDF.']);
            }

            $document->update(['published_at' => now(), 'published_by' => $admin->id, 'publication_reason' => $reason]);

            return $document;
        }, 3);
    }
}
