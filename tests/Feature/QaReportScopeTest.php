<?php

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Quote;
use App\Models\QuoteRow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class)->group('reports');

it('excludes only the identified QA sale on request and leaves the customer and billing history intact', function (string $customer, string $reference, bool $matches): void {
    config(['leviosa.now' => '2027-01-15 12:00:00', 'leviosa.timezone' => 'America/New_York']);
    $state = DemoState::factory()->create();
    DB::table('invoice_counters')->insertOrIgnore(['is_demo' => true, 'last_number' => 0]);
    $actor = User::factory()->create(['demo_account' => 'alex', 'active' => true, 'role' => 'admin']);
    $this->actingAs($actor);
    $contact = Contact::factory()->create(['name' => $customer]);
    foreach ([$reference, 'QA-QUARTZ71-DEP'] as $receipt) {
        $deal = Deal::factory()->for($contact)->create();
        $deal->lead->update(['stage' => 'Pending']);
        $quote = Quote::factory()->for($deal)->create([
            'given_by' => $actor->id, 'status' => 'given', 'given_at' => '2027-01-15 17:00:00', 'amount_cents' => 100000,
        ]);
        QuoteRow::factory()->for($quote)->create(['amount_cents' => 100000]);
        $deal->update(['current_quote_id' => $quote->id]);
        $this->postJson('/deals/'.$deal->id.'/receipts', [
            'generation' => $state->generation, 'request_key' => (string) Str::uuid(), 'quote_id' => $quote->id,
            'amount' => '250', 'reference' => $receipt, 'received_on' => '2027-01-15',
        ])->assertOk();
    }

    $jobs = $matches ? 1 : 2;
    $expected = ['booked' => $jobs * 100000, 'cash' => $jobs * 25000, 'outstanding' => $jobs * 75000];
    $report = $this->get('/reports?scope=exclude_qa&metric=booked')->assertOk()->inertiaProps('report');
    expect($report['has_qa_sale'])->toBe($matches)
        ->and($report['totals'])->toMatchArray($expected)
        ->and(array_column($report['detail']['records'], 'id'))->toBe($matches ? [2] : [1, 2])
        ->and($report['detail']['back'])->toContain('scope=exclude_qa');
    expect($this->get('/?scope=exclude_qa')->inertiaProps('management.totals'))->toBe($report['totals']);
    foreach (['collections' => 'receipts', 'pipeline' => 'closed', 'entries' => 'closed', 'service' => 'won'] as $view => $key) {
        expect($this->get('/reports?scope=exclude_qa&view='.$view)->inertiaProps('report.totals.'.$key))->toBe($jobs);
    }
    expect($this->get('/reports')->inertiaProps('report.totals.booked'))->toBe(200000)
        ->and($this->get('/')->inertiaProps('management.totals.cash'))->toBe(50000);
    $this->assertDatabaseCount('receipts', 2);
    $this->get('/invoices/1')->assertOk();
})->with([
    'exact fixture' => ['QA Riley Demo', 'QA-QUARTZ71-DEP', true],
    'wrong name' => ['Another customer', 'QA-QUARTZ71-DEP', false],
    'wrong receipt' => ['QA Riley Demo', 'Actual receipt', false],
    'case variant' => ['QA Riley Demo', 'qa-quartz71-dep', false],
]);
