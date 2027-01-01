<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

class AirportLookupRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'icao' => ['required_without:iata', 'prohibits:iata', 'string', 'size:4'],
            'iata' => ['required_without:icao', 'prohibits:icao', 'string', 'size:3'],
        ];
    }

    /** This endpoint keeps Laravel's validation JSON, which its clients had before the move, not the API's error envelope. */
    protected function failedValidation(Validator $validator): never
    {
        $exception = new ValidationException($validator);

        throw new HttpResponseException(response()->json([
            'message' => $exception->getMessage(),
            'errors' => $exception->errors(),
        ], $exception->status));
    }
}
