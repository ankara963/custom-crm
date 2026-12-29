<?php

namespace Database\Factories;

use App\Models\Deal;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['deal_id' => Deal::factory(), 'version' => 1, 'payment_type' => 'full', 'amount_cents' => 10000, 'created_by' => fn (array $fields) => Deal::findOrFail($fields['deal_id'])->converted_by];
    }
}
