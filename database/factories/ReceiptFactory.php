<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Receipt;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'actor_id' => fn (array $data): int => Invoice::findOrFail($data['invoice_id'])->issued_by,
            'request_key' => fake()->uuid(),
            'reference' => 'Example payment',
            'amount_cents' => fn (array $data): int => Invoice::findOrFail($data['invoice_id'])->total_cents,
            'received_on' => app(BusinessClock::class)->now()->toDateString(),
        ];
    }
}
