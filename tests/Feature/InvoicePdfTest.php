<?php

use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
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
    $printInputs = [];
    Process::fake(function (PendingProcess $process) use (&$printInputs) {
        $printInputs[] = $process->input;

        return Process::result('%PDF-1.4');
    });
    $this->actingAs($this->actor)->get($this->url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private')->assertDownload('SAMPLE-0002.pdf');
    $this->postJson('/deals/2/receipts', [
        'generation' => $this->generation, 'request_key' => (string) Str::uuid(), 'quote_id' => 2,
        'amount' => '150.00', 'reference' => 'Private sample reference', 'received_on' => '2027-01-15',
    ])->assertOk();
    $this->get($this->url)->assertOk();
    expect($printInputs)->toHaveCount(2);
    expect($printInputs[0])->toContain('$350.00', '$650.00', '$150.00');
    expect($printInputs[1])->toContain('Eli Reed', 'Quick credit repair', 'SAMPLE-0002', '2027-01-02', '2027-01-10', '2027-02-10', '2027-03-10', '2027-01-15', '$1,000.00')
        ->not->toContain('$350.00', '$650.00', 'Private sample reference', 'Sample payment', 'Nissi', '<a ', '<script');
    $body = preg_replace('/\s+/', ' ', strip_tags($printInputs[1]));
    expect($body)->toContain('Paid$500.00', 'Balance$500.00', 'Overdue$0.00');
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

it('returns a retryable error on browser failure without creating duplicate invoices', function (): void {
    Process::fake(['*' => Process::sequence([Process::result(exitCode: 1), Process::result('%PDF-1.4')])]);
    $this->actingAs($this->actor)->get($this->url)->assertServiceUnavailable()
        ->assertHeader('Retry-After', '3')->assertSee('retry');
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
    $body = '';
    Process::fake(function (PendingProcess $process) use (&$body) {
        $body = preg_replace('/\s+/', ' ', strip_tags($process->input));

        return Process::result('%PDF-1.4');
    });
    $this->get($this->url)->assertOk();
    expect($body)->toContain('As of 2027-01-12', 'Paid$500.00', 'Balance$500.00', 'Overdue$0.00')
        ->not->toContain('Private payment');
});
