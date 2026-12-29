<?php

namespace Database\Factories;

use App\Models\DemoState;
use App\Support\DemoDataset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DemoState>
 */
class DemoStateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'target' => DemoDataset::TARGET,
            'generation' => fake()->uuid(),
        ];
    }
}
