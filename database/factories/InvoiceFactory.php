<?php

namespace Database\Factories;

use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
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
            'contact_id' => fn (array $data): int => Deal::findOrFail($data['deal_id'])->contact_id,
            'issued_by' => fn (array $data): int => Deal::findOrFail($data['deal_id'])->converted_by,
            'quote_id' => function (array $data): int {
                $deal = Deal::findOrFail($data['deal_id']);

                return $deal->current_quote_id ?? Quote::factory()->for($deal)->create([
                    'status' => 'given', 'given_at' => app(BusinessClock::class)->now()->utc(), 'given_by' => $data['issued_by'],
                ])->id;
            },
            'quote_version' => fn (array $data): int => Quote::findOrFail($data['quote_id'])->version,
            'number' => 'SAMPLE-'.fake()->uuid(),
            'currency' => 'USD',
            'customer_name' => fn (array $data): string => Deal::findOrFail($data['deal_id'])->contact->name,
            'service_name' => fn (array $data): string => Deal::findOrFail($data['deal_id'])->service->name,
            'total_cents' => fn (array $data): int => Quote::findOrFail($data['quote_id'])->amount_cents,
            'issued_on' => app(BusinessClock::class)->now()->toDateString(),
        ];
    }
}
