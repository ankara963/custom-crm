<?php

namespace Database\Factories;

use App\Models\Quote;
use App\Models\QuoteRow;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuoteRow>
 */
class QuoteRowFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['quote_id' => Quote::factory(), 'position' => 1, 'kind' => 'full', 'amount_cents' => 10000, 'due_date' => app(BusinessClock::class)->now()->addWeek()->toDateString()];
    }
}
