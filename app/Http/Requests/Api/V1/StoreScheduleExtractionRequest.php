<?php

namespace App\Http\Requests\Api\V1;

use App\Exceptions\ApiException;
use App\Validation\ExtractValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreScheduleExtractionRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            ...ExtractValidationRules::scheduleApiRules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'Send an Idempotency-Key header.',
            'idempotency_key.uuid' => 'The Idempotency-Key header must be a UUID.',
            ...ExtractValidationRules::scheduleApiMessages(),
        ];
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return [...$this->all(), 'idempotency_key' => $this->header('Idempotency-Key')];
    }

    /** iOS writes UUIDs in uppercase, so the key is compared in one case. */
    public function idempotencyKey(): string
    {
        return strtolower($this->validated('idempotency_key'));
    }

    /** @return list<UploadedFile> */
    public function uploads(): array
    {
        return array_values($this->validated('files'));
    }

    /** @return list<string> */
    public function eventTypes(): array
    {
        return array_values(array_unique($this->validated('event_types') ?? []));
    }

    protected function prepareForValidation(): void
    {
        if ((int) $this->server('CONTENT_LENGTH') > (int) config('schedule.api.max_request_bytes')) {
            throw new ApiException(413, 'payload_too_large', 'The upload is too large. Send fewer or smaller files.');
        }

        foreach ((array) $this->file('files') as $file) {
            if ($file instanceof UploadedFile && ($file->getSize() > ExtractValidationRules::MAX_FILE_KILOBYTES * 1024
                || in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true))) {
                throw new ApiException(413, 'file_too_large', 'Each file must be 12 MB or smaller.');
            }
        }
    }
}
