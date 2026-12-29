<?php

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $this->action = ['generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid()];
});

it('routes obsolete parked-deal bookmarks to parked leads when no legacy deals exist', function (): void {
    $this->get('/deals?view=parked&layout=list')->assertRedirect('/leads?view=parked');
});

it('limits deal actions to the next evidence step on both layouts and on each record', function (string $layout): void {
    $this->get('/deals?layout='.$layout)->assertInertia(fn (Assert $page) => $page
        ->where('filters.view', 'all')->where('total', 3)->where('openLeads', 21)
        ->where('deals.0.lead.next_task.assignee.name', 'Sam')->missing('deals.0.lead.outreach')
        ->where('deals.0.actions', ['Closed'])->where('deals.1.actions', ['Completed'])
        ->where('deals.2.actions', [])->where('deals.2.billing.invoice.id', 1));
    $this->get('/deals?view=progress&layout='.$layout)->assertInertia(fn (Assert $page) => $page
        ->where('total', 2)->where('totals.Completed.count', 0)->where('totals.Closed.count', 1));
    $this->get('/deals/1')->assertInertia(fn (Assert $page) => $page->where('deal.actions', []));
    Deal::whereKey(3)->update(['current_quote_id' => null]);
    $this->get('/deals/3')->assertInertia(fn (Assert $page) => $page->where('deal.actions', []));
})->with(['kanban', 'list']);

it('puts a pending job with stopped calls into review without changing the stage or scheduling a call', function (): void {
    $lead = Lead::findOrFail(3);
    $task = $lead->nextTask;
    $this->get('/deals?view=review')->assertInertia(fn (Assert $page) => $page->where('total', 0));

    $this->postJson('/leads/3/interactions', $this->action + [
        'kind' => 'call', 'task_id' => $task->id, 'revision' => $task->revision, 'participant_id' => 2,
        'direction' => 'outbound', 'occurred_at' => '2027-01-15T11:20', 'outcome' => 'Connected',
        'next' => 'stop', 'reason' => 'Declined the price',
    ])->assertOk();

    $this->get('/deals?view=review')->assertInertia(fn (Assert $page) => $page
        ->where('total', 1)->where('deals.0.needs_review', true)->where('deals.0.calls_stopped', true)
        ->where('deals.0.lead.stage', 'Pending')->where('deals.0.lead.next_task', null)
        ->where('deals.0.lead.outreach.name', 'Jo Park')->where('deals.0.lead.outreach.phone', $lead->contact->phone)
        ->missing('deals.0.lead.outreach.email')->missing('deals.0.lead.contact')->missing('deals.0.lead.phone')
        ->where('totals.Pending.amount_cents', 60000));
    $this->get('/deals/3')->assertInertia(fn (Assert $page) => $page
        ->where('deal.needs_review', true)->where('deal.calls_stopped', true));

    $this->postJson('/leads/3/tasks', ['request_key' => (string) Str::uuid()] + $this->action + [
        'kind' => 'task', 'subject' => 'Review pricing', 'due_at' => '2027-02-15T10:00', 'assignee_id' => 1,
    ])->assertOk();
    $this->get('/deals?view=review')->assertInertia(fn (Assert $page) => $page->where('total', 0));
    $this->get('/deals?q=Jo+Park')->assertInertia(fn (Assert $page) => $page
        ->where('deals.0.lead.stage', 'Pending')->where('deals.0.lead.next_task.assignee.name', 'Alex')
        ->where('deals.0.current_quote.id', 3)->where('deals.0.calls_stopped', true)->missing('deals.0.lead.outreach'));
    expect($lead->tasks()->where('state', 'open')->sole()->kind)->toBe('task');
});

