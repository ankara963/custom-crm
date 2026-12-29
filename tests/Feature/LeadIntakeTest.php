<?php

use App\Models\Broker;
use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use App\Support\ActivityQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function intakeFixture(): array
{
    return [
        'generation' => DemoState::firstOrFail()->generation,
        'request_key' => (string) Str::uuid(),
        'name' => '  Drew Jordan  ',
        'email' => 'drew@example.test',
        'phone' => '+1 (202) 555-0199',
        'source' => 'broker',
        'broker_id' => 1,
        'owner_id' => 1,
        'service_id' => 4,
        'note' => 'Looking for a business credit line.',
        'next_action' => 'Call Drew',
        'next_action_date' => '2027-01-18',
    ];
}

beforeEach(function () {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
});

describe('lead intake', function () {
    it('preserves Getzy and Sam when Alex transfers ownership and the record reloads', function () {
        $request = intakeFixture() + ['stage' => 'Closed', 'creator_id' => 1, 'entered_at' => '2024-01-01', 'return_to' => '/leads?view=mine&page=2'];
        $response = $this->post('/leads', $request);

        $response->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $request['request_key'])->sole();
        $response->assertRedirect(route('leads.show', ['lead' => $lead, 'return_to' => '/leads?view=mine&page=2']));
        expect($lead->name)->toBe('Drew Jordan')
            ->and($lead->owner->name)->toBe('Alex')
            ->and($lead->contact_id)->toBeNull()
            ->and($lead->normalized_phone)->toBe('2025550199')
            ->and($lead->phone)->toBe('+1 (202) 555-0199')
            ->and($lead->entered_at->toDateTimeString())->toBe('2027-01-15 17:00:00')
            ->and($lead->next_action_date->toDateString())->toBe('2027-01-18')
            ->and($lead->events()->sole()->changes['Note']['new'])->toBe($request['note']);
        $this->assertDatabaseCount('contacts', 4);

        $this->actingAs(User::findOrFail(1))->patch("/leads/{$lead->id}/owner", [
            'generation' => $request['generation'], 'version' => 1, 'owner_id' => 2,
            'broker_id' => 4, 'creator_id' => 1,
        ])->assertRedirectToRoute('leads.show', $lead);
        $lead->refresh();
        expect($lead->creator->name)->toBe('Sam')
            ->and($lead->owner->name)->toBe('Sam')
            ->and($lead->broker->name)->toBe('Getzy')
            ->and($lead->version)->toBe(2)
            ->and($lead->stage)->toBe('New lead');
        $event = $lead->events()->where('type', 'reassigned')->sole();
        expect($event->actor->name)->toBe('Alex')
            ->and($event->changes['Owner'])->toMatchArray(['old' => 'Alex', 'new' => 'Sam', 'old_id' => 1, 'new_id' => 2]);

        $this->get("/leads/{$lead->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->where('lead.broker.name', 'Getzy')->where('lead.creator.name', 'Sam')
            ->where('lead.owner.name', 'Sam')->has('lead.events', 2));
    });

    it('requires a broker for referrals and clears stale broker selections for direct or unknown leads', function (string $source) {
        $input = intakeFixture();
        $this->post('/leads', [...$input, 'broker_id' => null])->assertSessionHasErrors('broker_id');
        $this->post('/leads', [...$input, 'source' => $source, 'save_and_new' => true, 'return_to' => '/brokers'])
            ->assertRedirect('/brokers');

        $this->assertDatabaseHas('leads', ['request_key' => $input['request_key'], 'source' => $source, 'broker_id' => null]);
    })->with(['direct', 'unknown']);

    it('returns the first result on retry, rejects a changed payload and scopes retry keys by actor', function () {
        $input = intakeFixture();
        $first = $this->post('/leads', $input);
        $first->assertSessionHasNoErrors();
        $this->post('/leads', $input)->assertRedirect($first->headers->get('Location'));
        $this->post('/leads', [...$input, 'name' => 'Other lead'])->assertSessionHasErrors('request_key');
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        expect($lead->events()->sole()->type)->toBe('created');

        $this->actingAs(User::findOrFail(1))->post('/leads', [...$input, 'separate' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leads', 26);
    });

    it('quick creates with one contact method and keeps save and new inside the workspace', function (array $detail) {
        $input = [
            'generation' => DemoState::firstOrFail()->generation, 'request_key' => (string) Str::uuid(),
            'name' => 'Ana Lee', 'source' => 'direct', 'owner_id' => 2, 'save_and_new' => true,
            'return_to' => '//example.test', ...$detail,
        ];
        $this->post('/leads', $input)->assertRedirect('/leads');
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        expect($lead->service_id)->toBeNull()
            ->and($lead->next_action)->toBeNull()
            ->and($lead->note)->toBeNull()
            ->and($lead->email)->toBe($detail['email'] ?? null)
            ->and($lead->phone)->toBe($detail['phone'] ?? null);
    })->with([
        'email only' => [['email' => 'ana@example.test']],
        'phone only' => [['phone' => '(202) 555-0199']],
    ]);

    it('rolls back a history write failure, retains form input and allows a retry', function () {
        $input = intakeFixture();
        DB::statement("CREATE TRIGGER stop_history BEFORE INSERT ON lead_events BEGIN SELECT RAISE(FAIL, 'synthetic failure'); END");
        $this->from('/leads')->post('/leads', $input)->assertRedirect('/leads')
            ->assertSessionHasErrors('save')->assertSessionHasInput('note', $input['note']);
        $this->assertDatabaseCount('leads', 24);

        DB::statement('DROP TRIGGER stop_history');
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        expect(Lead::where('request_key', $input['request_key'])->sole()->events()->count())->toBe(1);
    });

    it('rejects unusable intake details', function (array $change, string $field) {
        $this->post('/leads', [...intakeFixture(), ...$change])->assertSessionHasErrors($field);
        $this->assertDatabaseCount('leads', 24);
    })->with([
        'blank name' => [['name' => '   '], 'name'],
        'no contact method' => [['email' => '', 'phone' => ''], 'email'],
        'invalid phone even with valid email' => [['phone' => '1234'], 'phone'],
        'invalid email even with valid phone' => [['email' => 'no-at'], 'email'],
        'owner missing' => [['owner_id' => null], 'owner_id'],
        'source missing' => [['source' => null], 'source'],
        'invalid date' => [['next_action_date' => '2027-02-30'], 'next_action_date'],
        'date needs action' => [['next_action' => ''], 'next_action'],
        'bad request key' => [['request_key' => 'x'], 'request_key'],
    ]);

    it('rejects newly selected inactive options, including archived staff', function () {
        User::whereKey(1)->update(['active' => false]);
        Broker::whereKey(1)->update(['active' => false]);
        Service::whereKey(4)->update(['active' => false]);
        $input = intakeFixture();
        $this->post('/leads', $input)->assertSessionHasErrors('broker_id');
        $this->post('/leads', [...$input, 'source' => 'direct'])->assertSessionHasErrors('service_id');
        $this->post('/leads', [...$input, 'source' => 'direct', 'service_id' => null])->assertSessionHasErrors('owner_id');
        $this->assertDatabaseCount('leads', 24);
    });
});

describe('returning people', function () {
    it('matches mixed-case email and normalized phone without matching names or exposing private fields', function () {
        $this->getJson('/leads/matches?email=MAYA%40Example.test&phone=202-555-0102')
            ->assertOk()->assertJsonCount(2, 'contacts')->assertJsonCount(2, 'leads')
            ->assertJsonPath('leads.0.owner', 'Alex')->assertJsonPath('leads.1.referrer', 'Aharon')
            ->assertJsonMissingPath('leads.1.note');
        $this->getJson('/leads/matches?name=Maya')->assertExactJson(['contacts' => [], 'leads' => []]);
    });

    it('requires a deliberate choice between conflicting matches and preserves Maya’s older job', function () {
        $input = [...intakeFixture(), 'name' => 'Maya Torres', 'email' => 'MAYA@example.test', 'phone' => '202.555.0102'];
        $this->post('/leads', $input)->assertSessionHasErrors('contact_id');
        $this->post('/leads', [...$input, 'contact_id' => 4])->assertSessionHasErrors('contact_id');
        $this->post('/leads', [...$input, 'contact_id' => 1])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leads', ['id' => 1, 'walkthrough_key' => 'maya', 'broker_id' => 2, 'stage' => 'Completed', 'note' => null]);
        $this->assertDatabaseHas('leads', ['contact_id' => 1, 'broker_id' => 1, 'stage' => 'New lead', 'walkthrough_key' => 'maya']);
        expect(Contact::findOrFail(1)->phone)->toBe('+1 202 555 0101');
        $this->assertDatabaseCount('contacts', 4);
    });

    it('permits a distinct person to share an email after acknowledgment', function () {
        $this->post('/leads', [...intakeFixture(), 'email' => 'maya@example.test', 'separate' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leads', ['name' => 'Drew Jordan', 'contact_id' => null, 'walkthrough_key' => null]);
    });

    it('does not expose matches or lead writes to a guest', function () {
        auth()->logout();
        $this->getJson('/leads/matches?email=maya%40example.test')->assertUnauthorized();
        $this->post('/leads', intakeFixture())->assertRedirectToRoute('login');
        $this->assertDatabaseCount('leads', 24);
    });
});

describe('lead maintenance', function () {
    it('keeps omitted contact details, clears the date when an action is removed and rejects stale edits', function () {
        $input = intakeFixture();
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $edit = [
            'generation' => $input['generation'], 'version' => 1,
            'name' => 'Drew', 'email' => $lead->email, 'next_action' => null,
        ];
        $this->patch("/leads/{$lead->id}", $edit)->assertSessionHasNoErrors();
        $this->patch("/leads/{$lead->id}", [...$edit, 'name' => 'Old draft'])->assertSessionHasErrors('version');
        $lead->refresh();
        expect($lead->name)->toBe('Drew')
            ->and($lead->phone)->toBe($input['phone'])
            ->and($lead->next_action_date)->toBeNull()
            ->and($lead->events()->count())->toBe(2);
    });

    it('retains original attribution and archived references on edit and refuses a stale reassignment', function () {
        $lead = Lead::findOrFail(4);
        Broker::whereKey(3)->update(['active' => false]);
        Service::whereKey(4)->update(['active' => false]);
        $input = [...intakeFixture(), 'version' => 1, 'creator_id' => 1, 'stage' => 'Completed'];
        $this->patch('/leads/4', $input)->assertSessionHasNoErrors();
        $this->patch('/leads/4/owner', $input)->assertSessionHasErrors('version');

        $lead->refresh();
        expect($lead->creator->name)->toBe('Sam')
            ->and($lead->owner->name)->toBe('Sam')
            ->and($lead->broker->name)->toBe('Chaim Herman')
            ->and($lead->stage)->toBe('New lead')
            ->and($lead->contact_id)->toBe(4)
            ->and($lead->name)->toBe('Drew Jordan')
            ->and($lead->events()->where('type', 'updated')->sole()->changes['Name']['old'])->toBe('Rae Lin');
    });

    it('parks with confirmation and a reason, then restores with a fresh next action', function () {
        $input = intakeFixture();
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $url = "/leads/{$lead->id}";
        $payload = ['version' => 1, 'generation' => $input['generation']];
        $this->post($url.'/park', $payload)->assertSessionHasErrors(['park_reason', 'confirmed']);
        $this->post('/leads/1/park', $payload + ['park_reason' => 'Unavailable', 'confirmed' => true])
            ->assertSessionHasErrors('park_reason');
        $this->post($url.'/park', $payload + ['park_reason' => 'Unavailable', 'confirmed' => true])
            ->assertRedirect($url);
        $lead->refresh();
        expect($lead->next_action)->toBe('Call Drew')
            ->and($lead->parked_at)->not->toBeNull();
        $payload['version'] = 2;
        $this->post($url.'/restore', $payload)->assertSessionHasErrors('next_action');
        $this->post($url.'/restore', $payload + ['next_action' => 'Check in', 'next_action_date' => '2027-01-14'])
            ->assertSessionHasErrors('next_action_date');
        $this->post($url.'/restore', $payload + ['next_action' => 'Check in'])->assertRedirect($url);

        $lead->refresh();
        expect($lead->next_action)->toBe('Check in')
            ->and($lead->next_action_date->toDateString())->toBe('2027-01-15')
            ->and($lead->nextTask->subject)->toBe('Check in')
            ->and($lead->park_reason)->toBeNull()
            ->and($lead->parked_at)->toBeNull()
            ->and($lead->stage)->toBe('New lead')
            ->and($lead->events()->orderBy('id')->pluck('type')->all())->toBe(['created', 'parked', 'restored']);
    });
});

it('schedules one assigned call at intake and projects it into follow-ups even after a retry', function (): void {
    $data = array_replace(intakeFixture(), ['next_action_type' => 'call', 'next_action_date' => null, 'due_at' => '2027-01-15T14:30', 'assignee_id' => 2]);
    $before = $this->get('/')->inertiaProps('work.today.count');
    $this->post('/leads', $data)->assertSessionHasNoErrors();
    $this->post('/leads', $data)->assertSessionHasNoErrors();
    $lead = Lead::where('request_key', $data['request_key'])->sole();
    $task = $lead->tasks()->sole();
    expect($task->kind)->toBe('call')->and($task->assignee_id)->toBe(2)->and($task->due_at->toISOString())->toBe('2027-01-15T19:30:00.000000Z');
    expect($lead->next_action)->toBe('Call Drew')->and($lead->next_action_date->toDateString())->toBe('2027-01-15');
    expect($lead->owner_id)->toBe(1);
    expect($this->get('/')->inertiaProps('work.today.count'))->toBe($before + 1);
    $rows = $this->get('/calls?view=followups&staff=2&due=today')->inertiaProps('rows');
    expect(collect($rows)->where('lead.id', $lead->id))->toHaveCount(1);
    expect(ActivityQueue::coldCalls()->whereKey($lead)->exists())->toBeFalse();
});

it('keeps task and no-action intake distinct without guessing from the title', function (): void {
    $data = intakeFixture();
    $this->post('/leads', $data)->assertSessionHasNoErrors();
    expect(Lead::where('request_key', $data['request_key'])->sole()->tasks()->sole()->kind)->toBe('task');
    $this->post('/leads', array_replace(intakeFixture(), ['email' => 'blank@example.test', 'phone' => null, 'next_action' => null, 'next_action_date' => null]))->assertSessionHasNoErrors();
    expect(Lead::whereEmail('blank@example.test')->sole()->tasks()->count())->toBe(0);
});

it('rolls back an invalid scheduled call and its inquiry', function (array $input, string $key): void {
    $data = array_replace(intakeFixture(), ['next_action_type' => 'call', 'next_action_date' => null, 'due_at' => '2027-01-15T14:30', 'assignee_id' => 2], $input);
    $this->postJson('/leads', $data)->assertUnprocessable()->assertJsonValidationErrors($key);
    expect(Lead::where('request_key', $data['request_key'])->exists())->toBeFalse();
})->with([
    [['phone' => null], 'phone'], [['due_at' => '2027-03-14T02:30'], 'due_at'], [['due_at' => '2027-11-07T01:30'], 'due_at'],
    [['due_at' => '2027-01-15T10:00'], 'due_at'], [['assignee_id' => 99999], 'assignee_id'], [['due_at' => null], 'due_at'],
    [['next_action_type' => 'wrong'], 'next_action_type'],
]);
