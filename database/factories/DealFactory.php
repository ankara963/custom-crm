<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Service;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deal>
 */
class DealFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['contact_id' => Contact::factory(), 'service_id' => Service::factory(), 'name' => 'Demo job', 'converted_at' => app(BusinessClock::class)->now()->utc(), 'lead_id' => fn (array $fields) => Lead::factory()->create(['contact_id' => $fields['contact_id'], 'service_id' => $fields['service_id'], 'converted_at' => $fields['converted_at']])->id, 'converted_by' => fn (array $fields) => Lead::findOrFail($fields['lead_id'])->owner_id];
    }
}
