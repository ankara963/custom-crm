<?php

namespace Database\Factories;

use App\Models\Interaction;
use App\Models\Lead;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Interaction>
 */
class InteractionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['lead_id' => Lead::factory(), 'kind' => 'note', 'summary' => 'Review requested', 'recorded_by' => fn (array $fields) => Lead::findOrFail($fields['lead_id'])->creator_id, 'occurred_at' => app(BusinessClock::class)->now()->utc()];
    }
}
