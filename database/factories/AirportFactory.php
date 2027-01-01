<?php

namespace Database\Factories;

use App\Models\Airport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Airport>
 */
class AirportFactory extends Factory
{
    protected $model = Airport::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code_icao' => fake()->unique()->regexify('Z[A-Z]{3}'),
            'code_iata' => null,
            'name' => fake()->city().' Airport',
            'type' => 'medium_airport',
            'city' => fake()->city(),
            'state' => fake()->randomElement(['AK', 'CA', 'KY', 'NY', 'TX']),
            'country' => 'US',
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'elevation' => fake()->numberBetween(0, 9000),
            'timezone' => null,
        ];
    }

    public function louisville(): static
    {
        return $this->state(fn (): array => [
            'code_icao' => 'KSDF',
            'code_iata' => 'SDF',
            'name' => 'Louisville Muhammad Ali International Airport',
            'type' => 'large_airport',
            'city' => 'Louisville',
            'state' => 'KY',
            'country' => 'US',
        ]);
    }
}
