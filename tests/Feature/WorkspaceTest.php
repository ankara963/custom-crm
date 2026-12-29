<?php

use App\Models\Broker;
use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Service;
use App\Models\User;
use App\Support\OutlookHistory;
use App\Support\Outreach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['leviosa.now' => '2027-01-15 12:00', 'leviosa.timezone' => 'America/New_York']);
    $this->seed();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->alex = User::where('demo_account', 'alex')->sole();
    $this->generation = DemoState::sole()->generation;
});

it('keeps Home counts aligned with both staff lists after parking a lead', function (): void {
    $this->actingAs($this->sam)->post('/leads/4/park', [
        'generation' => $this->generation, 'version' => 1, 'confirmed' => true, 'park_reason' => 'Call later',
    ])->assertSessionHasNoErrors();

    foreach ([[$this->sam, 13], [$this->alex, 7]] as [$user, $mine]) {
        $home = $this->actingAs($user)->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('Home')->where('auth.user.name', $user->name)->missing('auth.user.password')
            ->where('today', '2027-01-15')->where('hour', 12)
            ->where('counts.mine', $mine)->where('counts.week', 9)->where('counts.parked', 1));
        foreach ($home->inertiaProps('counts') as $view => $count) {
            $list = $this->get('/leads?view='.$view)->assertOk();
            expect($list->inertiaProps('total'))->toBe($count);
        }
    }
});

it('orders recent referrals by business event time and breaks ties by event ID', function (): void {
    foreach ([2, 1, 3] as $id) {
        LeadEvent::factory()->create([
            'lead_id' => $id, 'actor_id' => $this->alex->id, 'type' => 'updated',
            'occurred_at' => '2027-01-15 17:00:00', 'changes' => ['Note' => ['old' => null, 'new' => 'Follow up']],
        ]);
    }
    $home = $this->actingAs($this->sam)->get('/?recent=broker')->assertInertia(fn (Assert $page) => $page
        ->has('recent', 7)->where('recent.0.name', 'Maya Torres')->where('recent.1.name', 'Eli Reed')
        ->where('recent.0.broker.name', 'Aharon')->where('recent.0.owner.name', 'Alex')
        ->missing('recent.0.note')->missing('recent.0.request_key'));
    expect(array_unique(array_column($home->inertiaProps('recent'), 'source')))->toBe(['broker']);
});

it('returns a direct job once on Home and keeps the separate broker view for each role', function (): void {
    $lead = Lead::findOrFail(3);
    LeadEvent::factory()->for($lead)->create(['occurred_at' => '2027-01-15 17:00:00']);
    foreach ([$this->alex, $this->sam] as $actor) {
        $rows = $this->actingAs($actor)->get('/')->assertOk()->inertiaProps('recent');
        expect($rows[0]['source'])->toBe('direct')
            ->and($rows[0]['deal']['id'])->toBe($lead->deal->id)
            ->and(array_count_values(array_column($rows, 'id'))[$lead->id])->toBe(1);
        expect(array_column($this->get('/?recent=broker')->inertiaProps('recent'), 'id'))->not->toContain($lead->id);
    }
});

it('shows separate inquiries on a linked contact, lead timeline and the correct broker record', function (): void {
    $this->actingAs($this->sam)->post('/leads', [
        'generation' => $this->generation, 'request_key' => (string) Str::uuid(),
        'name' => 'Maya Torres', 'email' => 'maya@example.test', 'contact_id' => 1,
        'source' => 'broker', 'broker_id' => 1, 'owner_id' => $this->alex->id,
    ])->assertSessionHasNoErrors();
    $repeat = Lead::where('walkthrough_key', 'maya')->where('stage', 'New lead')->sole();

    $this->get('/contacts/1')->assertInertia(fn (Assert $page) => $page
        ->component('Related')->where('contact.name', 'Maya Torres')->missing('contact.normalized_email')
        ->has('records', 2)->where('records.0.id', $repeat->id)->where('records.0.broker.name', 'Getzy')
        ->where('records.1.stage', 'Completed')->where('records.1.broker.name', 'Aharon'));
    $this->get('/leads/1')->assertInertia(fn (Assert $page) => $page
        ->component('Leads/Show')->where('lead.contact.id', 1)->has('lead.events', 8)
        ->where('lead.events.0.changes.Stage.new', 'Completed')->where('lead.events.0.actor.name', 'Alex')
        ->where('lead.events.7.type', 'created')->where('lead.events.7.actor.name', 'Sam')
        ->has('related', 1)->where('related.0.id', $repeat->id)
        ->missing('lead.request_hash')->missing('lead.normalized_phone'));
    $this->get('/brokers/1')->assertInertia(fn (Assert $page) => $page
        ->component('Related')->where('broker.name', 'Getzy')->where('records.0.id', $repeat->id)
        ->where('records.0.owner.name', 'Alex')->where('records.0.stage', 'New lead')->has('records.0.entered_at'));
    $this->get('/leads/5')->assertInertia(fn (Assert $page) => $page->where('related', []));
});

