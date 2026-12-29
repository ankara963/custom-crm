<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'demo-lead-'.fake()->uuid(),
            'name' => fake()->name(),
            'email' => fake()->uuid().'@example.test',
            'source' => 'direct',
            'creator_id' => User::factory(),
            'owner_id' => static fn (array $data): int => $data['creator_id'],
            'entered_at' => app(BusinessClock::class)->now()->utc(),
        ];
    }
}
