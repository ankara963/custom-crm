<?php

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $this->job = Deal::findOrFail(3);
});

function followUpRequest(array $data): array
{
    return $data + ['generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid()];
}

function followUpDecision(string $action, array $data = []): array
{
    $deal = Deal::findOrFail(3);

    return followUpRequest($data + ['action' => $action, 'version' => $deal->version, 'quote_id' => $deal->current_quote_id]);
}

it('keeps the declined version in history through a reopen, revision and a single accepted sale', function (): void {
    $lead = $this->job->lead;
    $callback = $lead->nextTask;
    $people = Contact::count();
    $invoices = Invoice::count();
    $url = '/deals/3/follow-up';
    $this->postJson($url, followUpDecision('decline'))->assertJsonValidationErrors('reason');
    $input = followUpDecision('decline', ['reason' => 'Price']);
    $this->post($url, $input)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($url, $input)->assertSessionHasNoErrors()->assertRedirect();
    $this->postJson($url, ['reason' => 'Changed'] + $input)->assertJsonValidationErrors('request_key');
    $this->postJson($url, followUpDecision('resume', ['version' => $input['version']]))->assertJsonValidationErrors('version');
    expect($lead->fresh()->stage)->toBe('Pending')
        ->and($callback->fresh()->state)->toBe('canceled')
        ->and($lead->events()->where('type', 'declined')->sole()->changes['Reason'])->toBe('Price')
        ->and($this->job->currentQuote->declined_at)->not->toBeNull();
    foreach (['review', 'progress'] as $view) {
        expect(collect($this->get('/deals?view='.$view)->inertiaProps('deals'))->pluck('id'))->not->toContain(3);
    }
    expect($this->get('/deals?view=declined')->inertiaProps('deals.0.id'))->toBe(3);
    $payment = followUpRequest(['amount' => '250', 'received_on' => '2027-01-15', 'reference' => 'QA deposit', 'quote_id' => 3]);
    $this->postJson('/deals/3/receipts', $payment)->assertJsonValidationErrors('quote_id');
    $this->post($url, followUpDecision('resume'))->assertSessionHasNoErrors();
    expect($this->get('/deals?view=review')->inertiaProps('totals.Pending.amount_cents'))->toBe(0);
    $this->postJson('/deals/3/receipts', $payment)->assertJsonValidationErrors('quote_id');
    $this->post('/deals/3/quotes', followUpRequest([
        'deal_version' => $this->job->fresh()->version, 'current_quote_id' => 3,
        'amount' => '500', 'payment_type' => 'full',
        'rows' => [['amount' => '500', 'due_date' => '2027-01-22', 'kind' => 'full']],
    ]))->assertSessionHasNoErrors();
    $revision = $this->job->fresh()->draft;
    $this->post('/quotes/'.$revision->id.'/give', followUpRequest([
        'deal_version' => $this->job->fresh()->version, 'revision' => 1, 'current_quote_id' => 3,
        'channel' => 'phone', 'occurred_at' => '2027-01-15T12:00',
    ]))->assertSessionHasNoErrors();
    $payment['quote_id'] = $revision->id;
    $this->postJson('/deals/3/receipts', $payment)->assertOk();
    $this->postJson('/deals/3/receipts', $payment)->assertOk();
    expect(Invoice::count())->toBe($invoices + 1)
        ->and(Contact::count())->toBe($people)
        ->and($this->job->fresh()->invoice->receipts)->toHaveCount(1)
        ->and($lead->fresh()->stage)->toBe('Closed')
        ->and($this->get('/quotes/3')->inertiaProps('quote.display_state'))->toBe('declined')
        ->and($lead->events()->where('type', 'reopened')->count())->toBe(1);
});

it('reactivates a postponed sale and returns just the assigned reminder at the agreed instant', function (bool $phone): void {
    if (! $phone) {
        $this->job->contact->update(['phone' => null]);
    }
    $prior = $this->job->lead->nextTask;
    $input = followUpDecision('postpone', ['assignee_id' => 1, 'due_at' => '2027-01-22T10:30']);
    foreach (['due_at' => '2027-01-15T12:00', 'assignee_id' => 999] as $field => $bad) {
        $this->postJson('/deals/3/follow-up', [$field => $bad] + $input)->assertJsonValidationErrors($field);
        expect($prior->fresh()->state)->toBe('open');
    }
    $this->post('/deals/3/follow-up', $input)->assertSessionHasNoErrors();
    $this->post('/deals/3/follow-up', $input)->assertSessionHasNoErrors();
    expect($prior->fresh()->state)->toBe('canceled');
    $task = $this->job->lead->tasks()->where('state', 'open')->sole();
    expect($task->assignee_id)->toBe(1)
        ->and($task->due_at->toDateTimeString())->toBe('2027-01-22 15:30:00')
        ->and($task->sales_follow_up)->toBe(! $phone)
        ->and($this->get('/deals?view=postponed')->inertiaProps('total'))->toBe(1);
    $queue = new ActivityQueue('followups', 1);
    config(['leviosa.now' => '2027-01-22 10:29:59']);
    expect($queue->query()->whereKey($task->id)->exists())->toBeFalse();
    config(['leviosa.now' => '2027-01-22 10:30:00']);
    expect($queue->query()->whereKey($task->id)->count())->toBe(1)
        ->and($this->get('/deals/3')->inertiaProps('deal.follow_up_status'))->toBe('active')
        ->and($this->get('/deals?view=postponed')->inertiaProps('total'))->toBe(0);
})->with([true, false]);

it('preserves internal work and requires documented permission across a customer even after reopening', function (): void {
    $link = Lead::findOrFail(5);
    $link->update(['contact_id' => 3]);
    $link->tasks()->create(['kind' => 'call', 'subject' => 'Callback', 'assignee_id' => 1, 'due_at' => '2027-01-22 15:30:00']);
    $internal = $link->tasks()->create(['kind' => 'task', 'subject' => 'File paperwork', 'assignee_id' => 2, 'due_at' => '2027-01-23 15:30:00']);
    $this->post('/deals/3/follow-up', followUpDecision('decline', ['reason' => 'Chose a competitor']))->assertSessionHasNoErrors();
    $optOut = followUpRequest(['action' => 'restrict', 'version' => $this->job->contact->version]);
    $this->post('/contacts/3/preference', $optOut)->assertSessionHasNoErrors();
    $this->post('/contacts/3/preference', $optOut)->assertSessionHasNoErrors();
    $this->post('/deals/3/follow-up', followUpDecision('resume'))->assertSessionHasNoErrors();
    expect($this->get('/deals/3')->inertiaProps('lead.outreach.blocked'))->toBeTrue()
        ->and($this->get('/leads/5')->inertiaProps('lead.outreach.blocked'))->toBeTrue()
        ->and($internal->fresh()->state)->toBe('open')
        ->and($link->tasks()->where('kind', 'call')->where('state', 'open')->count())->toBe(0)
        ->and($this->get('/deals?view=restricted')->inertiaProps('total'))->toBe(1);
    $restore = followUpRequest(['action' => 'allow', 'version' => $this->job->contact->fresh()->version]);
    $this->postJson('/contacts/3/preference', $restore)->assertJsonValidationErrors('reason');
    $this->post('/contacts/3/preference', ['reason' => 'Customer requested callbacks in the Jan 15 inbound message.'] + $restore)->assertSessionHasNoErrors();
    foreach ([$link, $this->job->lead] as $lead) {
        expect($lead->events()->where('type', 'restricted')->count())->toBe(1)
            ->and($lead->events()->where('type', 'permission')->sole()->actor_id)->toBe(2)
            ->and($this->get('/leads/'.$lead->id)->inertiaProps('lead.outreach.blocked'))->toBeFalse();
    }
    expect(Task::where('lead_id', 5)->where('kind', 'call')->where('state', 'open')->count())->toBe(0);
});

it('continues billing and completing accepted work while refusing any outbound callback', function (): void {
    $job = Deal::findOrFail(2);
    $this->post('/contacts/2/preference', followUpRequest(['action' => 'restrict', 'version' => $job->contact->version]))->assertSessionHasNoErrors();
    $this->postJson('/deals/2/receipts', followUpRequest([
        'quote_id' => $job->current_quote_id, 'amount' => '150', 'received_on' => '2027-01-15', 'reference' => 'Catch up',
    ]))->assertOk();
    $complete = followUpRequest(['quote_id' => $job->current_quote_id, 'confirmed' => true, 'callback' => true,
        'assignee_id' => 1, 'due_at' => '2027-01-22T10:00']);
    $this->postJson('/deals/2/complete', $complete)->assertJsonValidationErrors('outreach');
    $this->postJson('/deals/2/complete', ['callback' => false] + $complete)->assertOk();
    expect($job->lead->stage)->toBe('Completed');
});

it('keeps opted-out inquiries linked when converting without clearing the contact restriction', function (): void {
    $person = $this->job->contact;
    $this->post('/contacts/3/preference', followUpRequest(['action' => 'restrict', 'version' => $person->version]))->assertSessionHasNoErrors();
    $this->postJson('/leads', followUpRequest([
        'contact_id' => $person->id, 'name' => $person->name, 'phone' => $person->phone,
        'email' => $person->email, 'source' => 'direct', 'owner_id' => 2, 'next_action_type' => 'call',
        'next_action' => 'Call customer', 'due_at' => '2027-01-22T10:30', 'assignee_id' => 2,
    ]))->assertJsonValidationErrors('outreach');
    $lead = Lead::findOrFail(5);
    $lead->update(['contact_id' => 3]);
    $preview = $this->getJson('/leads/5/conversion')->assertOk()->json();
    $input = followUpRequest(['name' => 'Returning customer', 'service_id' => 1, 'version' => $lead->version, 'review' => $preview['review']]);
    $this->postJson('/leads/5/convert', ['choice' => 'new'] + $input)->assertJsonValidationErrors('contact_id');
    $this->post('/leads/5/convert', ['choice' => 'reuse', 'contact_id' => 3] + $input)->assertSessionHasNoErrors();
    expect($this->get('/deals/'.$lead->fresh()->deal->id)->inertiaProps('lead.outreach.blocked'))->toBeTrue();
});
