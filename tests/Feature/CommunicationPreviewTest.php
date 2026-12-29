<?php

use App\Models\DemoCall;
use App\Models\DemoState;
use App\Models\EmailDraft;
use App\Models\Interaction;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function previewInput(array $fields = []): array
{
    return $fields + ['generation' => DemoState::sole()->generation, 'request_key' => Str::uuid()->toString()];
}

function previewDraft(array $fields = []): array
{
    return previewInput($fields + ['subject' => 'Schedule review', 'body' => "Review the next step.\nThanks", 'recipient' => 'jo@example.test', 'quote_id' => 3]);
}

beforeEach(function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
});

it('rechecks opt-outs on simulated launch, open calls and saved drafts while preserving incoming replies', function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    $url = '/leads/3/previews';
    $sent = $this->postJson($url.'/draft', previewDraft())->assertOk()->json();
    $this->postJson($url.'/send', previewInput($sent))->assertOk();
    $pending = $this->postJson($url.'/draft', previewDraft())->assertOk()->json();
    $call = ['session_id' => $this->postJson($url.'/start', previewInput())->assertOk()->json('session.id')];
    Lead::findOrFail(3)->contact->forceFill(['do_not_contact_at' => now()])->save();
    $this->getJson($url)->assertJsonPath('outreach.blocked', true)->assertJsonPath('preview_recipient', null)->assertJsonPath('calls', []);
    $this->postJson($url.'/draft', previewDraft($pending))->assertJsonValidationErrors('outreach');
    $this->postJson($url.'/send', previewInput($pending))->assertJsonValidationErrors('outreach');
    $this->postJson($url.'/end', previewInput($call))->assertOk();
    $this->postJson($url.'/finish', previewInput($call + ['outcome' => 'Connected', 'next' => 'none']))->assertJsonValidationErrors('outreach');
    $this->postJson($url.'/cancel', previewInput($call))->assertOk();
    $this->postJson($url.'/start', previewInput())->assertJsonValidationErrors('outreach');
    $this->postJson($url.'/reply', previewInput($sent))->assertOk();
    expect(Interaction::where('direction', 'outbound')->count())->toBe(1)
        ->and(Interaction::where('direction', 'inbound')->count())->toBe(1);
    Mail::assertNothingOutgoing();
    Http::assertNothingSent();
});

