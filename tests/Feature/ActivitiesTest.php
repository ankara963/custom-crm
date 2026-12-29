<?php

use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Interaction;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function demoActivity(array $data = []): array
{
    return $data + ['request_key' => (string) Str::uuid(), 'generation' => DemoState::firstOrFail()->generation];
}

function joCallback(array $data = []): array
{
    return demoActivity($data + [
        'kind' => 'call', 'task_id' => 1, 'revision' => 1, 'direction' => 'outbound',
        'outcome' => 'No answer', 'occurred_at' => '2027-01-15T10:30', 'participant_id' => 2,
        'next' => 'callback', 'assignee_id' => 2, 'due_at' => '2027-01-16T10:00',
    ]);
}

beforeEach(function () {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
});

it('05.A rolls back a failed replacement, retries and replays Jo’s call with one future callback', function () {
    $data = joCallback();
    $url = '/leads/3/interactions';
    $now = ActivityQueue::forUser('today', auth()->user());
    $events = LeadEvent::count();
    DB::statement("CREATE TRIGGER reject_replacement BEFORE INSERT ON tasks WHEN NEW.previous_task_id IS NOT NULL BEGIN SELECT RAISE(FAIL, 'fixture'); END");
    $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('save');
    expect(Task::findOrFail(1)->state)->toBe('open')
        ->and(Interaction::where('task_id', 1)->count())->toBe(0)
        ->and(LeadEvent::count())->toBe($events);
    $this->assertDatabaseMissing('action_receipts', ['request_key' => $data['request_key']]);
    DB::statement('DROP TRIGGER reject_replacement');

    $result = $this->postJson($url, $data)->assertOk()->assertJsonPath('task_id', 1)->json();
    $this->postJson($url, $data)->assertOk()->assertExactJson($result);
    $this->postJson($url, [...$data, 'task_id' => null])->assertJsonValidationErrors('request_key');
    $this->postJson($url, [...$data, 'summary' => 'changed'])->assertJsonValidationErrors('request_key');
    $this->postJson($url, joCallback())->assertJsonValidationErrors('revision')->assertJsonFragment(['revision' => [
        'This task changed. Its current state is completed. Last call — No answer, Jan 15, 2027 10:30 am EST. Reload to see the latest work.',
    ]]);
    $lead = Lead::findOrFail(3);
    $open = $lead->tasks()->where('state', 'open')->where('kind', 'call')->sole();
    expect($open->id)->toBe($result['next_task_id'])
        ->and($open->due_at->toDateTimeString())->toBe('2027-01-16 15:00:00')
        ->and($open->previousTask->interaction->id)->toBe($result['interaction_id'])
        ->and($open->previousTask->disposition)->toBe('No answer')
        ->and($open->previousTask->state)->toBe('completed')
        ->and($lead->nextTask->id)->toBe($open->id)
        ->and($lead->stage)->toBe('Pending')
        ->and(Deal::findOrFail(3)->currentQuote->amount_cents)->toBe(60000)
        ->and(LeadEvent::where('action_id', $data['request_key'])->orderBy('id')->pluck('type')->all())
        ->toBe(['call', 'task_completed', 'task_scheduled'])
        ->and(ActivityQueue::forUser('today', auth()->user())['count'])->toBe($now['count'] - 1);
});

it('requires a clear decision after no answer and stops without changing the stage', function () {
    $url = '/leads/3/interactions';
    $this->postJson($url, joCallback(['next' => 'none']))->assertJsonValidationErrors('next');
    $this->postJson($url, joCallback(['next' => 'stop']))->assertJsonValidationErrors('reason');
    $this->postJson($url, joCallback(['assignee_id' => 999]))->assertJsonValidationErrors('assignee_id');
    $this->postJson($url, joCallback(['next' => 'stop', 'reason' => 'Requested no more calls']))
        ->assertOk()->assertJsonPath('next_task_id', null);
    expect(Lead::findOrFail(3)->stage)->toBe('Pending')
        ->and(Task::where('lead_id', 3)->where('state', 'open')->where('kind', 'call')->count())->toBe(0)
        ->and(LeadEvent::where('type', 'call')->sole()->changes['Stop attempts'])->toBe('Requested no more calls');
});

