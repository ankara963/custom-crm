<?php

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $this->action = ['generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid()];
});

it('previews without writing and converts one inquiry only once across retries, preserving its open task', function (): void {
    $lead = Lead::findOrFail(6);
    $task = $lead->tasks()->sole();
    $preview = $this->getJson('/leads/6/conversion')->assertOk()
        ->assertJsonCount(0, 'contacts')->assertJsonPath('lead.open_tasks_count', 1)
        ->assertJsonPath('lead.owner.name', 'Alex')->assertJsonPath('lead.creator.name', 'Sam')
        ->assertJsonMissingPath('lead.request_key');
    expect(Deal::count())->toBe(3)->and(Contact::count())->toBe(4);
    $payload = $this->action + [
        'review' => $preview->json('review'), 'version' => $preview->json('lead.version'),
        'choice' => 'new', 'name' => 'Jon · Quick credit repair', 'service_id' => 2, 'company' => 'Demo Shop',
        'owner_id' => 2, 'creator_id' => 1, 'converted_by' => 1,
    ];
    $this->post('/leads/6/convert', $payload)->assertSessionHasNoErrors();
    $deal = $lead->deal()->sole();
    $this->post('/leads/6/convert', $payload)->assertRedirect('/deals/'.$deal->id);
    $this->post('/leads/6/convert', ['name' => 'Changed'] + $payload)->assertSessionHasErrors('request_key');
    $this->actingAs(User::findOrFail(1))->post('/leads/6/convert', ['name' => 'Other tab'] + $payload)
        ->assertRedirect('/deals/'.$deal->id)->assertSessionHas('success', fn (string $message) => str_contains($message, 'already converted'));
    $lead->refresh();
    expect(Contact::count())->toBe(5)->and(Deal::count())->toBe(4)
        ->and($lead->contact->company)->toBe('Demo Shop')->and($deal->contact_id)->toBe($lead->contact_id)
        ->and($lead->stage)->toBe('New lead')->and($lead->owner_id)->toBe(1)
        ->and($lead->creator_id)->toBe(2)->and($deal->converted_by)->toBe(2)
        ->and($deal->name)->toBe($payload['name'])->and($lead->converted_at)->not->toBeNull()
        ->and($lead->events()->where('type', 'converted')->sole()->source_id)->toBe($deal->id)
        ->and($lead->tasks()->sole()->getAttributes())->toBe($task->getAttributes());
    $this->get('/leads')->assertInertia(fn (Assert $page) => $page->where('total', 20));
    $this->get('/leads?view=converted')->assertInertia(fn (Assert $page) => $page->where('total', 4));
    $this->get('/leads/6')->assertInertia(fn (Assert $page) => $page->where('lead.deal.id', $deal->id));
    $this->get('/deals')->assertInertia(fn (Assert $page) => $page->where('total', 4)->where('deals.0.lead.next_task.id', $task->id));
});

