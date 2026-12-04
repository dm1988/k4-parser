<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ShowFlightTimeReportRequest extends FormRequest
{
    /** Invalid dates return to the current month's report with the input restored. */
    protected $redirectRoute = 'reports.flight-time';

    public function authorize(): bool
    {
        return $this->user()?->can('use-pilot-logbook') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_from.required_with' => 'Enter the first day of the period.',
            'date_to.required_with' => 'Enter the last day of the period.',
            'date_to.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }

    /**
     * The inclusive UTC period: the requested dates, or the current UTC month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(): array
    {
        $from = $this->validated('date_from');
        $to = $this->validated('date_to');

        if (! is_string($from) || ! is_string($to)) {
            $today = CarbonImmutable::now('UTC');

            return [$today->startOfMonth()->startOfDay(), $today->endOfMonth()->startOfDay()];
        }

        return [CarbonImmutable::parse($from, 'UTC')->startOfDay(), CarbonImmutable::parse($to, 'UTC')->startOfDay()];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            static fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value),
            $this->only(['date_from', 'date_to']),
        ));
    }
}
