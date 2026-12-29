<?php

use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\LeadEvent;
use App\Models\Quote;
use App\Models\Signature;
use App\Models\User;
use App\Support\InvoiceSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function billingCommand(int $quoteId = 3): array
{
    return ['generation' => DemoState::sole()->generation, 'quote_id' => $quoteId, 'request_key' => (string) Str::uuid()];
}

/** Rehearse a new $1,000 version on an independent Pending demo job. */
function pendingTerms(): Quote
{
    $deal = Deal::findOrFail(3);
    $version = Quote::factory()->for($deal)->create([
        'version' => 2, 'status' => 'given', 'given_at' => '2027-01-15 16:00:00', 'given_by' => 2,
        'amount_cents' => 100000, 'payment_type' => 'installments',
    ]);
    foreach (['2027-01-15', '2027-02-15', '2027-03-15', '2027-04-15'] as $i => $date) {
        $version->rows()->create(['position' => $i + 1, 'kind' => $i ? 'installment' : 'deposit', 'amount_cents' => 25000, 'due_date' => $date]);
    }
    $deal->update(['current_quote_id' => $version->id]);

    return $version;
}

it('S05 shows the same deposit and installment labels in the quote and invoice without changing ledger positions', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $quote = pendingTerms();
    $terms = ['Deposit', 'Installment 1', 'Installment 2', 'Installment 3'];
    $this->get('/quotes/'.$quote->id.'/preview')->assertOk()->assertSeeInOrder($terms)->assertDontSee('Installment 4');

    $payment = ['received_on' => '2027-01-15', 'reference' => 'Deposit'];
    $this->postJson('/deals/3/receipts', billingCommand($quote->id) + $payment + ['amount' => '1000.01'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->assertDatabaseMissing('invoices', ['deal_id' => 3]);
    $id = $this->postJson('/deals/3/receipts', billingCommand($quote->id) + $payment + ['amount' => '250'])
        ->assertOk()->json('invoice_id');
    $invoice = $this->get('/invoices/'.$id)->assertOk()->inertiaProps('invoice');
    expect(array_column($invoice['dues'], 'position'))->toBe([1, 2, 3, 4])
        ->and($invoice['receipts'][0]['allocations'])->toBe([['position' => 1, 'amount_cents' => 25000]])
        ->and($invoice['next_due'])->toBe(['due_date' => '2027-02-15', 'balance_cents' => 25000, 'overdue' => false]);
    $this->get('/invoices/'.$id.'/pdf?generation='.DemoState::sole()->generation)->assertOk()
        ->assertSeeInOrder($terms)->assertDontSee('Installment 4');
});

it('08.A books a signature once before payments and rejects conflicting evidence without losing the original', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $quote = pendingTerms();
    $signature = billingCommand($quote->id) + ['occurred_at' => '2027-01-15T11:05', 'reference' => 'Fictional agreement',
        'actor_id' => 1, 'amount_cents' => 1, 'stage' => 'Completed'];
    $endpoint = '/deals/3/signature';
    $result = $this->postJson($endpoint, $signature)->assertOk()->json();
    $invoice = Invoice::findOrFail($result['invoice_id']);
    $deal = $invoice->deal;
    expect($invoice->number)->toBe('SAMPLE-0003')->and($invoice->total_cents)->toBe(100000)
        ->and($invoice->quote_id)->toBe($quote->id)->and($invoice->quote_version)->toBe(2)
        ->and($invoice->dues->pluck('kind')->all())->toBe(['deposit', 'installment', 'installment', 'installment']);
    expect($deal->lead->stage)->toBe('Closed')->and($deal->closed_by)->toBe(2)
        ->and($deal->accepted_source)->toBe('direct')->and($deal->close_cause)->toBe('signature')
        ->and($deal->closed_at->toDateTimeString())->toBe('2027-01-15 16:05:00');
    expect(InvoiceSummary::forInvoice($invoice, '2027-01-15'))->toMatchArray(['paid_cents' => 0, 'balance_cents' => 100000, 'status' => 'Unpaid']);
    $this->postJson($endpoint, $signature)->assertExactJson($result);
    $this->postJson($endpoint, billingCommand($quote->id) + $signature)->assertExactJson($result);
    $this->postJson($endpoint, ['reference' => 'Conflicting'] + billingCommand($quote->id) + $signature)->assertJsonValidationErrors('reference');
    expect(Signature::findOrFail($result['signature_id'])->reference)->toBe('Fictional agreement');
    $this->postJson('/deals/3/receipts', billingCommand($quote->id) + ['amount' => '250', 'received_on' => '2027-01-15', 'reference' => 'Example'])->assertOk()->assertJsonPath('invoice_id', $invoice->id);
    expect(InvoiceSummary::forInvoice($invoice->fresh(), '2027-01-15'))->toMatchArray(['paid_cents' => 25000, 'balance_cents' => 75000]);
    expect(Invoice::where('deal_id', 3)->count())->toBe(1);
    expect(LeadEvent::where('lead_id', 3)->where('type', 'closed')->count())->toBe(1);
    expect(LeadEvent::where('lead_id', 3)->where('type', 'signature')->count())->toBe(1);
});

