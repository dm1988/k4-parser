<?php

namespace App\Http\Requests;

use App\Enums\LogbookEntryKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportLogbookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('use-pilot-logbook') ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::enum(LogbookEntryKind::class)],
            'tail' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9 \-]{2,12}\z/'],
            'entry' => ['nullable', 'string', 'ulid'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'remarks' => ['nullable', 'boolean'],
        ];
    }
}