it('searches job titles, customers, quote IDs and versions under staff access', function (int $id): void {
    $this->actingAs(User::findOrFail($id));
    $deal = Deal::findOrFail(3);
    $deal->update(['name' => 'AuditQ9Blue']);
    Quote::factory()->for($deal)->create(['version' => 2]);
    $this->getJson('/search?q=AuditQ9Blue')->assertOk()
        ->assertJsonCount(1, 'deals')->assertJsonPath('deals.0.id', 3)
        ->assertJsonPath('deals.0.customer_name', 'Jo Park')->assertJsonPath('deals.0.stage', 'Pending')
        ->assertJsonCount(2, 'quotes')->assertJsonMissingPath('quotes.0.private_notes');
    $this->getJson('/search?q=Jo+Park+Version+2')->assertOk()->assertJsonCount(1, 'quotes')
        ->assertJsonPath('quotes.0.version', 2)->assertJsonPath('quotes.0.display_state', 'draft')
        ->assertJsonPath('quotes.0.job', 'AuditQ9Blue');
    $this->getJson('/search?q='.urlencode('AuditQ9Blue · Version 2'))->assertJsonCount(1, 'quotes')
        ->assertJsonPath('quotes.0.version', 2);
    $this->getJson('/search?q=v2')->assertJsonCount(1, 'quotes')->assertJsonPath('quotes.0.version', 2);
    $this->getJson('/search?q=Quote+%233')->assertOk()->assertJsonPath('quotes.0.id', 3)
        ->assertJsonPath('quotes.0.display_state', 'given');

    Contact::whereKey(3)->update(['is_demo' => false]);
    $this->getJson('/search?q=AuditQ9Blue')->assertJsonCount(0, 'deals')->assertJsonCount(0, 'quotes');
})->with(['admin' => 1, 'employee' => 2]);

it('limits each sales result group and distinguishes multiple jobs for one person', function (): void {
    foreach (Lead::whereBetween('id', [5, 9])->get() as $lead) {
        $lead->update(['contact_id' => 3, 'converted_at' => '2027-01-15 17:00:00']);
        $deal = Deal::create(['lead_id' => $lead->id, 'contact_id' => 3, 'name' => "New job {$lead->id}", 'service_id' => 1, 'converted_by' => 2, 'converted_at' => '2027-01-15 17:00:00']);
        Quote::factory()->for($deal)->create();
    }

    $this->getJson('/search?q=jo+park')->assertOk()->assertJsonCount(4, 'deals')->assertJsonCount(4, 'quotes')
        ->assertJsonPath('deals.0.name', 'New job 9')->assertJsonPath('deals.1.name', 'New job 8')
        ->assertJsonPath('quotes.0.job', 'New job 9')->assertJsonPath('quotes.1.job', 'New job 8');
});

it('keeps authorized filtered return destinations and drops unsafe or inaccessible ones', function (int $actor, string $path, bool $allowed): void {
    $this->actingAs(User::findOrFail($actor))->get('/quotes/3?return_to='.urlencode($path))->assertInertia(fn (Assert $page) => $page
        ->where('returnTo', $allowed ? $path : null));
})->with([
    'contacts' => [2, '/contacts?q=jo+park&owner=2&page=2', true],
    'deals' => [2, '/deals?layout=list&view=progress&page=2', true],
    'report' => [1, '/reports?scope=all&detail=cash&page=3', true],
    'receipt' => [2, '/invoices/2#receipt-1', true],
    'admin only' => [2, '/reports', false],
    'external' => [2, 'https://example.test', false],
    'network path' => [2, '//example.test', false],
    'logout' => [2, '/logout', false],
    'mail API' => [1, '/outlook/api/send', false],
]);

it('labels the accepted version and keeps a newer draft visible only as read-only history', function (): void {
    $deal = Deal::findOrFail(3);
    $draft = Quote::factory()->for($deal)->create(['version' => 2]);
    $this->get('/quotes/'.$draft->id)->assertInertia(fn (Assert $page) => $page->where('quote.display_state', 'draft'));
    $this->postJson('/deals/3/signature', $this->action + ['quote_id' => 3, 'occurred_at' => '2027-01-12T10:00', 'reference' => 'Signed'])->assertOk();

    $this->get('/quotes/3')->assertInertia(fn (Assert $page) => $page
        ->where('quote.display_state', 'accepted')->where('quote.invoice_id', 3));
    $this->get('/quotes/'.$draft->id)->assertInertia(fn (Assert $page) => $page
        ->where('quote.display_state', 'superseded')->where('quote.invoice_id', null));
    $this->get('/deals/3')->assertInertia(fn (Assert $page) => $page
        ->where('deal.draft', null)->where('quotes.0.display_state', 'superseded')
        ->where('quotes.1.display_state', 'accepted')->where('quotes.1.invoice_id', 3));
    $this->get('/deals?q=Jo+Park')->assertInertia(fn (Assert $page) => $page->where('deals.0.draft', null)->where('totals.Closed.amount_cents', 60000));
    $quotes = collect($this->get('/quotes')->assertOk()->inertiaProps('quotes'));
    expect($quotes->where('display_state', 'draft'))->toBeEmpty();
    expect($quotes->where('deal_id', 3)->where('display_state', 'accepted')->sole()['invoice_id'])->toBe(3);
    expect($draft->refresh()->status)->toBe('draft');
});