it('08.B recovers a lost payment response, normalizes equivalent amounts and attaches a later signature', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $quote = pendingTerms();
    $payment = billingCommand($quote->id) + ['amount' => '250', 'received_on' => '2027-01-15', 'reference' => 'Sample deposit'];
    $endpoint = '/deals/3/receipts';
    $result = $this->postJson($endpoint, $payment)->assertOk()->json();
    $this->postJson($endpoint, ['amount' => '250.00'] + $payment)->assertExactJson($result);
    $this->postJson($endpoint, ['amount' => '250.01'] + $payment)->assertJsonValidationErrors('request_key');
    $invoice = Invoice::findOrFail($result['invoice_id']);
    expect(InvoiceSummary::forInvoice($invoice, '2027-01-15'))->toMatchArray(['balance_cents' => 75000, 'status' => 'Part paid']);
    $closed = $invoice->deal->closed_at;
    expect($closed->gte($quote->given_at))->toBeTrue();
    $this->actingAs(User::findOrFail(1));
    $this->postJson('/deals/3/signature', billingCommand($quote->id) + ['occurred_at' => '2027-01-15T12:00', 'reference' => 'Signed'])
        ->assertOk()->assertJsonPath('invoice_id', $invoice->id);
    expect($invoice->receipts()->count())->toBe(1);
    expect($invoice->deal->refresh()->close_cause)->toBe('receipt')
        ->and($invoice->deal->closed_at->equalTo($closed))->toBeTrue()
        ->and($invoice->deal->signature->actor_id)->toBe(1);
    expect(Invoice::where('deal_id', 3)->count())->toBe(1);
    expect(LeadEvent::where('lead_id', 3)->where('type', 'closed')->count())->toBe(1);
});

it('08.C and 09.A reconcile Eli, keep open callbacks on completion and take another payment later', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $payment = billingCommand(2) + ['amount' => '150.00', 'received_on' => '2027-01-15', 'reference' => 'Sample catch-up'];
    $this->from('/deals/2')->post('/deals/2/receipts', $payment)->assertRedirect('/deals/2')->assertSessionHas('invoice_id', 2);
    $deal = Deal::findOrFail(2);
    $summary = InvoiceSummary::forInvoice($deal->invoice, '2027-01-15');
    expect($summary)->toMatchArray(['paid_cents' => 50000, 'balance_cents' => 50000, 'overdue_cents' => 0, 'today_cents' => 0]);
    expect($summary['next_due'])->toBe(['due_date' => '2027-02-10', 'balance_cents' => 25000, 'overdue' => false]);
    $this->postJson('/deals/2/receipts', ['amount' => '501'] + billingCommand(2) + $payment)
        ->assertUnprocessable()->assertJsonValidationErrors(['amount' => 'The maximum payment is $500.00.']);
    $done = billingCommand(2) + ['confirmed' => true, 'note' => 'Fictional work finished', 'callback' => true, 'assignee_id' => 2, 'due_at' => '2027-01-18T11:00'];
    $result = $this->postJson('/deals/2/complete', $done)->assertOk()->json();
    $this->postJson('/deals/2/complete', $done)->assertExactJson($result);
    expect($deal->refresh()->lead->stage)->toBe('Completed')->and($deal->completed_by)->toBe(2)
        ->and($deal->completion_note)->toBe('Fictional work finished')->and($deal->lead->nextTask->id)->toBe($result['task_id']);
    expect($this->get('/calls?view=followups&staff=2&due=future')->assertOk()->inertiaProps('rows.0.lead.id'))->toBe(2);
    expect(InvoiceSummary::forInvoice($deal->invoice, '2027-01-15')['balance_cents'])->toBe(50000);
    $this->postJson('/deals/2/receipts', ['amount' => '500'] + billingCommand(2) + $payment)->assertOk();
    expect(InvoiceSummary::forInvoice($deal->invoice->fresh(), '2027-01-15'))->toMatchArray(['balance_cents' => 0, 'status' => 'Paid', 'next_due' => null]);
    expect($deal->refresh()->lead->stage)->toBe('Completed')->and($deal->closed_at->toDateString())->toBe('2027-01-02');
    expect(LeadEvent::where('lead_id', 2)->where('type', 'closed')->count())->toBe(1);
    expect(LeadEvent::where('lead_id', 2)->where('type', 'completed')->count())->toBe(1);
});

