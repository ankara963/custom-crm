<?php

use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\QuoteWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['leviosa.now' => '2027-01-15 12:00:00', 'leviosa.timezone' => 'America/New_York']);
    $this->seed();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->lead = Lead::where('key', 'demo-rae')->sole();
    $now = app(BusinessClock::class)->now()->utc();
    $this->lead->update(['converted_at' => $now]);
    $this->deal = Deal::create([
        'name' => 'Rae · Example job', 'lead_id' => $this->lead->id, 'contact_id' => $this->lead->contact_id,
        'service_id' => $this->lead->service_id, 'converted_by' => $this->sam->id, 'converted_at' => $now,
    ]);
    $this->endpoint = "/deals/{$this->deal->id}/quotes";
    $this->identity = ['generation' => DemoState::sole()->generation, 'deal_version' => 1, 'current_quote_id' => null];
    $this->draft = $this->identity + [
        'amount' => '1000.00', 'payment_type' => 'installments', 'request_key' => (string) Str::uuid(),
        'private_notes' => 'Internal cost check',
        'rows' => [
            ['kind' => 'deposit', 'amount' => '250', 'due_date' => '2027-01-22'],
            ['kind' => 'installment', 'amount' => '250.00', 'due_date' => '2027-02-22'],
            ['kind' => 'installment', 'amount' => '250.00', 'due_date' => '2027-03-22'],
            ['kind' => 'installment', 'amount' => '250', 'due_date' => '2027-04-22'],
        ],
    ];
    $this->give = ['deal_version' => 2, 'revision' => 1, 'request_key' => (string) Str::uuid(), 'channel' => 'phone', 'occurred_at' => '2027-01-15T12:00'] + $this->identity;
});

it('validates dollars and schedule order on save without retaining invalid drafts', function () {
    $this->actingAs($this->sam);
    foreach (['0', '-100', '+4', '1.333', '1e3', '1,000.00', '1000.', 1000.0] as $invalid) {
        $this->post($this->endpoint, ['amount' => $invalid] + $this->draft)->assertSessionHasErrors('amount');
    }
    foreach ([
        ['rows.1.kind', 'deposit', 'rows'],
        ['rows.1.due_date', '2027-01-21', 'rows.1.due_date'],
        ['rows.1.due_date', '2027-01-22', 'rows.1.due_date'],
        ['rows.1.due_date', '2027-02-29', 'rows.1.due_date'],
        ['rows.3.amount', '250.01', 'rows'],
        ['rows.3.amount', '200', 'rows'],
        ['rows.3.amount', '0', 'rows.3.amount'],
        ['rows.0.amount', '1000', 'rows.0.amount'],
        ['payment_type', 'full', 'rows'],
    ] as [$path,$value,$key]) {
        $input = $this->draft;
        data_set($input, $path, $value);
        $this->post($this->endpoint, $input)->assertSessionHasErrors($key);
    }
    expect($this->deal->quotes()->count())->toBe(0);
});

it('keeps one working draft, guards revision conflicts and atomically records the first Pending transition once', function () {
    $this->actingAs($this->sam)->post($this->endpoint, $this->draft)->assertRedirect();
    $draft = $this->deal->quotes()->sole();
    $this->post($this->endpoint, $this->draft)->assertRedirect('/quotes/'.$draft->id);
    $this->post($this->endpoint, ['private_notes' => 'Other'] + $this->draft)->assertSessionHasErrors('request_key');
    $this->post($this->endpoint, ['request_key' => (string) Str::uuid()] + $this->draft)->assertSessionHasErrors('revision');
    expect($draft->amount_cents)->toBe(100000)
        ->and($draft->rows->pluck('amount_cents')->all())->toBe([25000, 25000, 25000, 25000])
        ->and($draft->rows->pluck('position')->all())->toBe([1, 2, 3, 4])
        ->and($this->deal->refresh()->current_quote_id)->toBeNull()
        ->and($this->lead->refresh()->stage)->toBe('New lead');

    $url = '/quotes/'.$draft->id;
    $updated = ['deal_version' => 2, 'revision' => 1, 'request_key' => (string) Str::uuid(), 'private_notes' => 'Updated'] + $this->draft;
    $this->patch($url, $updated)->assertRedirect($url);
    $this->patch($url, $updated)->assertRedirect($url);
    expect($draft->refresh()->revision)->toBe(2)->and($draft->version)->toBe(1);
    $this->post($url.'/give', $this->give)->assertSessionHasErrors('revision');
    $this->patch($url, ['request_key' => (string) Str::uuid()] + $updated)->assertSessionHasErrors('revision');

    $given = ['deal_version' => 3, 'revision' => 2] + $this->give;
    DB::statement("CREATE TRIGGER fail_pending BEFORE INSERT ON lead_events WHEN NEW.type = 'pending' BEGIN SELECT RAISE(ABORT, 'testing'); END");
    $this->post($url.'/give', $given)->assertSessionHasErrors('save');
    expect($draft->refresh()->status)->toBe('draft')
        ->and($this->lead->refresh()->stage)->toBe('New lead')
        ->and($this->deal->refresh()->current_quote_id)->toBeNull()
        ->and($this->lead->events()->where('type', 'given')->count())->toBe(0);
    DB::statement('DROP TRIGGER fail_pending');
    $this->post($url.'/give', $given)->assertRedirect('/deals/'.$this->deal->id);
    $this->post($url.'/give', $given)->assertRedirect('/deals/'.$this->deal->id);
    expect($draft->refresh()->status)->toBe('given')
        ->and($draft->given_by)->toBe($this->sam->id)
        ->and($draft->given_at->format('Y-m-d H:i'))->toBe('2027-01-15 17:00')
        ->and($this->lead->refresh()->stage)->toBe('Pending')
        ->and($this->deal->refresh()->current_quote_id)->toBe($draft->id)
        ->and($this->lead->events()->where('action_id', $given['request_key'])->orderBy('id')->pluck('type')->all())->toBe(['given', 'pending']);
});

