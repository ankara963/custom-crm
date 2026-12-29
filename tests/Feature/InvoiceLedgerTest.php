<?php

use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\LeadEvent;
use App\Models\User;
use App\Support\BillingFixtures;
use App\Support\InvoiceSummary;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('rebuilds only documented sales and counts each allocated receipt once on the business date', function (): void {
    $this->seed();
    BillingFixtures::import();
    expect(Invoice::count())->toBe(2);
    $invoice = Invoice::findOrFail(2);
    expect(InvoiceSummary::forInvoice($invoice, '2027-01-01'))->toBeNull();
    $first = InvoiceSummary::forInvoice($invoice, '2027-01-02');
    expect($first['paid_cents'])->toBe(25000)->and($first['balance_cents'])->toBe(75000);
    $due = InvoiceSummary::forInvoice($invoice, '2027-01-10');
    expect($due['paid_cents'])->toBe(35000)->and($due['today_cents'])->toBe(15000)->and($due['overdue_cents'])->toBe(0);
    $late = InvoiceSummary::forInvoice($invoice, '2027-01-15');
    expect($late['status'])->toBe('Part paid')->and($late['today_cents'])->toBe(0)->and($late['overdue_cents'])->toBe(15000)
        ->and($late['next_due'])->toBe(['due_date' => '2027-01-10', 'balance_cents' => 15000, 'overdue' => true]);
    expect(LeadEvent::where('type', 'closed')->count())->toBe(2);
    expect(LeadEvent::where('type', 'receipt')->count())->toBe(3);
    $maya = InvoiceSummary::forInvoice(Invoice::findOrFail(1), '2027-01-15');
    expect($maya['status'])->toBe('Paid')->and($maya['next_due'])->toBeNull();
    expect(Deal::findOrFail(1)->completed_at->toDateString())->toBe('2026-12-15');
});

it('allocates a $400 payment across two $250 dues, then counts one early payoff without reopening any obligation', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $command = ['generation' => DemoState::sole()->generation, 'quote_id' => 2, 'request_key' => (string) Str::uuid(),
        'received_on' => '2027-01-15', 'amount' => '150', 'reference' => 'Catch up January'];
    $this->postJson('/deals/2/receipts', $command)->assertOk();
    $this->postJson('/deals/2/receipts', ['request_key' => (string) Str::uuid(), 'amount' => '400', 'reference' => 'Early payment'] + $command)->assertOk();
    $invoice = Invoice::findOrFail(2);
    $before = InvoiceSummary::forInvoice($invoice, '2027-01-14');
    expect($before['paid_cents'])->toBe(35000)->and($before['balance_cents'])->toBe(65000)
        ->and($before['receipts'])->toHaveCount(2);
    $today = InvoiceSummary::forInvoice($invoice, '2027-01-15');
    expect($today['paid_cents'])->toBe(90000)->and($today['receipts'])->toHaveCount(4)
        ->and($today['receipts'][3]['allocations'])->toBe([
            ['position' => 3, 'amount_cents' => 25000],
            ['position' => 4, 'amount_cents' => 15000],
        ])->and($today['next_due'])->toBe(['due_date' => '2027-03-10', 'balance_cents' => 10000, 'overdue' => false]);
    $this->postJson('/deals/2/receipts', ['request_key' => (string) Str::uuid(), 'amount' => '101', 'received_on' => '2027-01-13'] + $command)
        ->assertJsonValidationErrors('amount');
    $this->postJson('/deals/2/receipts', ['request_key' => (string) Str::uuid(), 'amount' => '100'] + $command)->assertOk();
    expect(InvoiceSummary::forInvoice($invoice->fresh(), '2027-01-15'))->toMatchArray([
        'paid_cents' => 100000, 'balance_cents' => 0, 'next_due' => null, 'status' => 'Paid', 'overdue_cents' => 0,
    ]);
});

it('rejects cross-invoice allocation links, zero cents and receipt edits at the storage boundary', function (): void {
    $this->seed();
    $bad = ['invoice_id' => 2, 'receipt_id' => 2, 'due_id' => 1001, 'amount_cents' => 1, 'is_demo' => true];
    expect(fn () => DB::table('allocations')->insert($bad))->toThrow(QueryException::class);
    expect(fn () => DB::table('allocations')->insert(['amount_cents' => 0, 'due_id' => 2003] + $bad))->toThrow(QueryException::class);
    expect(fn () => DB::table('receipts')->where('id', 1)->update(['amount_cents' => 100]))->toThrow(QueryException::class);
    $this->assertDatabaseCount('allocations', 3);
});

it('refuses a partial ledger after a simulated lost allocation', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    DB::table('allocations')->where('receipt_id', 3)->delete();
    $this->postJson('/deals/2/receipts', [
        'generation' => DemoState::sole()->generation, 'quote_id' => 2, 'request_key' => (string) Str::uuid(),
        'received_on' => '2027-01-15', 'amount' => '150', 'reference' => 'Fictional',
    ])->assertUnprocessable()->assertJsonValidationErrors('save');
    $this->assertDatabaseCount('receipts', 3);
});

