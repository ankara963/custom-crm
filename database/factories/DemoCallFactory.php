<?php

namespace Database\Factories;

use App\Models\DemoCall;
use App\Models\Lead;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DemoCall> */
class DemoCallFactory extends Factory
{
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
            'actor_id' => fn (array $fields) => Lead::findOrFail($fields['lead_id'])->owner_id,
            'state' => 'started',
            'started_at' => app(BusinessClock::class)->now()->utc(),
            'expires_at' => now()->addMinutes(DemoCall::LIFETIME_MINUTES),
        ];
    }
}
