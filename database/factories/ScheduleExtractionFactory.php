<?php

namespace Database\Factories;

use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use App\Models\ScheduleExtraction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleExtraction>
 */
class ScheduleExtractionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => fake()->uuid(),
            'user_id' => User::factory(),
            'idempotency_key' => fake()->uuid(),
            'payload_fingerprint' => hash('sha256', fake()->uuid()),
            'status' => ScheduleExtractionStatus::Pending,
            'event_types' => [],
            'input_paths' => [],
            'expires_at' => now()->addDay(),
        ];
    }

    public function processing(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ScheduleExtractionStatus::Processing,
            'attempt_token' => fake()->uuid(),
            'started_at' => now(),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ScheduleExtractionStatus::Completed,
            'input_paths' => null,
            'events_path' => $attributes['uuid'].'/events.json',
            'event_count' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    public function failed(ScheduleExtractionError $error = ScheduleExtractionError::NoEventsFound, ?int $filePosition = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ScheduleExtractionStatus::Failed,
            'input_paths' => null,
            'error_code' => $error,
            'error_file_position' => $filePosition,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => ['expires_at' => now()->subMinute()]);
    }
}