it('rolls back a failed first payment and allows the exact same request again', function (string $trigger): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $fields = billingCommand() + ['received_on' => '2027-01-12', 'reference' => 'Example', 'amount' => '100.25'];
    DB::statement('CREATE TRIGGER fail_billing '.$trigger." BEGIN SELECT RAISE(ABORT,'rehearsal'); END");
    $this->postJson('/deals/3/receipts', $fields)->assertUnprocessable()->assertJsonValidationErrors('save');
    $this->assertDatabaseMissing('action_receipts', ['request_key' => $fields['request_key']]);
    $this->assertDatabaseMissing('lead_events', ['action_id' => $fields['request_key']]);
    $this->assertDatabaseCount('invoices', 2);
    $this->assertDatabaseCount('invoice_dues', 5);
    $this->assertDatabaseCount('receipts', 3);
    $this->assertDatabaseCount('allocations', 3);
    $this->assertDatabaseMissing('sample_files', ['deal_id' => 3, 'source' => 'generated']);
    expect(Deal::findOrFail(3)->accepted_quote_id)->toBeNull();
    DB::statement('DROP TRIGGER fail_billing');
    $this->postJson('/deals/3/receipts', $fields)->assertOk();
    $invoice = Deal::findOrFail(3)->invoice;
    expect($invoice->number)->toBe('SAMPLE-0003')->and($invoice->deal->closed_at->equalTo($invoice->quote->given_at))->toBeTrue();
    expect($invoice->receipts->sole()->amount_cents)->toBe(10025);
})->with(['after issuing' => 'BEFORE INSERT ON invoice_dues', 'after allocating' => "BEFORE INSERT ON lead_events WHEN NEW.type='receipt'"]);

it('09.C blocks premature or unconfirmed completion and rolls back on a failed callback', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $this->postJson('/deals/3/complete', billingCommand() + ['confirmed' => true])->assertJsonValidationErrors('stage');
    $this->postJson('/deals/2/complete', billingCommand(2))->assertJsonValidationErrors('confirmed');
    $command = billingCommand(2) + ['confirmed' => true, 'callback' => true, 'assignee_id' => 2, 'due_at' => '2027-01-16T10:00'];
    $this->postJson('/deals/2/complete', ['due_at' => '2027-01-15T11:59'] + $command)->assertJsonValidationErrors('due_at');
    $this->postJson('/deals/2/complete', ['assignee_id' => 982] + $command)->assertJsonValidationErrors('assignee_id');
    DB::statement("CREATE TRIGGER fail_task BEFORE INSERT ON tasks BEGIN SELECT RAISE(ABORT,'rehearsal'); END");
    $this->postJson('/deals/2/complete', $command)->assertUnprocessable()->assertJsonValidationErrors('save');
    $this->assertDatabaseMissing('action_receipts', ['request_key' => $command['request_key']]);
    $this->assertDatabaseMissing('lead_events', ['action_id' => $command['request_key']]);
    $deal = Deal::findOrFail(2);
    expect($deal->lead->stage)->toBe('Closed')->and($deal->completed_at)->toBeNull();
    DB::statement('DROP TRIGGER fail_task');
    $this->postJson('/deals/2/complete', $command)->assertOk();
    expect($deal->lead->tasks()->count())->toBe(1);
});

