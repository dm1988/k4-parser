<?php

namespace App\Http\Requests;

use App\ValueObjects\FlightDesignator;
use App\ValueObjects\QuickFlightQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SearchFlightsRequest extends FormRequest
{
    /** Invalid criteria return to the empty search page with the input restored. */
    protected $redirectRoute = 'flights.search';

    public function authorize(): bool
    {
        return $this->user()?->can('use-pilot-schedule') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:40'],
            'flight' => ['nullable', 'string', 'max:16'],
            'from' => ['nullable', 'string', 'regex:/\A[A-Za-z]{3,4}\z/'],
            'to' => ['nullable', 'string', 'regex:/\A[A-Za-z]{3,4}\z/'],
            'tail' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9 \-]{2,12}\z/'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'source' => ['nullable', 'string', 'in:schedule,dispatch,logbook'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.regex' => 'Enter a three-letter IATA or four-letter ICAO airport code.',
            'to.regex' => 'Enter a three-letter IATA or four-letter ICAO airport code.',
            'tail.regex' => 'Enter a registration using letters, numbers, spaces, or hyphens.',
            'date_to.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $quick = $this->input('q');

                if (! $validator->errors()->has('q') && is_string($quick) && trim($quick) !== '' && QuickFlightQuery::parse($quick) === null) {
                    $validator->errors()->add('q', 'Search for a flight number, airport, tail number, or date such as 2026-12-03.');
                }

                $flight = $this->input('flight');

                if (! $validator->errors()->has('flight') && is_string($flight) && trim($flight) !== '' && FlightDesignator::parse($flight) === null) {
                    $validator->errors()->add('flight', 'Enter a flight number such as K4 255, K4255-2, or 255.');
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            static fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value),
            $this->only(['q', 'flight', 'from', 'to', 'tail', 'date_from', 'date_to', 'source']),
        ));
    }
}
