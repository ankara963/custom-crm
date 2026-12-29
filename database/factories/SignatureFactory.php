<?php

namespace Database\Factories;

use App\Models\Deal;
use App\Models\Signature;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Signature>
 */
class SignatureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'actor_id' => fn (array $data): int => Deal::findOrFail($data['deal_id'])->converted_by,
            'reference' => 'Example agreement',
            'occurred_at' => app(BusinessClock::class)->now()->utc(),
        ];
    }
}