it('05.B distinguishes the recording actor and participant for local interactions and keeps notes separate', function () {
    $base = ['participant_id' => 1, 'direction' => 'inbound', 'occurred_at' => '2027-01-15T09:05', 'recorded_by' => 1, 'origin' => 'provider'];
    $call = demoActivity($base + ['kind' => 'call', 'outcome' => 'Left voicemail']);
    $url = '/leads/4/interactions';
    $this->postJson($url, $call)->assertOk();
    $this->postJson($url, $call)->assertOk();
    $this->postJson($url, demoActivity($base + ['kind' => 'email', 'subject' => 'Times', 'outcome' => 'Replied']))->assertOk();
    $this->postJson($url, demoActivity(['kind' => 'note', 'summary' => '   ']))->assertJsonValidationErrors('summary');
    $this->postJson($url, demoActivity(['kind' => 'note', 'summary' => "Line one\nLine two"]))->assertOk();

    $row = Lead::findOrFail(4)->interactions()->where('kind', 'call')->sole();
    expect($row->participant->name)->toBe('Alex')
        ->and($row->recorder->name)->toBe('Sam')
        ->and($row->origin)->toBe('manual')
        ->and(LeadEvent::where('action_id', $call['request_key'])->sole()->changes)
        ->toMatchArray(['Sender' => $row->lead->contact->name, 'Recipient' => 'Alex', 'Direction' => 'inbound'])
        ->and($row->created_at->toDateTimeString())->toBe('2027-01-15 17:00:00')
        ->and(LeadEvent::where('action_id', $call['request_key'])->sole()->created_at->equalTo($row->created_at))->toBeTrue()
        ->and($row->occurred_at->toDateTimeString())->toBe('2027-01-15 14:05:00')
        ->and(LeadEvent::where('action_id', $call['request_key'])->sole()->source_id)->toBe($row->id)
        ->and(Interaction::where('lead_id', 4)->count())->toBe(3);
});

it('keeps past email participants separate from the recorder after a contact edit', function (string $direction, string $from, string $to): void {
    $contact = Lead::findOrFail(4)->contact;
    $contact->update(['name' => 'Updated customer']);
    $data = demoActivity([
        'kind' => 'email', 'direction' => $direction, 'participant_id' => 1, 'occurred_at' => '2027-01-15T09:05',
        'subject' => 'Schedule', 'outcome' => 'Confirmed', 'origin' => 'simulated', 'sender' => 'Forged sender',
    ]);

    $this->postJson('/leads/4/interactions', $data)->assertOk();
    $contact->update(['name' => 'Later change']);

    $event = LeadEvent::where('type', 'email')->sole();
    expect($event->actor->name)->toBe('Sam');
    expect($event->changes)->toMatchArray([
        'Origin' => 'Manual', 'Direction' => $direction, 'Sender' => $from, 'Recipient' => $to, 'Participant' => 'Alex',
    ]);
})->with([
    'incoming' => ['inbound', 'Updated customer', 'Alex'],
    'outgoing' => ['outbound', 'Alex', 'Updated customer'],
]);

it('rechecks open work, active staff and workspace before saving or replaying', function () {
    $this->postJson('/leads/4/interactions', joCallback())->assertNotFound();
    $this->postJson('/leads/3/tasks/1/complete', demoActivity(['revision' => 1]))->assertJsonValidationErrors('revision');
    User::whereKey(1)->update(['active' => false]);
    $this->postJson('/leads/3/interactions', joCallback(['participant_id' => 1]))->assertJsonValidationErrors('participant_id');
    $this->postJson('/leads/3/interactions', joCallback(['occurred_at' => '2027-01-15T12:01']))->assertJsonValidationErrors('occurred_at');
    $payload = joCallback();
    $this->postJson('/leads/3/interactions', $payload)->assertOk();
    User::whereKey(2)->update(['active' => false]);
    $this->actingAs(User::findOrFail(2))->postJson('/leads/3/interactions', $payload)->assertForbidden();
});

