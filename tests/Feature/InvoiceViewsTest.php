<?php

use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->generation = DemoState::sole()->generation;
});

it('uses one summary for the job, contact, invoice, board and filtered list after a receipt', function (): void {
    $this->actingAs($this->sam);
    $this->get('/invoices?overdue=1')->assertInertia(fn (Assert $page) => $page->component('Invoices/Index')
        ->where('total', 1)->where('invoices.0.overdue_cents', 15000)->where('invoices.0.balance_cents', 65000)
        ->where('invoices.0.status', 'Part paid')->missing('invoices.0.receipts'));
    $this->get('/invoices?customer=1&status=Paid')->assertInertia(fn (Assert $page) => $page->where('total', 1)->where('invoices.0.customer_name', 'Maya Torres'));
    $this->get('/invoices?q=0002&status=Unpaid')->assertInertia(fn (Assert $page) => $page->where('total', 0));
    $this->getJson('/search?q=Sample-0002')->assertJsonPath('invoices.0.name', 'SAMPLE-0002');
    $this->get('/invoices?q=sample-0002')->assertInertia(fn (Assert $page) => $page->where('total', 1));
    $this->post('/deals/2/receipts', [
        'amount' => '150', 'reference' => 'Catch up', 'received_on' => '2027-01-15', 'quote_id' => 2,
        'request_key' => (string) Str::uuid(), 'generation' => $this->generation,
    ])->assertSessionHasNoErrors()->assertSessionHas('invoice_id', 2);
    foreach (['/invoices/2' => 'invoice', '/contacts/2' => 'invoices.0', '/deals/2' => 'deal.billing.invoice',
        '/quotes/2' => 'billing.invoice', '/deals?view=closed' => 'deals.0.billing.invoice', '/invoices?customer=2' => 'invoices.0'] as $url => $key) {
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where($key.'.paid_cents', 50000)->where($key.'.balance_cents', 50000)->where($key.'.overdue_cents', 0)
            ->where($key.'.next_due.due_date', '2027-02-10'));
    }
    $this->get('/invoices?overdue=1')->assertInertia(fn (Assert $page) => $page->where('total', 0));
    $this->get('/invoices/2')->assertInertia(fn (Assert $page) => $page->has('invoice.receipts', 3)
        ->where('invoice.receipts.2.allocations.0.position', 2)->missing('invoice.receipts.2.request_key'));
});

it('enforces access on search, terms and invoice pages and keeps historical customer details', function (): void {
    foreach (['/invoices', '/invoices/2', '/deals/2/billing'] as $url) {
        $this->getJson($url)->assertUnauthorized();
    }
    $this->actingAs($this->sam);
    $this->getJson('/deals/3/billing')->assertOk()->assertJsonPath('quote.amount_cents', 60000)->assertJsonMissingPath('quote.private_notes');
    Contact::findOrFail(2)->update(['name' => 'Eli Demo']);
    $this->get('/invoices/2')->assertInertia(fn (Assert $page) => $page->where('invoice.customer_name', 'Eli Reed'));
    Contact::whereKey(2)->update(['is_demo' => false]);
    $this->get('/invoices/2')->assertNotFound();
    $this->getJson('/deals/2/billing')->assertNotFound();
    $this->getJson('/search?q=SAMPLE-0002')->assertJsonCount(0, 'invoices');
});

it('restores the same ledger, quote references, file IDs and counters twice and rejects earlier browser commands', function (): void {
    $snapshot = static fn () => collect(['invoice_counters', 'invoices', 'invoice_dues', 'allocations', 'receipts', 'signatures', 'sample_files', 'tasks', 'lead_events'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy($table === 'invoice_counters' ? 'last_number' : 'id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    $original = $snapshot();
    $this->actingAs($this->sam);
    $record = ['quote_id' => 3, 'reference' => 'Payment first', 'amount' => '200.00', 'received_on' => '2027-01-15', 'generation' => $this->generation, 'request_key' => (string) Str::uuid()];
    $this->postJson('/deals/3/receipts', $record)->assertOk();
    $this->assertDatabaseCount('invoices', 3);
    $this->assertDatabaseCount('sample_files', 6);
    $this->actingAs(User::where('demo_account', 'alex')->sole());
    for ($index = 0; $index < 2; $index++) {
        $this->post('/setup/reset', ['confirmation' => 'RESET', 'generation' => DemoState::sole()->generation])->assertSessionHasNoErrors();
        $current = $snapshot();
        foreach ($original as $key => $rows) {
            expect($current[$key])->toBe($rows);
        }
        expect(DB::select('PRAGMA foreign_key_check'))->toBe([]);
        foreach (['action_receipts', 'email_drafts', 'demo_calls'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
    $this->get('/invoices/2/pdf?generation='.$this->generation)->assertNotFound();
    $this->actingAs($this->sam)->postJson('/deals/3/receipts', $record)->assertJsonValidationErrors('generation');
    expect(Invoice::count())->toBe(2)->and(Lead::findOrFail(3)->stage)->toBe('Pending');
});
