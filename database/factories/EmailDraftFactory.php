<?php

namespace Database\Factories;

use App\Models\EmailDraft;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmailDraft> */
class EmailDraftFactory extends Factory
{
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
            'author_id' => fn (array $fields) => Lead::findOrFail($fields['lead_id'])->owner_id,
            'recipient' => 'demo@example.test',
            'subject' => 'Review our sample terms',
            'body' => 'Would you like to review the proposed schedule?',
        ];
    }
}