it('checks the first attempt again after another employee logs or schedules a cold call', function (string $first) {
    $log = demoActivity(['kind' => 'call', 'cold' => true, 'participant_id' => 2, 'occurred_at' => '2027-01-15T11:59', 'direction' => 'outbound', 'outcome' => 'Connected']);
    $schedule = demoActivity(['kind' => 'call', 'cold' => true, 'assignee_id' => 2, 'subject' => 'First call', 'due_at' => '2027-01-16T11:00']);
    $this->postJson('/leads/4/'.$first, $first === 'tasks' ? $schedule : $log)->assertOk();
    $this->actingAs(User::findOrFail(1));
    $this->postJson('/leads/4/interactions', $log)->assertJsonValidationErrors('revision');
    $this->postJson('/leads/4/tasks', $schedule)->assertJsonValidationErrors('revision');
    expect(ActivityQueue::coldCalls()->whereKey(4)->exists())->toBeFalse();
})->with(['tasks', 'interactions']);

it('reschedules, reassigns and completes one task with separate revisions and no communication', function () {
    $data = demoActivity(['kind' => 'task', 'subject' => 'Confirm timing', 'assignee_id' => 1, 'due_at' => '2027-01-15T13:00']);
    $result = $this->postJson('/leads/4/tasks', $data)->assertOk()->json();
    $this->postJson('/leads/4/tasks', $data)->assertExactJson($result);
    $task = Task::findOrFail($result['task_id']);
    $url = "/leads/4/tasks/{$task->id}/";
    $this->postJson($url.'reschedule', demoActivity(['revision' => 1, 'due_at' => '2027-01-18T17:00']))->assertOk();
    $this->postJson($url.'complete', demoActivity(['revision' => 1]))->assertJsonValidationErrors('revision');
    $this->postJson($url.'reassign', demoActivity(['revision' => 2, 'assignee_id' => 2, 'subject' => 'Changed']))->assertOk();
    expect($task->refresh()->assignee_id)->toBe(2)
        ->and($task->subject)->toBe('Confirm timing')
        ->and($task->due_at->toDateTimeString())->toBe('2027-01-18 22:00:00')
        ->and(LeadEvent::where('type', 'task_rescheduled')->sole()->changes['Due']['old'])->toContain('1:00 pm');
    $this->postJson($url.'complete', demoActivity(['revision' => 3, 'disposition' => 'Confirmed']))->assertOk();
    expect($task->refresh()->state)->toBe('completed')
        ->and($task->disposition)->toBe('Confirmed')
        ->and(LeadEvent::where('type', 'task_rescheduled')->sole()->changes['Assignee'])->toBe('Alex')
        ->and(LeadEvent::where('type', 'task_completed')->sole()->changes['Assignee'])->toBe('Sam')
        ->and($task->lead->interactions()->count())->toBe(0);
});

it('cancels with a reason and retains the old task', function () {
    $url = '/leads/3/tasks/1/cancel';
    $this->postJson($url, demoActivity(['revision' => 1]))->assertJsonValidationErrors('reason');
    $data = demoActivity(['revision' => 1, 'reason' => 'Already resolved']);
    $this->postJson($url, $data)->assertOk();
    $this->postJson($url, $data)->assertOk();
    expect(Task::findOrFail(1)->state)->toBe('canceled')
        ->and(Task::findOrFail(1)->disposition)->toBe('Already resolved');
});

it('validates the business clock, calendar gaps and repeated local times', function () {
    $data = demoActivity(['kind' => 'call', 'assignee_id' => 2, 'subject' => 'Check in']);
    foreach (['2027-01-15T12:00', '2027-02-31T11:00', '2027-03-14T02:30', '2027-11-07T01:30'] as $date) {
        $this->postJson('/leads/4/tasks', $data + ['due_at' => $date])->assertJsonValidationErrors('due_at');
    }
    $result = $this->postJson('/leads/4/tasks', $data + ['due_at' => '2027-11-07T01:30', 'due_offset' => '-05:00'])->assertOk();
    expect(Task::findOrFail($result->json('task_id'))->due_at->toDateTimeString())->toBe('2027-11-07 06:30:00');
});