it('protects billing actions against unsigned requests, inaccessible jobs, stale generations and stale quote IDs', function (): void {
    $this->seed();
    $url = '/deals/3/signature';
    $fields = billingCommand() + ['occurred_at' => '2027-01-15T12:00', 'reference' => 'Record'];
    $this->postJson($url, $fields)->assertUnauthorized();
    $this->actingAs(User::findOrFail(2));
    $this->postJson('/deals/999/signature', $fields)->assertNotFound();
    $this->postJson($url, ['generation' => (string) Str::uuid()] + $fields)->assertJsonValidationErrors('generation');
    $this->postJson($url, ['quote_id' => 1] + $fields)->assertJsonValidationErrors('quote_id');
    $quote = pendingTerms();
    $this->postJson($url, $fields)->assertJsonValidationErrors('quote_id');
    $quote->rows()->first()->update(['amount_cents' => 24999]);
    $this->postJson($url, ['quote_id' => $quote->id] + $fields)->assertJsonValidationErrors('rows');
    $deal = $quote->deal;
    $deal->lead->update(['parked_at' => '2027-01-15 12:00']);
    $this->postJson($url, ['quote_id' => $quote->id] + $fields)->assertJsonValidationErrors('stage');
    DB::table('contacts')->where('id', 3)->update(['is_demo' => false]);
    $this->postJson($url, $fields)->assertForbidden();
    expect($deal->refresh()->closed_at)->toBeNull()->and(Invoice::count())->toBe(2);
});

it('preserves accepted attribution and blocks new or existing revisions after a quote closes', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $deal = Deal::findOrFail(3);
    $deal->lead->update(['source' => 'broker', 'broker_id' => 1]);
    $draft = Quote::factory()->for($deal)->create(['version' => 2]);
    $this->postJson('/deals/3/signature', billingCommand() + ['occurred_at' => '2027-01-12T10:00', 'reference' => 'Signed'])->assertOk();
    $deal->refresh();
    $deal->service->update(['name' => 'Adjusted service name']);
    $deal->lead->broker->update(['name' => 'Adjusted broker']);
    $deal->contact->update(['name' => 'Updated contact']);
    expect($deal->refresh()->accepted_source)->toBe('broker')->and($deal->accepted_broker_id)->toBe(1)
        ->and($deal->accepted_broker_name)->toBe('Getzy')->and($deal->accepted_service_name)->toBe('Maxed-out credit card relief');
    expect($deal->invoice->customer_name)->toBe('Jo Park')->and($deal->invoice->service_name)->toBe('Maxed-out credit card relief');
    $data = ['generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid(), 'deal_version' => $deal->version, 'current_quote_id' => 3,
        'amount' => '100', 'payment_type' => 'full', 'rows' => [['kind' => 'full', 'amount' => '100', 'due_date' => '2027-01-25']]];
    $this->postJson('/deals/3/quotes', $data)->assertJsonValidationErrors('stage');
    $this->patchJson('/quotes/'.$draft->id, ['revision' => 1] + $data)->assertJsonValidationErrors('stage');
    $this->postJson('/quotes/'.$draft->id.'/give', ['revision' => 1, 'generation' => $data['generation'], 'request_key' => $data['request_key'],
        'deal_version' => $deal->version, 'current_quote_id' => 3, 'channel' => 'phone', 'occurred_at' => '2027-01-15T12:00'])->assertJsonValidationErrors('stage');
    expect($deal->refresh()->accepted_quote_id)->toBe(3)->and($draft->refresh()->status)->toBe('draft');
});

it('rejects attempts before the quote or issue day, nonexistent dates, future payments and invalid dollar amounts', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $command = billingCommand() + ['reference' => 'Example', 'amount' => '1.00', 'received_on' => '2027-01-15'];
    foreach (['', null, 0, 1.2, '0.00', '+1', '-1', '0.123', '1e2', '1,000', '77xx', '1000000000', '9999999999999999.99'] as $amount) {
        $this->postJson('/deals/3/receipts', ['amount' => $amount] + $command)->assertJsonValidationErrors('amount');
    }
    foreach (['2027-01-11', '2027-01-16', '2027-02-29', '2027-01-00'] as $date) {
        $this->postJson('/deals/3/receipts', ['received_on' => $date] + $command)->assertJsonValidationErrors('received_on');
    }
    foreach (['2027-01-12T09:59', '2027-01-15T12:01', '2026-02-29T10:10'] as $date) {
        $this->postJson('/deals/3/signature', ['occurred_at' => $date] + $command)->assertJsonValidationErrors('occurred_at');
    }
    $this->postJson('/deals/2/receipts', ['quote_id' => 2, 'received_on' => '2027-01-01'] + $command)->assertJsonValidationErrors('received_on');
    $this->assertDatabaseCount('invoices', 2);
    $this->assertDatabaseCount('receipts', 3);
});

