<?php

namespace Database\Factories;

use App\Models\Allocation;
use App\Models\InvoiceDue;
use App\Models\Receipt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Allocation>
 */
class AllocationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_id' => Receipt::factory(),
            'invoice_id' => fn (array $data): int => Receipt::findOrFail($data['receipt_id'])->invoice_id,
            'due_id' => fn (array $data): int => InvoiceDue::where('invoice_id', $data['invoice_id'])->value('id') ?? InvoiceDue::factory()->create(['invoice_id' => $data['invoice_id']])->id,
            'amount_cents' => fn (array $data): int => Receipt::findOrFail($data['receipt_id'])->amount_cents,
        ];
    }
}