it('uses one next action across both kinds and breaks ties by task ID', function () {
    $schedule = ['assignee_id' => 1, 'due_at' => '2027-01-16T10:00'];
    $first = $this->postJson('/leads/4/tasks', demoActivity($schedule + ['kind' => 'task', 'subject' => 'Prepare paperwork']))->assertOk();
    $second = $this->postJson('/leads/4/tasks', demoActivity($schedule + ['kind' => 'call', 'subject' => 'Call Rae']))->assertOk();
    $lead = Lead::findOrFail(4);
    expect($lead->nextTask->id)->toBe($first->json('task_id'))
        ->and($lead->next_action)->toBe('Prepare paperwork');
    $this->postJson('/leads/4/tasks/'.$first->json('task_id').'/complete', demoActivity(['revision' => 1]))->assertOk();
    expect($lead->refresh()->nextTask->id)->toBe($second->json('task_id'))
        ->and($lead->next_action)->toBe('Call Rae')
        ->and($lead->owner_id)->toBe(2)->and($lead->interactions()->count())->toBe(0);
});

it('blocks work on parked inquiries but retains manual notes', function () {
    Lead::whereKey(4)->update(['parked_at' => now(), 'park_reason' => 'No timing yet']);
    $this->postJson('/leads/4/tasks', demoActivity([
        'kind' => 'call', 'subject' => 'Follow up', 'assignee_id' => 1, 'due_at' => '2027-01-16T10:00',
    ]))->assertJsonValidationErrors('revision');
    $this->postJson('/leads/4/interactions', demoActivity(['kind' => 'note', 'summary' => 'No more calls.']))->assertOk();
    expect(Lead::findOrFail(4)->interactions()->sole()->summary)->toBe('No more calls.');
});

it('honors a contact opt-out on every linked call queue and outreach action without hiding service work', function (): void {
    $lead = Lead::findOrFail(3);
    Lead::whereKey(4)->update(['contact_id' => $lead->contact_id]);
    $cold = ActivityQueue::coldCalls();
    expect((clone $cold)->whereKey(4)->exists())->toBeTrue();
    $lead->contact->forceFill(['do_not_contact_at' => now()])->save();
    expect($cold->whereKey(4)->exists())->toBeFalse()
        ->and((new ActivityQueue('followups', null))->query()->whereKey(1)->exists())->toBeFalse();

    $due = ['due_at' => '2027-01-16T10:00', 'assignee_id' => 1];
    $this->postJson('/leads/4/tasks', demoActivity(['kind' => 'call', 'subject' => 'Offer'] + $due))->assertJsonValidationErrors('outreach');
    $this->postJson('/leads/3/tasks/1/reschedule', demoActivity(['revision' => 1] + $due))->assertJsonValidationErrors('outreach');
    $this->postJson('/leads/3/tasks/1/reassign', demoActivity(['revision' => 1] + $due))->assertJsonValidationErrors('outreach');
    $this->postJson('/leads/3/interactions', joCallback(['next' => 'stop', 'reason' => 'No more calls']))->assertJsonValidationErrors('outreach');
    $this->postJson('/leads/3/interactions', joCallback(['direction' => 'inbound', 'task_id' => null]))->assertJsonValidationErrors('outreach');
    $email = ['kind' => 'email', 'subject' => 'Quote', 'outcome' => 'Discussed', 'participant_id' => 1, 'occurred_at' => '2027-01-15T10:30'];
    $this->postJson('/leads/4/interactions', demoActivity(['direction' => 'outbound'] + $email))->assertJsonValidationErrors('outreach');
    $this->assertDatabaseCount('interactions', 0);
    expect(Task::findOrFail(1)->state)->toBe('open');

    $this->postJson('/leads/4/interactions', demoActivity(['direction' => 'inbound'] + $email))->assertOk();
    $this->postJson('/leads/4/interactions', demoActivity(['kind' => 'note', 'summary' => 'Prepare paperwork']))->assertOk();
    $task = $this->postJson('/leads/4/tasks', demoActivity(['kind' => 'task', 'subject' => 'Review files'] + $due))->assertOk()->json('task_id');
    expect((new ActivityQueue('tasks', null))->query()->whereKey($task)->exists())->toBeTrue();
});

