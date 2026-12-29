<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\SampleFile;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SampleFile> */
class SampleFileFactory extends Factory
{
    public function definition(): array
    {
        $now = app(BusinessClock::class)->now()->utc();

        return [
            'contact_id' => Contact::factory(),
            'template' => 'credit_example', 'category' => 'credit', 'source' => 'sample',
            'added_by' => fn () => User::where('demo_account', 'sam')->sole()->id,
            'created_at' => $now, 'updated_at' => $now,
        ];
    }
}