it('separates open referral counts from parked and converted history in the broker directory', function (): void {
    Lead::whereKey(4)->update(['parked_at' => '2027-01-15 17:00:00']);
    $response = $this->actingAs($this->sam)->get('/brokers')->assertInertia(fn (Assert $page) => $page
        ->component('Brokers')->has('directory', 4)->where('directory.0.name', 'Aharon'));
    $directory = collect($response->inertiaProps('directory'))->keyBy('name');
    expect($directory['Aharon']['leads_count'])->toBe(5)
        ->and($directory['Aharon']['open_count'])->toBe(4)
        ->and($directory['Chaim Herman']['leads_count'])->toBe(5)
        ->and($directory['Chaim Herman']['open_count'])->toBe(4);
});

it('groups search by module with contact hints and literal name, email or phone matches', function (): void {
    $this->actingAs($this->sam);
    foreach (['MaYa@EXAMPLE.test', '+1 (202) 555-0101', 'tOrReS'] as $term) {
        $this->getJson('/search?q='.urlencode($term))->assertOk()
            ->assertJsonCount(1, 'leads')->assertJsonCount(1, 'contacts')->assertJsonCount(0, 'brokers')
            ->assertJsonPath('leads.0.owner.name', 'Alex')->assertJsonPath('leads.0.broker.name', 'Aharon')
            ->assertJsonPath('contacts.0.email', 'maya@example.test')->assertJsonPath('leads.0.phone', '+1 202 555 0101')
            ->assertJsonMissingPath('leads.0.note')->assertJsonMissingPath('leads.0.request_key');
    }
    $this->getJson('/search?q=gETZy')->assertJsonPath('brokers.0.name', 'Getzy');
    $this->getJson('/search?q=example.test')->assertJsonCount(6, 'leads')->assertJsonCount(4, 'contacts');
    $this->getJson('/search?q=%25')->assertExactJson(['leads' => [], 'contacts' => [], 'brokers' => [], 'invoices' => [], 'deals' => [], 'quotes' => []]);
    foreach (['', 'q[]=maya', 'q='.str_repeat('x', 121)] as $query) {
        $this->getJson('/search?'.$query)->assertUnprocessable()->assertJsonValidationErrors('q');
    }
});

it('protects search and related pages from guests and excludes unmarked records', function (): void {
    $this->getJson('/search?q=maya')->assertUnauthorized();
    foreach (['/leads/1', '/contacts/1', '/brokers/1', '/brokers', '/setup'] as $url) {
        $this->get($url)->assertRedirect('/login');
    }
    foreach ([Lead::class, Contact::class, Broker::class] as $model) {
        $model::whereKey(1)->update(['is_demo' => false]);
    }
    $this->actingAs($this->alex);
    foreach (['maya', 'getzy'] as $term) {
        $this->getJson('/search?q='.$term)->assertExactJson(['leads' => [], 'contacts' => [], 'brokers' => [], 'invoices' => [], 'deals' => [], 'quotes' => []]);
    }
    foreach (['/leads/1', '/contacts/1', '/brokers/1'] as $url) {
        $this->get($url)->assertNotFound();
    }
});

it('lets Sam read both directories but denies direct setup and catalog writes', function (): void {
    $this->actingAs($this->sam)->get('/')->assertInertia(fn (Assert $page) => $page
        ->has('brokers', 4)->has('services', 4));
    $this->get('/setup')->assertForbidden();
    $data = ['generation' => $this->generation, 'name' => 'Unauthorized', 'active' => false];
    foreach (['brokers', 'services'] as $directory) {
        $this->post('/setup/'.$directory, $data)->assertForbidden();
        $this->patch('/setup/'.$directory.'/1', $data)->assertForbidden();
        $this->assertDatabaseCount($directory, 4);
        $this->assertDatabaseMissing($directory, ['name' => 'Unauthorized']);
    }
});

it('lets Alex manage normalized catalog names, reserving archived names and immutable codes', function (string $directory, string $model): void {
    $this->actingAs($this->alex)->get('/setup')->assertInertia(fn (Assert $page) => $page->component('Setup'));
    $url = '/setup/'.$directory;
    $fields = ['generation' => $this->generation, 'name' => '  North   River ', 'code' => 'override'];
    $this->from('/setup')->post($url, $fields)->assertRedirect('/setup')->assertSessionHasNoErrors();
    $entry = $model::where('name', 'North River')->sole();
    $code = $entry->code;
    expect($entry->active)->toBeTrue()->and($code)->toStartWith('demo-');

    $this->patch($url.'/'.$entry->id, ['name' => 'North Valley', 'active' => false] + $fields)
        ->assertSessionHasNoErrors();
    expect($entry->refresh()->active)->toBeFalse()->and($entry->code)->toBe($code);
    $duplicate = ['name' => ' north   VALLEY '] + $fields;
    $this->post($url, $duplicate)->assertSessionHasErrors('name');
    $this->patch($url.'/1', $duplicate)->assertSessionHasErrors('name');
    $this->patch($url.'/'.$entry->id, ['generation' => 'stale'] + $fields)->assertSessionHasErrors('generation');
    expect($entry->refresh()->name)->toBe('North Valley')->and($model::count())->toBe(5);
})->with([['brokers', Broker::class], ['services', Service::class]]);