it('keeps Unknown distinct and preserves callbacks, the close date and the completed stage after later evidence', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $deal = Deal::findOrFail(3);
    $deal->lead->update(['source' => 'unknown']);
    $this->postJson('/deals/3/receipts', billingCommand() + ['amount' => '600', 'received_on' => '2027-01-12', 'reference' => 'Example'])->assertOk();
    $this->postJson('/deals/3/complete', billingCommand() + ['confirmed' => true])->assertOk();
    $this->postJson('/deals/3/signature', billingCommand() + ['occurred_at' => '2027-01-15T12:00', 'reference' => 'Signature'])->assertOk();
    expect($deal->refresh()->accepted_source)->toBe('unknown')->and($deal->accepted_broker_id)->toBeNull()
        ->and($deal->lead->stage)->toBe('Completed')->and($deal->closed_at->toDateString())->toBe('2027-01-12')
        ->and($deal->lead->nextTask->id)->toBe(1);
});

it('requires an assignee and future time whenever completion includes a callback', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $fields = billingCommand(2) + ['confirmed' => true];
    foreach ([true, 1, '1'] as $selected) {
        $this->postJson('/deals/2/complete', ['callback' => $selected] + $fields)
            ->assertJsonValidationErrors(['assignee_id', 'due_at']);
    }
    expect(Deal::findOrFail(2)->lead->stage)->toBe('Closed');
});

it('returns 422 with matching payment details on a fresh key while a same-key retry returns the first receipt', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $payment = billingCommand(2) + ['received_on' => '2027-01-15', 'reference' => 'REF-1001', 'amount' => '50'];
    $original = $this->postJson('/deals/2/receipts', $payment)->assertOk()->json();
    $this->postJson('/deals/2/receipts', $payment)->assertExactJson($original);
    $this->actingAs(User::findOrFail(1));
    $fresh = billingCommand(2) + ['amount' => '50.00', 'reference' => '  ref-1001  '] + $payment;

    $this->postJson('/deals/2/receipts', $fresh)->assertUnprocessable()
        ->assertJsonValidationErrors(['duplicate_receipt' => 'Receipt #'.$original['receipt_id'].' on SAMPLE-0002 already records $50.00 received on 2027-01-15 with reference REF-1001. Recorded by Sam.']);

    $this->assertDatabaseMissing('action_receipts', ['request_key' => $fresh['request_key']]);
    $this->assertDatabaseCount('receipts', 4);
    $this->assertDatabaseCount('allocations', 4);
    expect(LeadEvent::where('type', 'receipt')->count())->toBe(4);
    $report = $this->get('/reports?view=collections')->assertOk()->inertiaProps('report');
    expect($report['totals'])->toMatchArray(['receipts' => 3, 'cash' => 40000, 'outstanding' => 60000]);
})->group('reports');

it('collapses whitespace for duplicate review but keeps other invoices, dates, amounts and references distinct', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $payment = ['received_on' => '2027-01-15', 'reference' => 'Bank  transfer ABC', 'amount' => '50'];
    $endpoint = '/deals/2/receipts';
    $this->postJson($endpoint, billingCommand(2) + $payment)->assertOk();
    $this->postJson($endpoint, billingCommand(2) + ['reference' => "Bank\ttransfer ABC"] + $payment)
        ->assertUnprocessable()->assertJsonValidationErrors('duplicate_receipt');
    $this->postJson($endpoint, billingCommand(2) + ['reference' => 'Bank transfer XYZ'] + $payment)->assertOk();
    $this->postJson($endpoint, billingCommand(2) + ['amount' => '50.01'] + $payment)->assertOk();
    $this->postJson($endpoint, billingCommand(2) + ['received_on' => '2027-01-14'] + $payment)->assertOk();
    $this->postJson('/deals/3/receipts', billingCommand() + $payment)->assertOk();

    expect(Invoice::findOrFail(2)->receipts()->sum('amount_cents'))->toBe(55001);
    expect(Invoice::findOrFail(3)->receipts()->sum('amount_cents'))->toBe(5000);
});
