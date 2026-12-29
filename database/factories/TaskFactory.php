<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Models\Task;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['lead_id' => Lead::factory(), 'kind' => 'task', 'subject' => 'Review inquiry', 'assignee_id' => fn (array $fields) => Lead::findOrFail($fields['lead_id'])->owner_id, 'due_at' => app(BusinessClock::class)->now()->addDay()->utc()];
    }
}