it('retains historical relationships after both directory entries are archived', function (): void {
    $this->actingAs($this->alex);
    foreach (['brokers/3' => 'Chaim Herman', 'services/4' => 'Card stacking and business lines of credit'] as $path => $name) {
        $this->patch('/setup/'.$path, ['generation' => $this->generation, 'name' => $name, 'active' => false])
            ->assertSessionHasNoErrors();
    }
    $this->actingAs($this->sam)->get('/leads/4')->assertInertia(fn (Assert $page) => $page
        ->where('lead.broker.active', false)->where('lead.service.active', false)
        ->where('lead.broker.name', 'Chaim Herman')->where('lead.service.id', 4));
    $this->get('/brokers/3')->assertInertia(fn (Assert $page) => $page->where('broker.active', false)
        ->where('records.0.broker.name', 'Chaim Herman'));
});

it('exposes the linked job paperwork on the source inquiry within the staff file boundary', function (): void {
    $this->actingAs($this->sam)->get('/leads/2')->assertInertia(fn (Assert $page) => $page
        ->where('lead.deal.id', 2)
        ->where('lead.deal.invoice.number', 'SAMPLE-0002')
        ->where('quotes.0.display_state', 'accepted')
        ->missing('quotes.0.private_notes')
        ->missing('lead.deal.invoice.receipts')
        ->missing('lead.deal.files'));
    $this->get('/leads/4')->assertInertia(fn (Assert $page) => $page->where('lead.deal', null)->where('quotes', []));
});

it('scopes other email activity to the same contact without copying it into the deal timeline', function (): void {
    $this->freezeTime();
    $related = Lead::findOrFail(5);
    $related->update(['contact_id' => 3]);
    foreach ([3 => 'This job', 5 => 'Other inquiry', 6 => 'Another person'] as $id => $subject) {
        LeadEvent::factory()->create([
            'lead_id' => $id, 'actor_id' => $this->sam->id, 'type' => 'email',
            'changes' => ['Subject' => $subject, 'Origin' => 'Manual'],
        ]);
    }
    LeadEvent::factory()->create([
        'lead_id' => 5, 'actor_id' => $this->sam->id, 'type' => 'note', 'changes' => ['Note' => 'Different activity'],
    ]);
    $history = app(OutlookHistory::class);
    $history->begin(['lead_id' => 5, 'version' => Outreach::for($related)['version']], $this->alex);

    foreach ([$this->alex, $this->sam] as $staff) {
        $this->actingAs($staff);
        foreach (['/leads/3', '/deals/3'] as $url) {
            $page = $this->get($url)->assertOk();
            $page->assertInertia(fn (Assert $props) => $props
                ->where('emailContext.contact.contact_id', 3)
                ->where('related.0.outreach.lead_id', 5)
                ->where('related.0.outreach.email', 'jo@example.test')
                ->has('providerEvents', 0));
            $other = collect($page->inertiaProps('emailContext.otherEvents'));
            expect($other->pluck('changes.Origin')->sort()->values()->all())
                ->toBe($staff->is($this->alex) ? ['Manual', 'Outlook'] : ['Manual']);
            expect($other->firstWhere('changes.Origin', 'Manual')['changes']['Subject'])->toBe('Other inquiry');
            expect(collect($page->inertiaProps('lead.events'))->where('type', 'email')->pluck('changes.Subject')->all())->toBe(['This job']);
        }
        $this->get('/leads/6')->assertInertia(fn (Assert $props) => $props->where('emailContext', null));
    }
});

it('keeps contact-only Outlook records off the deal and checks duplicate address opt-outs without merging the histories', function (): void {
    $this->freezeTime();
    $this->actingAs($this->alex);
    $person = Contact::findOrFail(3);
    $history = app(OutlookHistory::class);
    $history->begin(['contact_id' => 3, 'version' => Outreach::for($person)['version']], $this->alex);
    Contact::findOrFail(2)->forceFill(['email' => $person->email, 'do_not_contact_at' => now()])->save();

    $this->get('/deals/3')->assertInertia(fn (Assert $props) => $props
        ->where('emailRestricted', true)
        ->has('providerEvents', 0)
        ->has('emailContext.otherEvents', 1)
        ->where('emailContext.otherEvents.0.contact_id', 3)
        ->where('emailContext.otherEvents.0.lead_id', null)
        ->where('emailContext.otherEvents.0.deal_id', null)
        ->where('emailContext.otherEvents.0.previewable', false));
    $this->get('/contacts/3')->assertInertia(fn (Assert $props) => $props
        ->where('emailRestricted', true)->has('providerEvents', 1));
    $this->get('/contacts/2')->assertInertia(fn (Assert $props) => $props->has('providerEvents', 0));
    config(['services.outlook.mailbox' => 'other-mailbox']);
    $this->get('/deals/3')->assertInertia(fn (Assert $props) => $props->has('emailContext.otherEvents', 0));
});
