<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceDue;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceDue>
 */
class InvoiceDueFactory extends Factory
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
            'position' => 1, 'kind' => 'full',
            'amount_cents' => fn (array $data): int => Invoice::findOrFail($data['invoice_id'])->total_cents,
            'due_date' => app(BusinessClock::class)->now()->addWeek()->toDateString(),
        ];
    }
}
