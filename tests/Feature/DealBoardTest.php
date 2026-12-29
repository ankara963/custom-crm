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

it('shows converted inquiries once, grouping only the current given quote and keeping draft values separate', function (): void {
    Quote::create(['deal_id' => 3, 'version' => 2, 'status' => 'draft', 'amount_cents' => 97000, 'payment_type' => 'full', 'created_by' => 2]);
    $home = $this->get('/deals')->assertInertia(fn (Assert $page) => $page->component('Deals')
        ->where('total', 3)->has('deals', 3)->where('totals.New lead.count', 0)
        ->where('totals.Pending.amount_cents', 60000)->where('totals.Closed.amount_cents', 100000)
        ->where('totals.Completed.amount_cents', 30000)->where('deals.0.lead.stage', 'Pending')
        ->where('deals.0.current_quote.amount_cents', 60000)->has('deals.0.draft.id')->missing('deals.0.draft.amount_cents')
        ->where('deals.0.lead.next_task.subject', 'Follow up on the quote'));
    $list = $this->get('/deals?layout=list')->assertOk();
    expect($list->inertiaProps('totals'))->toBe($home->inertiaProps('totals'))
        ->and($list->inertiaProps('deals'))->toBe($home->inertiaProps('deals'));
    $this->get('/deals?layout=list&owner=2&service=1&q=JO')->assertInertia(fn (Assert $page) => $page
        ->where('total', 1)->where('deals.0.contact.name', 'Jo Park')->where('totals.Closed.count', 0));
    $this->get('/deals?q=missing')->assertInertia(fn (Assert $page) => $page->where('total', 0)->has('deals', 0));
});

it('keeps parked work separate from the standard pipeline on both layouts', function (): void {
    Lead::whereKey(3)->update(['parked_at' => now()]);
    foreach (['kanban', 'list'] as $layout) {
        $this->get('/deals?layout='.$layout)->assertInertia(fn (Assert $page) => $page
            ->where('total', 2)->where('totals.Pending.count', 0)->where('totals.Pending.amount_cents', 0));
        $this->get('/deals?view=parked&layout='.$layout)->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)->where('deals.0.id', 3)->where('totals.Pending.amount_cents', 60000));
    }
});

it('excludes inaccessible contacts and retains safe defaults for obsolete filters', function (): void {
    Contact::whereKey(1)->update(['is_demo' => false]);
    $this->get('/deals?q[]=Maya&service[]=3&owner[]=1&page[]=999')->assertInertia(fn (Assert $page) => $page
        ->where('total', 2)->where('totals.Completed.count', 0)
        ->where('totals.Completed.amount_cents', 0)->where('filters.page', 1));
    $this->get('/contacts?q[]=Maya&owner[]=1')->assertInertia(fn (Assert $page) => $page
        ->where('contacts.total', 3)->where('filters.owner', 0));
    $this->patch('/contacts/1', $this->action)->assertNotFound();
});

it('keeps column counts and quoted totals across all result pages', function (): void {
    foreach (Lead::where('id', '>=', 5)->get() as $lead) {
        $lead->update(['contact_id' => 4, 'converted_at' => '2027-01-15 17:00:00']);
        Deal::create(['lead_id' => $lead->id, 'contact_id' => 4, 'name' => $lead->name, 'service_id' => 1, 'converted_by' => 2, 'converted_at' => '2027-01-15 17:00:00']);
    }
    $first = $this->get('/deals?layout=list')->assertInertia(fn (Assert $page) => $page
        ->where('total', 23)->where('pages', 2)->has('deals', 20)->where('totals.New lead.count', 20)
        ->where('totals.Pending.amount_cents', 60000)->where('deals.0.current_quote', null));
    $last = $this->get('/deals?layout=list&page=2')->assertInertia(fn (Assert $page) => $page->has('deals', 3));
    $board = $this->get('/deals')->assertInertia(fn (Assert $page) => $page->has('deals', 23));
    expect($last->inertiaProps('totals'))->toBe($first->inertiaProps('totals'))
        ->and($board->inertiaProps('totals'))->toBe($first->inertiaProps('totals'));
});

it('routes a valid move through the quote editor without changing stage and rejects direct or skipped moves', function (): void {
    $review = $this->getJson('/leads/4/conversion')->json('review');
    $this->post('/leads/4/convert', $this->action + [
        'choice' => 'reuse', 'contact_id' => 4, 'service_id' => 4, 'name' => 'Business credit', 'review' => $review, 'version' => 1,
    ])->assertSessionHasNoErrors();
    $deal = Deal::where('lead_id', 4)->sole();
    $path = '/deals/'.$deal->id;
    $fields = $this->action + ['version' => $deal->lead->version, 'stage' => 'Pending'];
    $this->post($path.'/move', ['stage' => 'Closed'] + $fields)->assertSessionHasErrors('stage');
    $this->post($path.'/move', ['stage' => 'Completed'] + $fields)->assertSessionHasErrors('stage');
    $this->post($path.'/move', ['version' => 1] + $fields)->assertSessionHasErrors('version');
    $this->post($path.'/move', ['return_to' => '//example.test'] + $fields)->assertRedirect($path.'/quote');
    $this->post($path.'/move', ['return_to' => '/deals?layout=list'] + $fields)->assertRedirect($path.'/quote?return_to=%2Fdeals%3Flayout%3Dlist');
    $this->patch($path, $fields)->assertStatus(405);
    foreach ([1, 2, 3] as $id) {
        $this->post('/deals/'.$id.'/move', ['stage' => 'Completed', 'version' => 1] + $fields)->assertSessionHasErrors('stage');
    }
    expect($deal->lead->refresh()->stage)->toBe('New lead')->and($deal->quotes()->count())->toBe(0)
        ->and($deal->lead->events()->where('type', 'pending')->count())->toBe(0);
    auth()->logout();
    $this->get('/deals')->assertRedirect('/login');
    $this->post($path.'/move', $fields)->assertRedirect('/login');
});
