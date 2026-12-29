<?php

namespace Database\Factories;

use App\Models\PersonalView;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PersonalView>
 */
class PersonalViewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'module' => 'leads',
            'name' => 'Sample '.fake()->unique()->numerify('####'),
            'filters' => [],
            'columns' => ['name', 'owner'],
            'sort' => 'name',
            'direction' => 'asc',
        ];
    }
}