it('preserves the given amount and earlier history during revision, then rejects the old selection', function () {
    $job = Deal::findOrFail(3);
    $original = $job->currentQuote;
    $input = [
        'amount' => '1200', 'payment_type' => 'full', 'current_quote_id' => $original->id,
        'rows' => [['kind' => 'full', 'amount' => '1200.00', 'due_date' => '2027-01-22']],
    ] + $this->draft;
    $this->actingAs($this->sam)->post('/deals/3/quotes', $input)->assertRedirect();
    $new = $job->draft;
    expect($job->fresh()->currentQuote->amount_cents)->toBe(60000)
        ->and($new->version)->toBe(2)
        ->and($new->amount_cents)->toBe(120000);
    $give = ['current_quote_id' => $original->id] + $this->give;
    $this->post('/quotes/'.$new->id.'/give', $give)->assertRedirect('/deals/3');
    expect(fn () => QuoteWorkflow::currentGiven($job, $original->id))->toThrow(ValidationException::class);
    expect($job->lead->events()->where('type', 'pending')->count())->toBe(1)
        ->and($job->lead->events()->where('type', 'given')->count())->toBe(2)
        ->and(QuoteWorkflow::currentGiven($job->refresh(), $new->id)->amount_cents)->toBe(120000)
        ->and($original->refresh()->amount_cents)->toBe(60000);
    $this->patch('/quotes/'.$original->id, ['revision' => 1, 'request_key' => (string) Str::uuid()] + $input)->assertSessionHasErrors('current_quote_id');
    $this->post('/quotes/'.$new->id.'/give', ['request_key' => (string) Str::uuid()] + $give)->assertSessionHasErrors('current_quote_id');
});

it('rejects invalid timing, missing channel or inconsistent stored installments before giving a quote', function () {
    $this->actingAs($this->sam)->post($this->endpoint, $this->draft)->assertRedirect();
    $quote = $this->deal->quotes()->sole();
    $url = '/quotes/'.$quote->id.'/give';
    $this->post($url, ['channel' => ''] + $this->give)->assertSessionHasErrors('channel');
    $this->post($url, ['occurred_at' => '2027-01-15T12:01'] + $this->give)->assertSessionHasErrors('occurred_at');
    $this->post($url, ['occurred_at' => '2027-01-14T12:01'] + $this->give)->assertSessionHasErrors('occurred_at');
    $quote->rows()->where('position', 4)->update(['amount_cents' => 25001]);
    $this->post($url, $this->give)->assertSessionHasErrors('rows');
    expect($quote->refresh()->status)->toBe('draft');
});

it('keeps customer previews free from staff details and protects finished or parked jobs', function () {
    $this->get('/quotes/1/preview')->assertRedirect('/login');
    $this->post($this->endpoint, $this->draft)->assertRedirect('/login');
    $this->actingAs($this->sam)->post($this->endpoint, ['stage' => 'Closed', 'status' => 'given', 'created_by' => 1] + $this->draft)
        ->assertSessionHasErrors(['stage', 'status', 'created_by']);
    $this->post($this->endpoint, $this->draft)->assertRedirect();
    $draft = $this->deal->quotes()->sole();
    $this->get('/quotes/'.$draft->id.'/preview')->assertOk()->assertSee('Rae Lin')->assertSee('$1,000.00')
        ->assertSee('/leviosa-boost.png')
        ->assertSee('Apr 22, 2027')->assertDontSee('Internal cost check')->assertDontSee('Chaim Herman')
        ->assertDontSee('private_notes')->assertDontSee('Mark quote given');
    $this->get('/quotes')->assertInertia(fn (Assert $p) => $p->has('quotes', 4)->missing('quotes.0.private_notes'));
    $this->get('/deals/'.$this->deal->id.'/quote')->assertInertia(fn (Assert $p) => $p->component('Quotes/Edit')
        ->where('deal.draft.id', $draft->id)->where('deal.draft.rows.0.due_date', '2027-01-22'));
    $this->get('/quotes/'.$draft->id)->assertInertia(fn (Assert $p) => $p->component('Quotes/Show')
        ->where('quote.deal.contact.name', 'Rae Lin')->where('quote.revision', 1)->has('quote.rows', 4));
    $this->lead->update(['parked_at' => now()]);
    $this->post('/quotes/'.$draft->id.'/give', $this->give)->assertSessionHasErrors('stage');
    foreach ([1, 2] as $id) {
        $this->post("/deals/$id/quotes", $this->draft)->assertSessionHasErrors('stage');
    }
});