it('keeps a postponed callback intact until its business clock deadline and accepts unrelated incoming calls', function (): void {
    Deal::whereKey(3)->update(['follow_up_status' => 'postponed', 'follow_up_at' => '2027-01-16 15:00:00']);
    Task::whereKey(1)->update(['due_at' => '2027-01-16 15:00:00']);
    $queue = new ActivityQueue('followups', 2);
    expect($queue->query()->whereKey(1)->exists())->toBeFalse();
    $this->postJson('/leads/3/tasks/1/cancel', demoActivity(['revision' => 1, 'reason' => 'Clear task']))->assertJsonValidationErrors('outreach');
    $this->postJson('/leads/3/tasks/1/complete', demoActivity(['revision' => 1]))->assertJsonValidationErrors('outreach');
    $incoming = ['direction' => 'inbound', 'outcome' => 'Connected', 'next' => 'none'];
    $this->postJson('/leads/3/interactions', joCallback($incoming))->assertJsonValidationErrors('outreach');
    $this->postJson('/leads/3/interactions', joCallback($incoming + ['task_id' => null]))->assertOk();
    expect(Task::findOrFail(1)->state)->toBe('open');
    config(['leviosa.now' => '2027-01-16 10:00:00']);
    expect($queue->query()->whereKey(1)->exists())->toBeTrue();
    $this->postJson('/leads/3/interactions', joCallback([
        'occurred_at' => '2027-01-16T10:00', 'outcome' => 'Connected', 'next' => 'none',
    ]))->assertOk();
    expect(Task::findOrFail(1)->state)->toBe('completed');
});

it('does not resume a paused call after a customer opts out while parked', function (): void {
    $lead = Lead::findOrFail(4);
    $call = $this->postJson('/leads/4/tasks', demoActivity([
        'kind' => 'call', 'subject' => 'Discuss options', 'assignee_id' => 1, 'due_at' => '2027-01-16T10:00',
    ]))->assertOk()->json('task_id');
    $this->post('/leads/4/park', demoActivity(['confirmed' => true, 'park_reason' => 'Later', 'version' => $lead->refresh()->version]))->assertSessionHasNoErrors();
    $lead->contact->forceFill(['do_not_contact_at' => now()])->save();
    $this->postJson('/leads/4/restore', demoActivity([
        'version' => $lead->refresh()->version, 'next_action' => 'File paperwork',
        'resume' => [['id' => $call, 'due_at' => '2027-01-16T12:00']],
    ]))->assertJsonValidationErrors('outreach');
    expect(Task::findOrFail($call)->state)->toBe('paused');
});

it('keeps a deferred email reminder out of general work and allows completion only when outreach resumes', function (): void {
    Deal::whereKey(3)->update(['follow_up_status' => 'postponed', 'follow_up_at' => '2027-01-16 15:00:00']);
    Task::whereKey(1)->update(['kind' => 'task', 'sales_follow_up' => true, 'due_at' => '2027-01-16 15:00:00']);
    $followups = new ActivityQueue('followups', 2);
    expect($followups->query()->whereKey(1)->exists())->toBeFalse()
        ->and((new ActivityQueue('tasks', 2))->query()->whereKey(1)->exists())->toBeFalse();
    $this->postJson('/leads/3/tasks/1/complete', demoActivity(['revision' => 1]))->assertJsonValidationErrors('outreach');
    config(['leviosa.now' => '2027-01-16 10:00:00']);
    expect($followups->query()->whereKey(1)->exists())->toBeTrue();
    config(['leviosa.now' => '2027-01-17 10:00:00']);
    expect((new ActivityQueue('overdue', 2, 'overdue'))->query()->whereKey(1)->exists())->toBeTrue();
    $this->postJson('/leads/3/tasks/1/complete', demoActivity(['revision' => 1]))->assertOk();
    expect(Task::findOrFail(1)->state)->toBe('completed');
});
