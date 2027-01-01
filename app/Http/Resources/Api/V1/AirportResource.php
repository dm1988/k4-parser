<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Airport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Airport */
class AirportResource extends JsonResource
{
    /**
     * `city_id` and `layover_info` are always null. They remain only to keep the response shape.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'icao' => $this->code_icao,
            'iata' => $this->code_iata,
            'name' => $this->name,
            'city' => $this->city,
            'state' => $this->state,
            'country' => $this->country,
            'city_id' => null,
            'layover_info' => null,
        ];
    }
}
