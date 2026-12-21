<?php

namespace App\Http\Requests;

use App\Enums\CrewBidGoal;
use App\Enums\FlightTracker;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'airline_iata_code' => $this->normalizedCode('airline_iata_code'),
            'airline_icao_code' => $this->normalizedCode('airline_icao_code'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'airline_iata_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Z0-9]{2}$/'],
            'airline_icao_code' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'flight_tracker_preference' => ['sometimes', 'required', Rule::enum(FlightTracker::class)],
            'crew_bid_seat_preference' => ['sometimes', 'required', 'string', Rule::in(['FO', 'CA'])],
            'crew_bid_fleet_preference' => ['sometimes', 'required', 'string', Rule::in(['747', '777'])],
            'crew_bid_default_goals' => ['sometimes', 'array', 'list', 'max:'.count(CrewBidGoal::cases())],
            'crew_bid_default_goals.*' => ['nullable', 'string', 'distinct:strict', Rule::enum(CrewBidGoal::class)],
            'crew_pay_settings' => ['sometimes', 'required', 'array:longevity_date,check_airman'],
            'crew_pay_settings.longevity_date' => ['present_with:crew_pay_settings', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now('UTC')->format('Y-m-d')],
            'crew_pay_settings.check_airman' => ['required_with:crew_pay_settings', 'boolean'],
        ];
    }

    private function normalizedCode(string $key): ?string
    {
        $value = strtoupper(trim((string) $this->input($key)));

        return $value === '' ? null : $value;
    }
}
