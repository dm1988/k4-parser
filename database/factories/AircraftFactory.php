<?php

namespace Database\Factories;

use App\Models\Aircraft;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Aircraft>
 */
class AircraftFactory extends Factory
{
    protected $model = Aircraft::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $series = fake()->randomElement(['769', '770', '771', '772', '773', '774', '775', '776', '778', '779', '780', '793', '794']);

        return [
            'tail_number' => sprintf('N%sCK', $series),
            'manufacturer' => 'Boeing',
            'type' => 'Boeing 777-F',
            'model' => '777-F',
            'is_active' => true,
            'airline' => 'Kalitta Air, LLC',
        ];
    }

    public function freighter777(): static
    {
        return $this->state(fn (): array => [
            'type' => 'Boeing 777-F',
            'model' => '777-F',
        ]);
    }

    public function ersf777(): static
    {
        return $this->state(fn (): array => [
            'type' => 'Boeing 777-300ERSF',
            'model' => '777-300ERSF',
        ]);
    }

    public function freighter747(): static
    {
        return $this->state(fn (): array => [
            'type' => 'Boeing 747-400F',
            'model' => '747-400F',
        ]);
    }
}