it('leaves unexplained historical closures flagged without inventing any money or signature', function (): void {
    $this->seed();
    $deal = Deal::findOrFail(3);
    $deal->lead->update(['stage' => 'Closed']);
    BillingFixtures::import();
    expect($deal->refresh()->billing_gap)->toContain('Historical')
        ->and($deal->invoice)->toBeNull()->and($deal->signature)->toBeNull()
        ->and($deal->accepted_total_cents)->toBeNull();
    $this->actingAs(User::findOrFail(2));
    $this->postJson('/deals/3/receipts', [
        'quote_id' => 3, 'generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid(),
        'amount' => '15', 'received_on' => '2027-01-15', 'reference' => 'Fictional',
    ])->assertJsonValidationErrors('stage');
});

it('resets two worked ledgers to identical ordered evidence, stable numbers and stable due IDs', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $snapshot = static fn () => collect(['invoices', 'invoice_dues', 'receipts', 'signatures', 'allocations', 'deals', 'lead_events'])
        ->map(fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all())->all();
    $before = $snapshot();
    for ($i = 0; $i < 2; $i++) {
        $data = ['quote_id' => 3, 'generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid(),
            'amount' => '45', 'received_on' => '2027-01-15', 'reference' => 'Fictional'];
        $this->postJson('/deals/3/receipts', $data)->assertOk();
        expect(Deal::findOrFail(3)->invoice->number)->toBe('SAMPLE-0003');
        $this->artisan('demo:reset --target=leviosa-demo')->assertSuccessful();
        expect($snapshot())->toBe($before);
        $this->postJson('/deals/3/receipts', $data)->assertJsonValidationErrors('generation');
    }
});

it('reconciles each cutoff and stored split by receipt date regardless of submission order', function (array $dates, int $audits): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $command = ['generation' => DemoState::sole()->generation, 'quote_id' => 2, 'amount' => '150'];

    foreach ($dates as $date) {
        $this->postJson('/deals/2/receipts', $command + [
            'request_key' => (string) Str::uuid(), 'received_on' => $date, 'reference' => "Payment {$date}",
        ])->assertOk();
    }

    $invoice = Invoice::findOrFail(2);
    expect(InvoiceSummary::forInvoice($invoice, '2027-01-01'))->toBeNull();
    expect(InvoiceSummary::forInvoice($invoice, '2027-01-10'))->toMatchArray([
        'paid_cents' => 35000, 'balance_cents' => 65000, 'today_cents' => 15000, 'overdue_cents' => 0,
    ]);
    $early = InvoiceSummary::forInvoice($invoice, '2027-01-12');
    expect($early)->toMatchArray(['paid_cents' => 50000, 'balance_cents' => 50000, 'overdue_cents' => 0])
        ->and($early['receipts'])->toHaveCount(3)
        ->and($early['receipts'][2]['allocations'])->toBe([['position' => 2, 'amount_cents' => 15000]])
        ->and($early['next_due'])->toBe(['due_date' => '2027-02-10', 'balance_cents' => 25000, 'overdue' => false]);
    $current = InvoiceSummary::forInvoice($invoice, '2027-01-15');
    expect($current)->toMatchArray(['paid_cents' => 65000, 'balance_cents' => 35000, 'overdue_cents' => 0])
        ->and($current['receipts'][3]['allocations'])->toBe([['position' => 3, 'amount_cents' => 15000]]);
    $this->assertDatabaseHas('allocations', ['receipt_id' => $current['receipts'][2]['id'], 'due_id' => 2002, 'amount_cents' => 15000]);
    $this->assertDatabaseHas('allocations', ['receipt_id' => $current['receipts'][3]['id'], 'due_id' => 2003, 'amount_cents' => 15000]);
    expect(LeadEvent::where('type', 'payment_reallocated')->count())->toBe($audits);
    $this->postJson('/deals/2/receipts', [
        'request_key' => (string) Str::uuid(), 'received_on' => '2027-01-11', 'reference' => 'Excess', 'amount' => '350.01',
    ] + $command)->assertJsonValidationErrors(['amount' => 'The maximum payment is $350.00.']);
    $this->actingAs(User::findOrFail(1));
    $report = $this->get('/reports?view=collections&range=custom&from=2027-01-01&to=2027-01-12&metric=outstanding')->assertOk()->inertiaProps('report');
    expect($report['totals'])->toMatchArray(['cash' => 50000, 'outstanding' => 50000, 'overdue' => 0, 'receipts' => 3]);
    expect($report['detail']['records'])->toHaveCount(1)
        ->and($report['detail']['records'][0])->toMatchArray(['invoice_id' => 2, 'value' => 50000]);
})->with([
    'late payment entered first' => [['2027-01-14', '2027-01-11'], 1],
    'payments entered chronologically' => [['2027-01-11', '2027-01-14'], 0],
])->group('reports');

