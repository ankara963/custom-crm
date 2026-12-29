<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadEvent>
 */
class LeadEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
            'actor_id' => User::factory(),
            'type' => 'created',
            'occurred_at' => app(BusinessClock::class)->now()->utc(),
            'changes' => ['Stage' => ['old' => null, 'new' => 'New lead']],
        ];
    }
}
