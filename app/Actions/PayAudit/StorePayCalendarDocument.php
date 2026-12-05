<?php

namespace App\Actions\PayAudit;

use App\Models\PayCalendar;
use App\Models\PayCalendarDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Stores an uploaded payroll calendar PDF privately as an unpublished version. The file is kept
 * as uploaded; it is not parsed, and nothing remote is fetched.
 */
class StorePayCalendarDocument
{
    public const DISK = 'local';

    public const MAX_KILOBYTES = 10240;

    /**
     * @throws ValidationException
     */
    public function handle(User $admin, PayCalendar $calendar, UploadedFile $file): PayCalendarDocument
    {
        Gate::forUser($admin)->authorize('update', $calendar);
        $contents = (string) file_get_contents($file->getRealPath());

        if (! str_starts_with($contents, '%PDF-') || $file->getSize() > self::MAX_KILOBYTES * 1024) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF of 10 MB or less.']);
        }

        $digest = hash('sha256', $contents);

        if ($calendar->documents()->where('sha256', $digest)->exists()) {
            throw ValidationException::withMessages(['file' => 'This PDF is already uploaded for this calendar.']);
        }

        $path = 'pay-calendars/'.$calendar->id.'/'.$digest.'.pdf';
        Storage::disk(self::DISK)->put($path, $contents);
        $name = trim(preg_replace('/[^\pL\pN ._()-]+/u', '', $file->getClientOriginalName()) ?? '');

        return $calendar->documents()->create([
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $name === '' ? 'payroll-calendar.pdf' : mb_substr($name, 0, 200),
            'sha256' => $digest,
            'size_bytes' => strlen($contents),
            'uploaded_by' => $admin->id,
        ]);
    }
}