it('10.A finishes Jo once, rolls a failed replacement back, then replays the same successful attempt', function (): void {
    $this->freezeTime();
    Mail::fake();
    Queue::fake();
    Http::preventStrayRequests();
    $url = '/leads/3/previews';
    $payload = previewInput(['task_id' => 1, 'revision' => 1]);
    $start = $this->postJson($url.'/start', $payload)->assertOk()->json('session');
    $this->postJson($url.'/start', $payload)->assertOk()->assertJsonPath('session.id', $start['id']);
    $this->travel(42)->seconds();
    $this->getJson($url)->assertOk()->assertJsonPath('session.elapsed', 42)->assertJsonPath('deal.id', 3);
    $key = ['session_id' => $start['id']];
    $data = previewInput($key + ['outcome' => 'No answer', 'summary' => 'Try tomorrow', 'next' => 'callback', 'assignee_id' => 2, 'due_at' => '2027-01-16T10:00']);
    $this->postJson($url.'/finish', $data)->assertJsonValidationErrors('session_id');
    $this->postJson($url.'/end', previewInput($key))->assertOk()->assertJsonPath('session.state', 'ended')->assertJsonPath('session.elapsed', 42);
    config(['leviosa.now' => '2027-01-15 12:10:00']);
    $this->postJson($url.'/finish', previewInput($key + ['outcome' => 'No answer', 'next' => 'none']))->assertJsonValidationErrors('next');
    $this->postJson($url.'/finish', previewInput($key + ['outcome' => 'No answer', 'next' => 'stop']))->assertJsonValidationErrors('reason');
    $this->postJson($url.'/finish', $data + ['simulate_failure' => true])->assertJsonValidationErrors('save');
    expect(Task::findOrFail(1)->state)->toBe('open')
        ->and(DemoCall::sole()->state)->toBe('ended')
        ->and(Interaction::count())->toBe(0)
        ->and(LeadEvent::where('action_id', $data['request_key'])->exists())->toBeFalse();
    $this->assertDatabaseMissing('action_receipts', ['request_key' => $data['request_key']]);
    $result = $this->postJson($url.'/finish', $data)->assertOk()->json();
    $this->postJson($url.'/finish', $data)->assertOk()->assertExactJson($result);
    $this->postJson($url.'/finish', ['summary' => 'different'] + $data)->assertJsonValidationErrors('request_key');
    $this->postJson($url.'/finish', ['request_key' => Str::uuid()->toString()] + $data)->assertJsonValidationErrors('session_id');
    $session = DemoCall::sole();
    expect($session->state)->toBe('finished')
        ->and($session->duration_seconds)->toBe(42)
        ->and($session->actor_id)->toBe(2)
        ->and($session->started_at->toDateTimeString())->toBe('2027-01-15 17:00:00')
        ->and($session->ended_at->toDateTimeString())->toBe('2027-01-15 17:00:00')
        ->and($session->interaction->id)->toBe($result['interaction_id'])
        ->and($session->interaction->origin)->toBe('simulated')
        ->and($session->interaction->occurred_at->toDateTimeString())->toBe('2027-01-15 17:00:00')
        ->and($session->interaction->created_at->toDateTimeString())->toBe('2027-01-15 17:10:00')
        ->and(LeadEvent::where('type', 'call')->sole()->changes['Duration'])->toBe('42 seconds')
        ->and(Interaction::count())->toBe(1)
        ->and(Task::findOrFail(1)->state)->toBe('completed')
        ->and($session->lead->tasks()->where('state', 'open')->sole()->previous_task_id)->toBe(1)
        ->and(ActivityQueue::forUser('today', auth()->user())['count'])->toBe(0);
    $this->get('/calls?due=future')->assertOk()->assertInertia(fn ($page) => $page->where('rows.0.previous.origin', 'simulated'));
    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('10.C enforces one recoverable preview per employee and allows cancellation or expiry without an attempt', function (): void {
    $this->freezeTime();
    $url = '/leads/4/previews';
    $this->getJson($url)->assertOk()->assertJsonPath('deal', null)->assertJsonCount(0, 'quotes');
    $start = $this->postJson($url.'/start', previewInput(['cold' => true]))->assertOk()->json('session');
    $this->postJson('/leads/3/previews/start', previewInput())->assertJsonValidationErrors('session_id');
    $this->getJson('/leads/3/previews')->assertJsonPath('session.name', 'Rae Lin');
    $fields = previewInput(['session_id' => $start['id']]);
    $this->postJson('/leads/3/previews/cancel', $fields)->assertNotFound();
    $this->actingAs(User::findOrFail(1))->postJson($url.'/cancel', $fields)->assertNotFound();
    $this->postJson('/leads/3/previews/start', previewInput())->assertOk();
    $this->actingAs(User::findOrFail(2))->postJson($url.'/cancel', $fields)->assertOk();
    $this->postJson($url.'/cancel', $fields)->assertOk();
    $new = $this->postJson($url.'/start', previewInput(['cold' => true]))->assertOk()->json('session');
    $this->travel(31)->minutes();
    $this->postJson($url.'/end', previewInput(['session_id' => $new['id']]))->assertJsonValidationErrors('session_id');
    $this->getJson($url)->assertJsonPath('session', null);
    $this->postJson($url.'/start', previewInput(['cold' => true]))->assertOk();
    expect(DemoCall::where('state', 'canceled')->count())->toBe(1)
        ->and(DemoCall::where('state', 'expired')->count())->toBe(1)
        ->and(ActivityQueue::coldCalls()->whereKey(4)->exists())->toBeTrue()
        ->and(Interaction::count())->toBe(0);
});

it('refuses a stale callback, a mismatched task and a cold first call superseded by another employee', function (): void {
    $url = '/leads/3/previews';
    $this->postJson('/leads/4/previews/start', previewInput(['task_id' => 1, 'revision' => 1]))->assertNotFound();
    $this->postJson($url.'/start', previewInput(['task_id' => 1, 'revision' => 9]))->assertJsonValidationErrors('revision');
    $start = $this->postJson($url.'/start', previewInput(['task_id' => 1, 'revision' => 1]))->assertOk()->json('session');
    $key = ['session_id' => $start['id']];
    $this->postJson($url.'/end', previewInput($key))->assertOk();
    $this->postJson('/leads/3/tasks/1/reschedule', previewInput(['revision' => 1, 'due_at' => '2027-01-16T14:00']))->assertOk();
    $this->postJson($url.'/finish', previewInput($key + ['outcome' => 'Busy', 'next' => 'none']))->assertJsonValidationErrors('revision');
    $this->postJson($url.'/cancel', previewInput($key))->assertOk();
    $url = '/leads/4/previews';
    $start = $this->postJson($url.'/start', previewInput(['cold' => true]))->assertOk()->json('session');
    $key = ['session_id' => $start['id']];
    $this->postJson($url.'/end', previewInput($key))->assertOk();
    $this->actingAs(User::findOrFail(1))->postJson('/leads/4/tasks', previewInput(['kind' => 'call', 'assignee_id' => 1, 'due_at' => '2027-01-16T14:00', 'subject' => 'Call Rae']))->assertOk();
    $this->actingAs(User::findOrFail(2))->postJson($url.'/finish', previewInput($key + ['outcome' => 'Busy', 'next' => 'none']))->assertJsonValidationErrors('revision');
    expect(Interaction::count())->toBe(0);
});

it('10.B saves a private versioned draft and records one outgoing simulation and one incoming example without delivery', function (): void {
    Mail::fake();
    Queue::fake();
    Http::preventStrayRequests();
    $url = '/leads/3/previews';
    $data = previewDraft(['author_id' => 1, 'origin' => 'manual']);
    $events = LeadEvent::count();
    $this->postJson($url.'/draft', $data + ['simulate_failure' => true])->assertJsonValidationErrors('save');
    expect(EmailDraft::count())->toBe(0);
    $saved = $this->postJson($url.'/draft', $data)->assertOk()->assertJsonPath('revision', 1)->json();
    $this->postJson($url.'/draft', $data)->assertOk()->assertExactJson($saved);
    $this->postJson($url.'/draft', previewDraft())->assertJsonValidationErrors('revision');
    $this->actingAs(User::findOrFail(1))->getJson($url)->assertJsonPath('draft', null);
    $this->postJson($url.'/send', previewInput($saved))->assertNotFound();
    $this->actingAs(User::findOrFail(2))->getJson($url)->assertJsonPath('draft.recipient', 'jo@example.test');
    $this->postJson('/leads/4/previews/send', previewInput($saved))->assertNotFound();
    $this->postJson($url.'/reply', previewInput($saved))->assertJsonValidationErrors('revision');
    $update = previewDraft($saved + ['subject' => 'Revised']);
    $current = $this->postJson($url.'/draft', $update)->assertOk()->assertJsonPath('revision', 2)->json();
    $this->postJson($url.'/draft', previewDraft($saved))->assertJsonValidationErrors('revision');
    $this->postJson($url.'/send', previewInput($saved))->assertJsonValidationErrors('revision');
    expect(EmailDraft::sole()->subject)->toBe('Revised')
        ->and(EmailDraft::sole()->author_id)->toBe(2)
        ->and(Interaction::count())->toBe(0)
        ->and(LeadEvent::count())->toBe($events);
    $send = previewInput($current);
    $result = $this->postJson($url.'/send', $send)->assertOk()->json();
    $this->postJson($url.'/send', $send)->assertOk()->assertExactJson($result);
    $this->postJson($url.'/send', previewInput($current))->assertJsonValidationErrors('revision');
    $this->getJson($url)->assertJsonPath('draft', null)->assertJsonPath('outgoing.subject', 'Revised');
    $this->postJson($url.'/reply', previewInput($current))->assertOk();
    $this->postJson($url.'/reply', previewInput($current))->assertJsonValidationErrors('revision');
    expect(Interaction::count())->toBe(2)
        ->and(Interaction::where('direction', 'outbound')->sole()->subject)->toBe('Revised')
        ->and(Interaction::where('direction', 'inbound')->sole()->outcome)->toBe('Simulated reply')
        ->and(Interaction::where('origin', 'simulated')->count())->toBe(2)
        ->and(LeadEvent::where('type', 'email')->first()->changes['Origin'])->toBe('Simulated');
    $emails = LeadEvent::where('type', 'email')->orderBy('id')->get();
    expect($emails)->toHaveCount(2);
    expect($emails[0]->changes)->toMatchArray([
        'Origin' => 'Simulated', 'Direction' => 'outbound', 'Sender' => 'Sam', 'Recipient' => 'jo@example.test',
    ]);
    expect($emails[1]->changes)->toMatchArray([
        'Origin' => 'Simulated', 'Direction' => 'inbound', 'Sender' => 'jo@example.test', 'Recipient' => 'Sam',
    ]);
    expect($emails[1]->actor->name)->toBe('Sam');
    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('enforces demo scope, fictional recipients, same-job terms and the current generation', function (): void {
    $url = '/leads/3/previews';
    $this->postJson($url.'/draft', previewDraft(['recipient' => 'not-a-demo@example.com']))->assertJsonValidationErrors('recipient');
    $this->postJson($url.'/draft', previewDraft(['quote_id' => 2]))->assertJsonValidationErrors('quote_id');
    $this->postJson('/leads/4/previews/draft', previewDraft())->assertJsonValidationErrors('quote_id');
    $this->postJson($url.'/draft', previewDraft(['generation' => 'old']))->assertJsonValidationErrors('generation');
    $this->postJson($url.'/draft', previewDraft(['body' => ' ']))->assertJsonValidationErrors('body');
    Lead::findOrFail(4)->update(['parked_at' => now()]);
    $this->postJson('/leads/4/previews/start', previewInput())->assertJsonValidationErrors('save');
    Lead::whereKey(3)->update(['is_demo' => false]);
    $this->getJson($url)->assertNotFound();
    auth()->logout();
    $this->getJson($url)->assertUnauthorized();
    $this->postJson($url.'/start', previewInput())->assertUnauthorized();
    expect(EmailDraft::count())->toBe(0)->and(DemoCall::count())->toBe(0);
});

it('invalidates unsent drafts, interrupted sessions and old command keys on an admin reset', function (): void {
    $url = '/leads/3/previews';
    $draft = $this->postJson($url.'/draft', previewDraft())->assertOk()->json();
    $attempt = previewInput(['task_id' => 1, 'revision' => 1]);
    $id = $this->postJson($url.'/start', $attempt)->assertOk()->json('session.id');
    $this->actingAs(User::findOrFail(1))->post('/setup/reset', [
        'generation' => $attempt['generation'], 'confirmation' => 'RESET',
    ])->assertSessionHasNoErrors();
    $this->actingAs(User::findOrFail(2))->getJson($url)->assertJsonPath('draft', null)->assertJsonPath('session', null);
    $this->postJson($url.'/start', $attempt)->assertJsonValidationErrors('generation');
    $this->postJson($url.'/send', previewInput($draft))->assertNotFound();
    $this->postJson($url.'/end', previewInput(['session_id' => $id]))->assertNotFound();
    $this->assertDatabaseMissing('action_receipts', ['request_key' => $attempt['request_key']]);
    expect(Task::findOrFail(1)->state)->toBe('open')
        ->and(DemoCall::count())->toBe(0)
        ->and(EmailDraft::count())->toBe(0);
});

it('only exposes and accepts preview save failure controls in local and testing environments', function (): void {
    $this->getJson('/leads/3/previews')->assertOk()->assertJsonPath('qa_controls', true);
    config(['app.env' => 'production']);
    $this->getJson('/leads/3/previews')->assertOk()->assertJsonPath('qa_controls', false);
    $this->postJson('/leads/3/previews/draft', previewDraft(['simulate_failure' => true]))
        ->assertUnprocessable()->assertJsonValidationErrors('simulate_failure');
    $this->assertDatabaseCount('email_drafts', 0);
});