it('rolls back a contact, deal and receipt on a conversion failure and safely retries', function (): void {
    $lead = Lead::findOrFail(6);
    $task = $lead->tasks()->sole();
    $fields = $this->action + ['choice' => 'new', 'name' => 'Jon request', 'service_id' => 2, 'version' => 1,
        'review' => $this->getJson('/leads/6/conversion')->json('review')];
    DB::statement("CREATE TRIGGER fail_conversion BEFORE INSERT ON lead_events WHEN new.type='converted' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
    $this->post('/leads/6/convert', $fields)->assertSessionHasErrors('save');
    expect(Contact::count())->toBe(4)->and(Deal::count())->toBe(3)->and($lead->refresh()->contact_id)->toBeNull()
        ->and($lead->converted_at)->toBeNull();
    $this->assertDatabaseMissing('action_receipts', ['request_key' => $fields['request_key']]);
    DB::statement('DROP TRIGGER fail_conversion');
    $this->post('/leads/6/convert', $fields)->assertSessionHasNoErrors();
    expect(Contact::count())->toBe(5)->and($lead->tasks()->sole()->id)->toBe($task->id)
        ->and($lead->deal()->sole()->name)->toBe('Jon request');
});

it('reuses Maya for Getzy and keeps each jobs notes, attribution and given quote separate', function (): void {
    $this->post('/leads', $this->action + ['name' => 'Maya Torres', 'email' => 'MAYA@example.test', 'phone' => '202-555-0102', 'contact_id' => 1,
        'source' => 'broker', 'broker_id' => 1, 'service_id' => 2, 'owner_id' => 2])->assertSessionHasNoErrors();
    $lead = Lead::where('request_key', $this->action['request_key'])->sole();
    $path = '/leads/'.$lead->id;
    $preview = $this->getJson($path.'/conversion')->assertJsonCount(2, 'contacts');
    $fields = ['choice' => 'reuse', 'name' => 'New repair job', 'service_id' => 2, 'version' => 1, 'request_key' => (string) Str::uuid(),
        'review' => $preview->json('review')] + $this->action;
    $this->post($path.'/convert', $fields)->assertSessionHasErrors('contact_id');
    $this->post($path.'/convert', ['contact_id' => 4] + $fields)->assertSessionHasErrors('contact_id');
    $this->post($path.'/convert', ['contact_id' => 1] + $fields)->assertSessionHasNoErrors();
    $deal = $lead->deal()->sole();
    $this->post($path.'/interactions', ['request_key' => (string) Str::uuid(), 'kind' => 'note', 'summary' => 'Only on the new job'] + $this->action)->assertSessionHasNoErrors();
    expect(Contact::count())->toBe(4)->and($deal->current_quote_id)->toBeNull()
        ->and($deal->contact->phone)->toBe('+1 202 555 0101')->and($lead->refresh()->phone)->toBe('202-555-0102')
        ->and($lead->broker->name)->toBe('Getzy')->and($lead->walkthrough_key)->toBe('maya');
    $this->get('/deals/1')->assertInertia(fn (Assert $page) => $page->where('lead.broker.name', 'Aharon')
        ->where('lead.stage', 'Completed')->where('deal.current_quote.amount_cents', 30000)->has('lead.interactions', 0));
    $this->get('/deals/'.$deal->id)->assertInertia(fn (Assert $page) => $page->where('lead.interactions.0.summary', 'Only on the new job')->has('quotes', 0));
    $this->get('/contacts/1')->assertInertia(fn (Assert $page) => $page->has('records', 2)->where('records.0.deal.id', $deal->id)
        ->where('records.1.deal.id', 1));
});

it('preserves intake snapshots and requires fresh review when a contact profile changes', function (): void {
    $preview = $this->getJson('/leads/4/conversion')->assertOk();
    $payload = $this->action + ['name' => 'Rae Lin', 'email' => 'rae.lin@example.test', 'phone' => '+1 (202) 555-0197', 'company' => 'Demo Co', 'version' => 1];
    $this->from('/contacts/4')->patch('/contacts/4', $payload)->assertRedirect('/contacts/4')->assertSessionHasNoErrors();
    $this->patch('/contacts/4', $payload)->assertSessionHasNoErrors();
    $this->patch('/contacts/4', ['request_key' => (string) Str::uuid()] + $payload)->assertSessionHasErrors('version');
    expect(Contact::find(4)->version)->toBe(2)->and(Lead::find(4)->email)->toBe('rae@example.test');
    $this->get('/contacts?q=2025550197&owner=2')->assertInertia(fn (Assert $page) => $page->component('Contacts')
        ->where('contacts.total', 1)->where('contacts.data.0.company', 'Demo Co')
        ->where('contacts.data.0.owner.name', 'Sam')->missing('contacts.data.0.normalized_phone'));
    $this->post('/leads/4/convert', $this->action + ['choice' => 'reuse', 'contact_id' => 4, 'name' => 'Business lines', 'service_id' => 4,
        'version' => 1, 'review' => $preview->json('review')])->assertSessionHasErrors('version');
    expect(Deal::count())->toBe(3);
});

it('denies stale, parked, inactive and unauthenticated conversion requests', function (): void {
    $fields = $this->action + ['choice' => 'new', 'name' => 'New work', 'service_id' => 2, 'version' => 1,
        'review' => $this->getJson('/leads/6/conversion')->json('review')];
    $this->post('/leads/6/convert', ['version' => 2] + $fields)->assertSessionHasErrors('version');
    $this->post('/leads/6/convert', ['generation' => 'old'] + $fields)->assertSessionHasErrors('generation');
    $this->post('/leads/6/convert', ['stage' => 'Closed'] + $fields)->assertSessionHasErrors('stage');
    Service::whereKey(2)->update(['active' => false]);
    $this->post('/leads/6/convert', $fields)->assertSessionHasErrors('service_id');
    User::whereKey(1)->update(['active' => false]);
    $this->post('/leads/6/convert', ['service_id' => 1] + $fields)->assertSessionHasErrors('version');
    Lead::whereKey(6)->update(['parked_at' => now()]);
    $this->getJson('/leads/6/conversion')->assertUnprocessable();
    $this->post('/leads/6/convert', $fields)->assertSessionHasErrors('version');
    auth()->logout();
    $this->getJson('/leads/6/conversion')->assertUnauthorized();
    $this->post('/leads/6/convert', $fields)->assertRedirect('/login');
    $this->patch('/contacts/4', [])->assertRedirect('/login');
    expect(Deal::count())->toBe(3);
});
