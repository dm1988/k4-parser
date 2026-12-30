<?php

namespace App\Validation;

use App\Enums\ScheduleEventType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ExtractValidationRules
{
    public const int MAX_FILE_KILOBYTES = 12288;

    /** @var array<string, string> The file extensions the API accepts, with the content type each must hold. */
    private const array API_FILE_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * @param  bool  $separatePdfs  Whether several PDFs may be uploaded together, each as its own roster.
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rosterRules(string $eventTypesField = 'event_types', bool $separatePdfs = false): array
    {
        return [
            'files' => [
                'nullable',
                'array',
                'max:'.config('schedule.max_screenshot_uploads'),
                'required_without:text',
                'prohibits:text',
                $separatePdfs ? self::pdfsNotMixedWithImages(...) : self::pdfUploadedAlone(...),
            ],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,bmp,tif,tiff,webp', 'max:'.self::MAX_FILE_KILOBYTES],
            'text' => [
                'nullable',
                'string',
                'required_without:files',
                'prohibits:files',
            ],
            $eventTypesField => ['nullable', 'array'],
            $eventTypesField.'.*' => [Rule::in(ScheduleEventType::filterValues())],
        ];
    }

    /** @return array<string, string> */
    public static function rosterMessages(string $eventTypesField = 'event_types'): array
    {
        $maxScreenshotUploads = (int) config('schedule.max_screenshot_uploads');

        return [
            'files.required_without' => 'Please provide either roster text or one or more uploaded files.',
            'files.max' => "You may upload up to {$maxScreenshotUploads} ".Str::plural('image', $maxScreenshotUploads).'.',
            'files.prohibits' => 'Uploaded files cannot be combined with roster text.',
            'text.required_without' => 'Please provide either roster text or an uploaded file.',
            'text.prohibits' => 'Roster text cannot be combined with uploaded files.',
            $eventTypesField.'.*.in' => 'The selected event type is invalid.',
        ];
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public static function scheduleApiRules(): array
    {
        return [
            'files' => ['bail', 'required', 'array', 'max:'.config('schedule.max_screenshot_uploads'), self::pdfUploadedAlone(...)],
            'files.*' => ['bail', 'file', 'max:'.self::MAX_FILE_KILOBYTES, self::supportedApiFile(...)],
            'event_types' => ['nullable', 'array'],
            'event_types.*' => [Rule::in(ScheduleEventType::filterValues())],
        ];
    }

    /** @return array<string, string> */
    public static function scheduleApiMessages(): array
    {
        $maxFiles = (int) config('schedule.max_screenshot_uploads');

        return [
            'files.required' => 'Upload one PDF or at least one screenshot.',
            'files.max' => "Upload no more than {$maxFiles} screenshots.",
            'event_types.*.in' => 'The selected event type is invalid.',
        ];
    }

    private static function pdfUploadedAlone(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_array($value) && self::pdfCount($value) > 0 && count($value) > 1) {
            $fail('A PDF must be uploaded by itself.');
        }
    }

    private static function pdfsNotMixedWithImages(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_array($value) && self::pdfCount($value) > 0 && self::pdfCount($value) < count($value)) {
            $fail('Upload roster PDFs and screenshots separately.');
        }
    }

    /** @param  array<mixed>  $files */
    private static function pdfCount(array $files): int
    {
        return count(array_filter(
            $files,
            static fn (mixed $file): bool => $file instanceof UploadedFile
                && $file->getMimeType() === 'application/pdf',
        ));
    }

    /** Requires a supported extension that matches the detected content, and a safe decoded image size. */
    private static function supportedApiFile(string $attribute, mixed $value, \Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $mimeType = $value->getMimeType();

        if ($mimeType === null || (self::API_FILE_TYPES[strtolower($value->getClientOriginalExtension())] ?? null) !== $mimeType) {
            $fail('Upload a PDF, JPEG, PNG, or WebP file whose extension matches its contents.');

            return;
        }

        if ($mimeType === 'application/pdf') {
            return;
        }

        $dimensions = @getimagesize((string) $value->getRealPath());

        if ($dimensions === false) {
            $fail('This image could not be read.');
        } elseif ((int) config('schedule.api.max_image_pixels') < $dimensions[0] * $dimensions[1]) {
            $fail('This image has too many pixels. Upload a smaller screenshot.');
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public static function textRules(): array
    {
        return [
            'text' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public static function textMessages(): array
    {
        return [
            'text.required' => 'Please provide some text to parse.',
        ];
    }
}