it('flags legacy splits and requires review before a single audited repair without altering receipts', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(1));
    $receipt = DB::table('receipts')->where('id', 3)->first();
    DB::table('allocations')->where('receipt_id', 3)->delete();
    DB::table('allocations')->insert(['receipt_id' => 3, 'invoice_id' => 2, 'due_id' => 2003, 'amount_cents' => 10000, 'is_demo' => true]);
    $report = $this->get('/reports?view=collections')->assertOk()->inertiaProps('report');
    expect($report['totals']['overdue'])->toBe(15000);
    expect($report['allocation_review'])->toBeTrue();
    $invoice = $this->get('/invoices/2')->assertOk()->inertiaProps('invoice');
    expect($invoice)->toMatchArray(['allocation_review' => true, 'overdue_cents' => 15000]);
    $this->postJson('/deals/2/receipts', [
        'generation' => DemoState::sole()->generation, 'quote_id' => 2, 'request_key' => (string) Str::uuid(),
        'received_on' => '2027-01-15', 'reference' => 'Not yet', 'amount' => '50',
    ])->assertUnprocessable()->assertJsonValidationErrors('save');
    $this->artisan('invoices:reconcile')->expectsOutputToContain('Dry run')
        ->expectsOutputToContain('SAMPLE-0002 · receipt #3 · Row 3 $100.00 → Row 2 $100.00')->assertSuccessful();
    $this->artisan('invoices:reconcile --apply')->assertFailed();
    $this->artisan('invoices:reconcile --invoice=2 --actor=2 --apply')->assertFailed();
    $this->artisan('invoices:reconcile --invoice=2 --actor=1 --apply')
        ->expectsConfirmation('Apply these changes to SAMPLE-0002?', 'no')->assertSuccessful();
    $this->assertDatabaseHas('allocations', ['receipt_id' => 3, 'due_id' => 2003]);
    $this->assertDatabaseMissing('lead_events', ['type' => 'payment_reallocated']);

    $this->artisan('invoices:reconcile --invoice=2 --actor=1 --apply')
        ->expectsConfirmation('Apply these changes to SAMPLE-0002?', 'yes')->assertSuccessful();

    $this->assertDatabaseHas('receipts', (array) $receipt);
    $this->assertDatabaseCount('receipts', 3);
    $this->assertDatabaseHas('allocations', ['receipt_id' => 3, 'due_id' => 2002, 'amount_cents' => 10000]);
    $event = LeadEvent::where('type', 'payment_reallocated')->sole();
    expect($event->actor_id)->toBe(1)->and($event->source_id)->toBe(3)
        ->and($event->changes['Payment split'])->toBe(['old' => 'Row 3 $100.00', 'new' => 'Row 2 $100.00']);
    expect($this->get('/reports?view=collections')->assertOk()->inertiaProps('report.allocation_review'))->toBeFalse();
    $this->artisan('invoices:reconcile')->expectsOutputToContain('No differences')->assertSuccessful();
})->group('reports');

it('moves a split across installments in stable receipt order and rolls the whole change back on a failed reallocation', function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $url = '/deals/2/receipts';
    $command = ['generation' => DemoState::sole()->generation, 'quote_id' => 2, 'received_on' => '2027-01-15'];
    $first = $this->postJson($url, $command + ['request_key' => (string) Str::uuid(), 'amount' => '175', 'reference' => 'First'])
        ->assertOk()->json('receipt_id');
    $second = $this->postJson($url, $command + ['request_key' => (string) Str::uuid(), 'amount' => '100', 'reference' => 'Second'])
        ->assertOk()->json('receipt_id');
    $backdated = ['received_on' => '2027-01-14', 'request_key' => (string) Str::uuid(), 'amount' => '175', 'reference' => 'Earlier'] + $command;
    DB::statement("CREATE TRIGGER fail_split BEFORE INSERT ON allocations WHEN NEW.due_id=2004 BEGIN SELECT RAISE(ABORT,'sample'); END");

    $this->postJson($url, $backdated)->assertUnprocessable()->assertJsonValidationErrors('save');

    $this->assertDatabaseMissing('receipts', ['reference' => 'Earlier']);
    $this->assertDatabaseMissing('lead_events', ['type' => 'payment_reallocated']);
    $this->assertDatabaseHas('allocations', ['receipt_id' => $first, 'due_id' => 2002, 'amount_cents' => 15000]);
    $this->assertDatabaseHas('allocations', ['receipt_id' => $first, 'due_id' => 2003, 'amount_cents' => 2500]);
    DB::statement('DROP TRIGGER fail_split');
    $this->postJson($url, $backdated)->assertOk();
    $this->assertDatabaseHas('allocations', ['receipt_id' => $first, 'due_id' => 2003, 'amount_cents' => 17500]);
    $this->assertDatabaseHas('allocations', ['receipt_id' => $second, 'due_id' => 2003, 'amount_cents' => 5000]);
    $this->assertDatabaseHas('allocations', ['receipt_id' => $second, 'due_id' => 2004, 'amount_cents' => 5000]);
    expect(LeadEvent::where('type', 'payment_reallocated')->count())->toBe(2);
});
