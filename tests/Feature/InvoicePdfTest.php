<?php

use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\User;
use App\Support\BillingView;
use App\Support\InvoicePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->actor = User::where('demo_account', 'sam')->sole();
    $this->generation = DemoState::sole()->generation;
    $this->url = '/invoices/2/pdf?generation='.$this->generation;
});

it('08.C recomputes only customer-safe printable fields each time Eli downloads a sample invoice', function (): void {
    Process::preventStrayProcesses();
    $first = $this->actingAs($this->actor)->get($this->url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private')->assertDownload('SAMPLE-0002.pdf')->getContent();
    expect($first)->toStartWith('%PDF-')->toContain('$350.00', '$650.00', '$150.00');
    $this->postJson('/deals/2/receipts', [
        'generation' => $this->generation, 'request_key' => (string) Str::uuid(), 'quote_id' => 2,
        'amount' => '150.00', 'reference' => 'Private sample reference', 'received_on' => '2027-01-15',
    ])->assertOk();
    $pdf = $this->get($this->url)->assertOk()->getContent();
    Process::assertNothingRan();
    expect($pdf)->toEndWith("%%EOF\n")
        ->toContain('Eli Reed', 'Quick credit repair', 'SAMPLE-0002', '2027-01-02', '2027-01-10', '2027-02-10', '2027-03-10', '2027-01-15', '$1,000.00', '$500.00')
        ->not->toContain('$350.00', '$650.00', 'Private sample reference', 'Sample payment', 'Nissi', '<a ', '<script');
    preg_match('/startxref\n(\d+)\n/', $pdf, $match);
    expect(substr($pdf, (int) $match[1], 4))->toBe('xref');
    preg_match_all('/^(\d{10}) 00000 n /m', $pdf, $offsets);
    expect($offsets[1])->toHaveCount(7);
    foreach ($offsets[1] as $id => $offset) {
        expect(substr($pdf, (int) $offset))->toStartWith(($id + 1).' 0 obj');
    }
});

it('escapes customer names, preserves accents and repeats headings on long schedules', function (): void {
    $invoice = app(BillingView::class)->invoice(Invoice::findOrFail(2), true);
    $invoice['customer_name'] = 'José (QA)\\Co';
    $invoice['dues'] = array_fill(0, 60, $invoice['dues'][0]);
    $pdf = app(InvoicePdf::class)->render($invoice);
    expect($pdf)->toContain("Jos\xe9 \\(QA\\)\\\\Co", 'Page 1 of 3', 'Page 3 of 3');
    expect(substr_count($pdf, '(Payment schedule)'))->toBe(3);
    expect(substr_count($pdf, '/Subtype /Image'))->toBe(1);
    expect(substr_count($pdf, '/Logo Do'))->toBe(3);
});

it('keeps the invoice printable with a text heading if the brand asset is unavailable', function (): void {
    $invoice = app(BillingView::class)->invoice(Invoice::findOrFail(2), true);
    app()->usePublicPath(base_path('tests'));

    $pdf = app(InvoicePdf::class)->render($invoice);

    expect($pdf)->toContain('Leviosa Boost', 'Invoice SAMPLE-0002', 'Payment schedule')
        ->not->toContain('/Logo Do');
});

it('records one file history entry per successful invoice download from either entry point', function (): void {
    $this->actingAs($this->actor);
    $files = '/contacts/2/files';
    $suffix = '?generation='.$this->generation.'&deal_id=2';
    $this->head($this->url)->assertOk();
    $this->getJson($files.$suffix)->assertJsonCount(0, 'history');
    $this->get($this->url)->assertDownload('SAMPLE-0002.pdf');
    $this->getJson($files.$suffix)->assertJsonCount(1, 'history')
        ->assertJsonPath('history.0.sample_file_id', 2)->assertJsonPath('history.0.actor', 'Sam')
        ->assertJsonPath('history.0.action', 'Downloaded');
    $this->followingRedirects()->get($files.'/2/download'.$suffix)->assertDownload('SAMPLE-0002.pdf');
    $this->getJson($files.$suffix)->assertJsonCount(2, 'history')
        ->assertJsonPath('history.0.action', 'Downloaded');
});

it('does not print unauthenticated, stale, future or unavailable invoices', function (): void {
    Process::fake();
    $this->get($this->url)->assertRedirect('/login');
    $this->actingAs($this->actor)->get('/invoices/2/pdf')->assertNotFound();
    $this->get('/invoices/2/pdf?generation='.(string) Str::uuid())->assertNotFound();
    $this->get('/invoices/20000/pdf?generation='.$this->generation)->assertNotFound();
    config(['leviosa.now' => '2027-01-01 12:00:00']);
    $this->get($this->url)->assertNotFound();
    Process::assertNothingRan();
});

it('returns a retryable error on generation failure without creating duplicate invoices', function (): void {
    $this->mock(InvoicePdf::class)->shouldReceive('render')->once()->andThrow(new RuntimeException('Private detail'));
    $this->actingAs($this->actor)->get($this->url)->assertServiceUnavailable()
        ->assertHeader('Retry-After', '3')->assertSee('retry');
    $this->assertDatabaseCount('client_file_events', 0);
    $this->mock(InvoicePdf::class)->shouldReceive('render')->once()->andReturn('%PDF-1.4 truncated');
    $this->getJson($this->url)->assertServiceUnavailable();
    $this->assertDatabaseCount('client_file_events', 0);
    app()->forgetInstance(InvoicePdf::class);
    $this->get($this->url)->assertOk()->assertDownload('SAMPLE-0002.pdf');
    expect(Invoice::count())->toBe(2);
});

it('uses the same cutoff for printed and on-screen balances after backdated payments', function (): void {
    $this->actingAs($this->actor);
    foreach (['2027-01-14', '2027-01-11'] as $date) {
        $this->postJson('/deals/2/receipts', [
            'generation' => $this->generation, 'request_key' => (string) Str::uuid(), 'quote_id' => 2,
            'amount' => '150', 'reference' => "Private payment {$date}", 'received_on' => $date,
        ])->assertOk();
    }

    config(['leviosa.now' => '2027-01-12 12:00:00']);
    $this->get('/invoices/2')->assertOk()->assertInertia(fn ($page) => $page->where('invoice.paid_cents', 50000)
        ->where('invoice.balance_cents', 50000)->where('invoice.overdue_cents', 0));
    $body = $this->get($this->url)->assertOk()->getContent();
    preg_match_all('/\(([^()]*)\) Tj/', $body, $text);
    expect(implode('', $text[1]))->toContain('As of 2027-01-12', 'Paid$500.00', 'Balance$500.00', 'Overdue$0.00')
        ->not->toContain('Private payment');
});

it('links a safe failure message to a server diagnostic and keeps the ledger unchanged', function (): void {
    Log::spy();
    $this->mock(InvoicePdf::class)->shouldReceive('render')->once()->andThrow(new RuntimeException('/private/renderer Eli Reed'));
    $response = $this->actingAs($this->actor)->getJson($this->url)->assertServiceUnavailable()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Retry-After', '3')
        ->assertDontSee('Eli Reed')->assertDontSee('/private')->assertDontSee('browser');
    $reference = $response->json('reference');
    expect($reference)->toMatch('/^PDF-[A-F0-9]{12}$/');
    Log::shouldHaveReceived('error')->once()->with('Invoice PDF failed', ['reference' => $reference, 'stage' => 'pdf_render']);
    $this->assertDatabaseCount('receipts', 3);
});
