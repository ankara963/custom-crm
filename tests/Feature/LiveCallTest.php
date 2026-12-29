<?php

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityQueue;
use App\Support\CallHistory;
use App\Support\DemoDataset;
use App\Support\Outreach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Fakes\CallProvider;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
    $this->provider = new CallProvider;
    app()->instance(CallProvider::class, $this->provider);
    config(['calling.adapter' => CallProvider::class, 'calling.account' => 'qa', 'calling.webhook_secret' => 'test-only']);
});

function dialInput(array $input = []): array
{
    return $input + ['generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid()];
}

function dialStart(int $lead = 3, array $input = []): array
{
    return dialInput($input + ['outreach_version' => Outreach::for(Lead::findOrFail($lead))['version']]);
}

function providerEvent(LiveCall $call, string $state, array $input = [], int $age = 0): TestResponse
{
    $data = $input + [
        'account' => 'qa', 'call_key' => $call->call_key, 'provider_id' => 'fake-'.$call->call_key,
        'state' => $state, 'occurred_at' => now()->utc()->toISOString(),
    ];
    $timestamp = (string) (now()->timestamp - $age);

    return test()->postJson('/webhooks/calls', $data, [
        'X-Call-Timestamp' => $timestamp,
        'X-Call-Signature' => hash_hmac('sha256', $timestamp.'.'.json_encode($data), 'test-only'),
    ]);
}

it('logs a missed call once, consumes only its queue item and schedules one editable callback', function (): void {
    $this->travelTo(now()->utc()->setDate(2026, 11, 25)->setTime(11, 10));
    $data = dialStart(3, ['task_id' => 1, 'revision' => 1]);
    $start = $this->postJson('/leads/3/calls', $data)->assertOk()
        ->assertJsonPath('call.state', 'ringing')->assertJsonPath('call.actor.name', 'Sam')
        ->assertJsonPath('call.deal_id', 3)->assertJsonPath('call.recipient', 'Jo Park')
        ->assertJsonPath('call.phone', '+1 202 555 0103')->assertJsonPath('call.can_end', true)
        ->assertJsonMissingPath('call.provider_id')->assertJsonMissingPath('call.call_key');
    $call = LiveCall::sole();
    expect($call->started_at->equalTo(now()))->toBeTrue();
    $this->postJson('/leads/3/calls', $data)->assertExactJson($start->json());
    $this->postJson('/leads/3/calls', dialStart())->assertJsonValidationErrors('call');
    $this->postJson('/leads/4/calls', dialStart(4))->assertJsonValidationErrors('call');
    $this->postJson('/leads/3/previews/start', dialInput())->assertJsonValidationErrors('session_id');
    $this->postJson('/leads/3/tasks/1/reschedule', dialInput(['revision' => 1, 'due_at' => '2027-01-17T11:00']))
        ->assertJsonValidationErrors('revision');
    $this->postJson("/calls/{$call->id}/follow-up", dialInput(['notes' => 'Too early']))->assertJsonValidationErrors('call');
    $this->get('/calls?due=today')->assertInertia(fn ($page) => $page->where('rows.0.live_call.state', 'ringing'));
    providerEvent($call, 'no_answer')->assertNoContent();
    expect(Task::findOrFail(1)->state)->toBe('completed')->and($this->provider->starts)->toBe(1);
    $this->get('/calls?due=today')->assertInertia(fn ($page) => $page->where('total', 0));

    $this->getJson("/calls/{$call->id}")->assertJsonPath('call.can_schedule', true);
    $follow = dialInput(['notes' => 'Call again tomorrow', 'callback' => true, 'due_at' => '2027-01-16T10:00', 'assignee_id' => 2]);
    $url = "/calls/{$call->id}/follow-up";
    $this->postJson($url, ['due_at' => '2027-01-15T11:00'] + $follow)->assertJsonValidationErrors('due_at');
    $id = $this->postJson($url, $follow)->assertOk()->json('call.callback_task_id');
    $this->postJson($url, $follow)->assertOk()->assertJsonPath('call.callback_task_id', $id)->assertJsonPath('call.can_schedule', false);
    $this->postJson($url, dialInput() + $follow)->assertJsonValidationErrors('call');
    providerEvent($call, 'no_answer')->assertNoContent();
    providerEvent($call, 'connected')->assertNoContent();
    $this->postJson('/leads/3/calls', $data)->assertJsonPath('call.outcome', 'No answer');
    $this->get('/calls?due=future')->assertInertia(fn ($page) => $page
        ->where('total', 1)->where('rows.0.previous.origin', 'dialer')->where('rows.0.previous.outcome', 'No answer')
        ->where('rows.0.previous.participant.name', 'Sam')->where('rows.0.task.id', $id));
    $reschedule = dialInput(['revision' => 1, 'due_at' => '2027-01-17T11:00']);
    $this->postJson("/leads/3/tasks/{$id}/reschedule", $reschedule)->assertOk();
    $this->postJson("/leads/3/tasks/{$id}/reschedule", $reschedule)->assertOk();
    $next = Task::where('lead_id', 3)->where('kind', 'call')->where('state', 'open')->sole();
    expect($next->id)->toBe($id)->and($next->revision)->toBe(2)
        ->and($next->due_at->toDateTimeString())->toBe('2027-01-17 16:00:00');
    $history = CallHistory::forRecord(Lead::findOrFail(3));
    expect($history)->toHaveCount(1)->and($history[0]['changes']['Outcome'])->toBe('No answer')
        ->and($history[0]['changes']['Note'])->toBe('Call again tomorrow')
        ->and($history[0]['actor_id'])->toBe(2)
        ->and(CallHistory::forRecord(Contact::findOrFail(3))[0]['id'])->toBe($history[0]['id'])
        ->and(CallHistory::forRecord(Contact::findOrFail(2)))->toBeEmpty()
        ->and($this->provider->starts)->toBe(1);
    $this->assertDatabaseCount('live_calls', 1)->assertDatabaseCount('interactions', 0);
});

it('keeps a connected cold call on its inquiry and customer across conversion without a duplicate hang-up', function (): void {
    $lead = Lead::findOrFail(5);
    $this->postJson('/leads/5/calls', dialStart(5, ['cold' => true]))->assertOk();
    $call = LiveCall::sole();
    expect($call->contact_id)->toBeNull()->and($call->deal_id)->toBeNull();
    $this->postJson('/leads/5/tasks', dialInput([
        'cold' => true, 'subject' => 'Duplicate attempt', 'kind' => 'call',
        'due_at' => '2027-01-15T14:00', 'assignee_id' => 2,
    ]))->assertJsonValidationErrors('revision');
    providerEvent($call, 'connected')->assertNoContent();
    providerEvent($call, 'ringing')->assertNoContent();
    providerEvent($call, 'busy')->assertNoContent();
    $this->getJson("/calls/{$call->id}")->assertJsonPath('call.state', 'connected');
    $end = dialInput();
    $this->postJson("/calls/{$call->id}/end", $end)->assertOk()->assertJsonPath('call.state', 'completed');
    $this->postJson("/calls/{$call->id}/end", $end)->assertOk()->assertJsonPath('call.can_end', false);
    $this->postJson("/calls/{$call->id}/end", dialInput())->assertOk();
    providerEvent($call, 'completed')->assertNoContent();
    $this->postJson("/calls/{$call->id}/follow-up", dialInput(['notes' => 'Reached customer']))->assertOk();
    expect(ActivityQueue::coldCalls()->whereKey(5)->exists())->toBeFalse()
        ->and($this->provider->ends)->toBe(1)
        ->and(CallHistory::forRecord($lead))->toHaveCount(1)
        ->and(CallHistory::forRecord(Contact::findOrFail(4)))->toBeEmpty();
    $lead->update(['contact_id' => 4, 'converted_at' => now()]);
    expect(CallHistory::forRecord(Contact::findOrFail(4)))->toHaveCount(1)
        ->and($call->refresh()->connected_at)->not->toBeNull()->and($call->ended_at)->not->toBeNull();
    $this->postJson('/leads/5/calls', dialStart(5, ['cold' => true]))->assertJsonValidationErrors('cold');
});

it('reconciles an unknown provider result without retrying the outbound request', function (string $state): void {
    $this->provider->timeout = true;
    $data = dialStart();
    $this->postJson('/leads/3/calls', $data)->assertOk()->assertJsonPath('call.state', 'unknown')
        ->assertJsonPath('call.can_end', false);
    $this->postJson('/leads/3/calls', $data)->assertJsonPath('call.state', 'unknown');
    $this->postJson('/leads/3/calls', dialStart())->assertJsonValidationErrors('call');
    $call = LiveCall::sole();
    providerEvent($call, $state)->assertNoContent();
    providerEvent($call, 'ringing')->assertNoContent();
    $this->getJson("/calls/{$call->id}")->assertJsonPath('call.state', $state);
    expect($this->provider->starts)->toBe(1)->and($call->refresh()->ended_at)->not->toBeNull();
})->with(['failed', 'busy']);

it('allows a fresh manual hang-up only after a newer provider event confirms the call is still active', function (string $state): void {
    $this->travelTo(now()->utc()->startOfSecond());
    $this->postJson('/leads/3/calls', dialStart())->assertOk();
    $call = LiveCall::sole();
    providerEvent($call, $state)->assertNoContent();
    $connected = $call->refresh()->connected_at;
    $this->travel(5)->seconds();
    $this->provider->timeout = true;
    $url = "/calls/{$call->id}/end";
    $first = dialInput();
    $this->postJson($url, $first)->assertOk()->assertJsonPath('call.state', 'unknown')->assertJsonPath('call.can_end', false);
    $this->provider->timeout = false;
    providerEvent($call, $state, ['occurred_at' => $call->started_at->toISOString()])->assertNoContent();
    $this->postJson($url, dialInput())->assertJsonPath('call.can_end', false);
    $this->travel(2)->seconds();
    if ($connected) {
        providerEvent($call, 'ringing')->assertNoContent();
        $this->getJson("/calls/{$call->id}")->assertJsonPath('call.can_end', false);
    }
    providerEvent($call, $state)->assertNoContent();
    $this->postJson($url, $first)->assertOk()->assertJsonPath('call.state', $state)->assertJsonPath('call.can_end', true);
    expect($this->provider->ends)->toBe(1);
    expect($call->refresh()->connected_at)->toEqual($connected);
    $this->postJson($url, dialInput())->assertJsonPath('call.state', 'completed')->assertJsonPath('call.can_end', false);
    providerEvent($call, $state)->assertNoContent();
    expect($call->refresh()->state)->toBe('completed');
    expect($this->provider->ends)->toBe(2)->and($this->provider->starts)->toBe(1);
})->with(['ringing', 'connected']);

it('rejects bad signatures, stale timestamps, foreign accounts, invalid state or conflicting provider IDs', function (): void {
    $this->postJson('/leads/4/calls', dialStart(4))->assertOk();
    $call = LiveCall::sole();
    $this->postJson('/webhooks/calls', [])->assertUnauthorized();
    providerEvent($call, 'connected', [], 600)->assertUnauthorized();
    providerEvent($call, 'connected', ['account' => 'other'])->assertForbidden();
    providerEvent($call, 'connected', ['provider_id' => 'foreign-123'])->assertConflict();
    providerEvent($call, 'connected', ['call_key' => (string) Str::uuid()])->assertNotFound();
    providerEvent($call, 'bogus')->assertJsonValidationErrors('state');
    providerEvent($call, 'connected', ['occurred_at' => now()->addDay()->toISOString()])->assertUnprocessable();
    expect($call->refresh()->state)->toBe('ringing');
    providerEvent($call, 'completed')->assertNoContent();
    $this->provider->timeout = true;
    $this->postJson('/leads/4/calls', dialStart(4))->assertOk();
    $other = LiveCall::latest('id')->firstOrFail();
    providerEvent($other, 'connected', ['provider_id' => $call->provider_id])->assertConflict();
    expect($other->refresh()->state)->toBe('unknown');
});

it('requires the assigned rep or admin to start and only the initiating rep to manage a call', function (): void {
    $this->postJson('/leads/1/calls', dialStart(1))->assertForbidden();
    $this->postJson('/leads/3/calls', dialStart(3, ['generation' => (string) Str::uuid()]))->assertJsonValidationErrors('generation');
    $this->postJson('/leads/3/calls', dialStart(3, ['task_id' => 1, 'revision' => 9]))->assertJsonValidationErrors('revision');
    $this->postJson('/leads/4/calls', dialStart(4, ['task_id' => 1, 'revision' => 1]))->assertNotFound();
    Task::findOrFail(1)->update(['assignee_id' => 1]);
    $this->postJson('/leads/3/calls', dialStart(3, ['task_id' => 1, 'revision' => 1]))->assertForbidden();
    $this->actingAs(User::findOrFail(1));
    $this->postJson('/leads/4/calls', dialStart(4))->assertOk();
    $id = LiveCall::sole()->id;
    $this->actingAs(User::findOrFail(2));
    $this->getJson("/calls/{$id}")->assertNotFound();
    $this->postJson("/calls/{$id}/end", dialInput())->assertNotFound();
    $this->postJson("/calls/{$id}/follow-up", dialInput(['notes' => 'Not my call']))->assertNotFound();
    auth()->logout();
    $this->postJson('/leads/4/calls', dialStart(4))->assertUnauthorized();
    expect($this->provider->starts)->toBe(1)->and($this->provider->ends)->toBe(0);
});

it('rechecks the current phone and excludes invalid and restricted numbers from actionable queues', function (): void {
    $data = dialStart(3);
    $contact = Contact::findOrFail(3);
    $contact->update(['phone' => '202-555-0165']);
    $this->postJson('/leads/3/calls', $data)->assertJsonValidationErrors('phone');
    foreach (['123', '1-800-1234567 abc', '1-800-12+34567', null] as $phone) {
        $contact->update(['phone' => $phone]);
        Contact::findOrFail(4)->update(['phone' => $phone]);
        $this->postJson('/leads/3/calls', dialStart())->assertJsonValidationErrors('phone');
        expect((new ActivityQueue('followups', 2))->query()->whereKey(1)->exists())->toBeFalse();
        expect(ActivityQueue::coldCalls()->whereKey(4)->exists())->toBeFalse();
    }
    $contact->forceFill(['phone' => '202-555-0165', 'do_not_contact_at' => now()])->save();
    $this->postJson('/leads/3/calls', dialStart())->assertJsonValidationErrors('outreach');
    expect((new ActivityQueue('followups', 2))->query()->whereKey(1)->exists())->toBeFalse();
    $contact->forceFill(['do_not_contact_at' => null])->save();
    Deal::findOrFail(3)->update(['follow_up_status' => 'declined']);
    $this->postJson('/leads/3/calls', dialStart())->assertJsonValidationErrors('outreach');
    expect($this->provider->starts)->toBe(0);
});

it('keeps events after a reset while protecting reused inquiry and task IDs', function (): void {
    $this->postJson('/leads/3/calls', dialStart(3, ['task_id' => 1, 'revision' => 1]))->assertOk();
    $call = LiveCall::sole();
    app(DemoDataset::class)->reset();
    providerEvent($call, 'no_answer')->assertNoContent();
    $this->getJson("/calls/{$call->id}")->assertNotFound();
    expect(LiveCall::sole()->state)->toBe('no_answer')
        ->and(Task::findOrFail(1)->state)->toBe('open')
        ->and(CallHistory::forRecord(Lead::findOrFail(3)))->toBeEmpty()
        ->and(CallHistory::forRecord(Contact::findOrFail(3)))->toBeEmpty();
});

it('shows one attempt on the correct CRM records and rechecks restrictions before scheduling', function (): void {
    Lead::findOrFail(5)->update(['contact_id' => 3]);
    $this->postJson('/leads/3/calls', dialStart())->assertOk();
    $call = LiveCall::sole();
    $this->actingAs(User::findOrFail(1));
    $this->postJson('/leads/5/calls', dialStart(5))->assertJsonValidationErrors('call');
    foreach (['/leads/3', '/deals/3', '/contacts/3'] as $url) {
        $this->get($url)->assertInertia(fn ($page) => $page->where('auth.canDial', true)
            ->has('providerEvents', 1)->where('providerEvents.0.source_type', 'dialer')
            ->where('providerEvents.0.lead_id', 3)->where('providerEvents.0.deal_id', 3)
            ->where('providerEvents.0.changes.Sender', 'Sam')->where('providerEvents.0.changes.Recipient', 'Jo Park')
            ->where('providerEvents.0.call.can_end', false)->missing('providerEvents.0.call.provider_id'));
    }
    $this->get('/leads/5')->assertInertia(fn ($page) => $page->has('providerEvents', 0));
    providerEvent($call, 'no_answer')->assertNoContent();
    $this->actingAs(User::findOrFail(2));
    $contact = Contact::findOrFail(3);
    $contact->update(['phone' => '202-555-0179']);
    $follow = dialInput(['callback' => true, 'due_at' => '2027-01-16T10:00', 'assignee_id' => 2]);
    $url = "/calls/{$call->id}/follow-up";
    $this->getJson("/calls/{$call->id}")->assertJsonPath('call.can_schedule', false);
    $this->postJson($url, $follow)->assertJsonValidationErrors('phone');
    $contact->forceFill(['do_not_contact_at' => now()])->save();
    $this->postJson($url, $follow)->assertJsonValidationErrors('outreach');
    $this->postJson($url, dialInput(['notes' => 'No further calls']))->assertOk()
        ->assertJsonPath('call.callback_task_id', null);
    $this->get('/contacts/3')->assertInertia(fn ($page) => $page->has('providerEvents', 1)
        ->where('providerEvents.0.changes.Note', 'No further calls'));
});

it('never substitutes the simulator for an unconfigured provider', function (): void {
    config(['calling.adapter' => null]);
    $this->postJson('/leads/4/calls', dialStart(4))->assertStatus(503);
    $this->postJson('/webhooks/calls')->assertStatus(503);
    $this->assertDatabaseCount('live_calls', 0)->assertDatabaseCount('demo_calls', 0);
    $this->postJson('/leads/4/previews/start', dialInput())->assertOk();
    config(['calling.adapter' => CallProvider::class]);
    $this->postJson('/leads/4/calls', dialStart(4))->assertJsonValidationErrors('call');
    expect($this->provider->starts)->toBe(0);
});

it('keeps an active call reachable when its row leaves the queue without exposing it to another rep', function (): void {
    $this->postJson('/leads/3/calls', dialStart(3, ['task_id' => 1, 'revision' => 1]))->assertOk();
    $call = LiveCall::sole();
    Contact::findOrFail(3)->forceFill(['do_not_contact_at' => now()])->save();
    $this->get('/calls?due=today')->assertInertia(fn ($page) => $page->where('total', 0)
        ->where('activeCall.id', $call->id)->where('activeCall.can_end', true)->missing('activeCall.provider_id'));
    $this->actingAs(User::findOrFail(1))->get('/calls')->assertInertia(fn ($page) => $page->where('activeCall', null));
    $this->actingAs(User::findOrFail(2))->postJson("/calls/{$call->id}/end", dialInput())->assertOk();
    $this->getJson("/calls/{$call->id}")->assertJsonPath('call.can_schedule', false);
    $this->get('/calls')->assertInertia(fn ($page) => $page->where('activeCall', null));
    expect($this->provider->starts)->toBe(1)->and($this->provider->ends)->toBe(1);
});

it('blocks parallel live, preview and cold queue actions on a second inquiry after conversion', function (): void {
    $this->postJson('/leads/5/calls', dialStart(5, ['cold' => true]))->assertOk();
    $call = LiveCall::sole();
    Lead::findOrFail(5)->update(['contact_id' => 4, 'converted_at' => now()]);
    $this->actingAs(User::findOrFail(1));
    $this->postJson('/leads/4/calls', dialStart(4))->assertJsonValidationErrors('call');
    $this->postJson('/leads/4/previews/start', dialInput())->assertJsonValidationErrors('session_id');
    $this->postJson('/leads/4/tasks', dialInput([
        'cold' => true, 'subject' => 'Duplicate attempt', 'kind' => 'call',
        'due_at' => '2027-01-15T14:00', 'assignee_id' => 2,
    ]))->assertJsonValidationErrors('revision');
    $this->get('/calls?view=cold&staff=2&sort=desc')->assertInertia(function ($page): void {
        $row = collect($page->toArray()['props']['rows'])->firstWhere('lead.id', 4);
        expect($row['active_elsewhere'])->toBeTrue()->and($row['live_call'])->toBeNull();
    });
    providerEvent($call, 'completed')->assertNoContent();
    $this->postJson('/leads/4/previews/start', dialInput())->assertOk();
    $this->actingAs(User::findOrFail(2))->postJson('/leads/5/calls', dialStart(5))->assertJsonValidationErrors('call');
    expect($this->provider->starts)->toBe(1);
});

it('checks assignment and ambiguity even when the caller omits the callback ID', function (): void {
    $task = Task::findOrFail(1);
    $task->update(['assignee_id' => 1]);
    $this->postJson('/leads/3/calls', dialStart())->assertForbidden();
    $another = $task->replicate(['migration_key']);
    $another->assignee_id = 2;
    $another->save();
    $this->postJson('/leads/3/calls', dialStart())->assertJsonValidationErrors('task_id');
    $this->postJson('/leads/3/calls', dialStart(3, ['task_id' => $another->id, 'revision' => $another->revision]))->assertOk();
    expect($this->provider->starts)->toBe(1);
});
