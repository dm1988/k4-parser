<?php

namespace Database\Factories;

use App\Enums\CompensationContext;
use App\Enums\PayAuditInputType;
use App\Models\LogbookEntry;
use App\Models\PayAuditInput;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayAuditInput>
 */
class PayAuditInputFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => fn (array $attributes): int => LogbookEntry::query()->findOrFail($attributes['logbook_entry_id'])->user_id,
            'context' => CompensationContext::Kalitta,
            'logbook_entry_id' => LogbookEntry::factory()->confirmed(),
            'logbook_entry_revision_id' => fn (array $attributes): ?int => LogbookEntry::query()->findOrFail($attributes['logbook_entry_id'])->current_revision_id,
            'type' => PayAuditInputType::Inclusion,
            'value' => 'include',
            'source' => 'Company roster',
            'reason' => 'Flown for Kalitta',
        ];
    }
}
