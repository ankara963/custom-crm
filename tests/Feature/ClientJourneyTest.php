<?php

use App\Models\Broker;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('reconciles intake, acceptance, one invoice and month-end reports across both roles', function (bool $signed): void {
    $state = DemoState::factory()->create();
    $admin = User::factory()->create(['name' => 'Alex', 'demo_account' => 'alex', 'role' => 'admin', 'active' => true]);
    $rep = User::factory()->create(['name' => 'Sam', 'demo_account' => 'sam', 'role' => 'employee', 'active' => true]);
    DB::table('invoice_counters')->insertOrIgnore(['is_demo' => true, 'last_number' => 0]);
    $getzy = Broker::factory()->create(['name' => 'Getzy']);
    $this->artisan('crm:setup-services')->assertSuccessful();
    $service = Service::where('name', 'Card stacking and business lines of credit')->sole();
    $payload = fn (array $fields) => $fields + ['generation' => $state->generation, 'request_key' => (string) Str::uuid()];
    $source = $signed ? 'direct' : 'broker';
    $this->actingAs($rep)->post('/leads', $payload([
        'name' => 'QA Morgan', 'email' => 'qa-morgan@example.test', 'phone' => '+1 202 555 0111',
        'source' => $source, 'broker_id' => $getzy->id, 'service_id' => $service->id,
        'owner_id' => $admin->id, 'creator_id' => $admin->id, 'note' => 'Initial meeting',
    ]))->assertSessionHasNoErrors();
    $lead = Lead::sole();
    $preview = $this->getJson("/leads/{$lead->id}/conversion")->assertOk()->json();
    $conversion = $payload([
        'review' => $preview['review'], 'version' => $lead->version, 'name' => 'QA project',
        'service_id' => $service->id, 'choice' => 'new',
    ]);
    $this->post("/leads/{$lead->id}/convert", $conversion)->assertSessionHasNoErrors();
    $this->post("/leads/{$lead->id}/convert", $conversion)->assertSessionHasNoErrors();
    $job = Deal::sole();
    expect($job->lead->creator_id)->toBe($rep->id)
        ->and($job->lead->owner_id)->toBe($admin->id)
        ->and($job->lead->broker_id)->toBe($signed ? null : $getzy->id)
        ->and($job->lead->source)->toBe($source)
        ->and($job->lead->note)->toBe('Initial meeting')
        ->and($job->contact->only('name', 'email', 'phone'))->toBe($lead->only('name', 'email', 'phone'))
        ->and($job->service_id)->toBe($service->id);

    $this->actingAs($admin);
    $path = "/deals/{$job->id}";
    $rows = $signed ? [['kind' => 'full', 'amount' => '1000', 'due_date' => '2027-01-22']] :
        collect(['2027-01-15', '2027-01-22', '2027-02-22', '2027-03-22'])->map(fn (string $date, int $i) => [
            'kind' => $i ? 'installment' : 'deposit', 'amount' => '250', 'due_date' => $date,
        ])->all();
    $this->post("$path/quotes", $payload([
        'deal_version' => 1, 'current_quote_id' => null, 'amount' => '1000', 'payment_type' => $signed ? 'full' : 'installments',
        'rows' => $rows, 'private_notes' => 'Keep these terms.',
    ]))->assertSessionHasNoErrors();
    expect($lead->fresh()->stage)->toBe('New lead');
    $quote = $job->quotes()->sole();
    $this->post("/quotes/{$quote->id}/give", $payload([
        'deal_version' => 2, 'current_quote_id' => null, 'revision' => 1, 'channel' => 'phone', 'occurred_at' => '2027-01-15T12:00',
    ]))->assertSessionHasNoErrors();
    expect($lead->fresh()->stage)->toBe('Pending')->and($quote->fresh()->private_notes)->toBe('Keep these terms.');
    $signature = $payload(['quote_id' => $quote->id, 'reference' => 'QA agreement', 'occurred_at' => '2027-01-15T12:00']);
    $pay = fn (string $date, string $reference) => $payload(['quote_id' => $quote->id, 'received_on' => $date, 'reference' => $reference, 'amount' => '250']);
    if (! $signed) {
        $deposit = $pay('2027-01-15', 'QA deposit');
        $this->postJson("$path/receipts", $deposit)->assertOk();
        $this->postJson("$path/receipts", $deposit)->assertOk();
        expect($lead->fresh()->stage)->toBe('Closed')->and($job->fresh()->signature)->toBeNull();
        $getzy->update(['name' => 'Archived partner', 'active' => false]);
    }
    $this->postJson("$path/signature", $signature)->assertOk();
    $this->postJson("$path/signature", $signature)->assertOk();
    $invoice = $job->fresh()->invoice;
    $this->assertDatabaseCount('invoices', 1);
    expect($lead->events()->where('type', 'closed')->count())->toBe(1)
        ->and($invoice->dues()->count())->toBe($signed ? 1 : 4);
    $report = fn (string $params) => $this->get('/reports?'.$params)->assertOk()->inertiaProps('report');
    foreach (['broker' => $signed ? 'direct' : $getzy->id, 'service' => $service->id] as $view => $group) {
        $data = $report("view=$view&metric=booked&group=$group");
        expect($data['totals'])->toMatchArray(['won' => 1, 'booked' => 100000, 'cash' => $signed ? 0 : 25000, 'outstanding' => $signed ? 100000 : 75000])
            ->and(array_column($data['detail']['records'], 'id'))->toBe([$job->id]);
    }
    if ($signed) {
        return;
    }
    $this->postJson("$path/complete", $payload(['quote_id' => $quote->id, 'confirmed' => true]))->assertOk();
    expect($report('view=entries')['totals'])->toMatchArray(['created' => 1, 'pending' => 1, 'closed' => 1, 'completed' => 1, 'entries' => 4])
        ->and($report('view=collections')['totals']['outstanding'])->toBe(75000);
    foreach (['2027-01-22', '2027-02-22', '2027-03-22'] as $index => $date) {
        config(['leviosa.now' => $date.' 12:00:00']);
        $this->postJson("$path/receipts", $pay($date, 'Installment '.($index + 1)))->assertOk();
        expect($lead->fresh()->stage)->toBe('Completed')
            ->and($report('view=broker')['totals'])->toMatchArray([
                'booked' => $index === 0 ? 100000 : 0, 'cash' => $index === 0 ? 50000 : 25000, 'outstanding' => (2 - $index) * 25000,
            ]);
    }
    expect($report('view=service&range=custom&from=2027-01-01&to=2027-01-15')['totals']['outstanding'])->toBe(75000)
        ->and($invoice->receipts()->count())->toBe(4);
})->with(['signed direct sale' => true, 'broker referral with deposit' => false]);
