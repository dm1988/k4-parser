<?php

namespace App\Validation;

use App\Enums\LogbookEntryKind;
use App\Services\Logbook\LogbookDuration;
use App\Services\Logbook\LogbookEntryFields;
use App\ValueObjects\FlightDesignator;
use Closure;
use Illuminate\Validation\Rule;

class LogbookEntryValidationRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $rules = [
            'form' => ['array:'.implode(',', array_keys(LogbookEntryFields::blank()))],
            'form.kind' => ['required', Rule::enum(LogbookEntryKind::class)],
            'form.flight_date' => ['required', 'date_format:Y-m-d'],
            'form.flight' => ['nullable', 'string', 'max:16', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && trim($value) !== '' && FlightDesignator::parse($value) === null) {
                    $fail('Enter a flight number such as K4 255, CKS255, or 255.');
                }
            }],
            'form.origin' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9]{3,4}\z/'],
            'form.destination' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9]{3,4}\z/'],
            'form.tail_number' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9 \-]{2,12}\z/'],
            'form.aircraft_type' => ['nullable', 'string', 'max:32'],
            'form.pilot_flying' => ['nullable', 'in:pf,pm'],
            'form.approaches' => ['nullable', 'string', 'max:300'],
            'form.remarks' => ['nullable', 'string', 'max:5000'],
        ];

        foreach (array_keys(LogbookEntryFields::CLOCKS) as $field) {
            $rules['form.'.$field] = ['nullable', 'string', 'regex:/\A(?:[01]\d|2[0-3]):?[0-5]\d\z/'];
        }

        foreach (array_keys(LogbookEntryFields::DURATIONS) as $field) {
            $rules['form.'.$field] = ['nullable', 'string', 'regex:'.LogbookDuration::INPUT_PATTERN];
        }

        foreach (LogbookEntryFields::COUNTS as $field) {
            $rules['form.'.$field] = ['nullable', 'integer', 'min:0', 'max:99'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $messages = [
            'form.origin.regex' => 'Enter a three- or four-character airport code.',
            'form.destination.regex' => 'Enter a three- or four-character airport code.',
            'form.tail_number.regex' => 'Enter a registration using letters, numbers, spaces, or hyphens.',
        ];

        foreach (array_keys(LogbookEntryFields::CLOCKS) as $field) {
            $messages['form.'.$field.'.regex'] = 'Enter a UTC time as HH:MM.';
        }

        foreach (array_keys(LogbookEntryFields::DURATIONS) as $field) {
            $messages['form.'.$field.'.regex'] = 'Enter a duration as H:MM or decimal hours, such as 6:36 or 6.6.';
        }

        return $messages;
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'form.kind' => 'entry type',
            'form.flight_date' => 'flight date',
            'form.out' => 'OUT',
            'form.off' => 'OFF',
            'form.on' => 'ON',
            'form.in' => 'IN',
        ];
    }
}
