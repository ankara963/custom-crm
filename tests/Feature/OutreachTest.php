<?php

use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

function outreachInput(array $values = []): array
{
    return $values + ['generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid()];
}

it('uses the same corrected contact across jobs, queues and previews without rewriting the inquiry', function (int $actor): void {
    $this->actingAs(User::findOrFail($actor));
    $email = 'qa-new@example.test';
    $phone = '+1 202 555 0196';
    Lead::findOrFail(5)->update(['contact_id' => 3]);
    $task = Task::create(['lead_id' => 5, 'assignee_id' => 2, 'kind' => 'task', 'subject' => 'Prepare file', 'due_at' => '2027-01-16 12:00:00']);
    $this->patch('/contacts/3', outreachInput(['version' => 1, 'name' => 'Jo Park', 'email' => $email, 'phone' => $phone]))->assertSessionHasNoErrors();

    foreach (['/leads/3', '/deals/3', '/leads/5'] as $url) {
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->where('lead.outreach.email', $email)->where('lead.outreach.phone', $phone)
            ->where('lead.outreach.phone_conflict', true)->where('lead.outreach.email_conflict', true));
    }
    $this->get('/leads?view=converted&q=qa-new')->assertInertia(fn ($page) => $page
        ->where('total', 1)->where('leads.0.email', $email));
    $this->get('/leads?view=open&q=5550196')->assertInertia(fn ($page) => $page
        ->where('total', 1)->where('leads.0.phone', $phone));
    $this->get('/calls?view=followups&staff=2&due=today')->assertInertia(fn ($page) => $page
        ->where('rows.0.lead.phone', $phone)->where('rows.0.lead.email', $email));
    $tasks = $this->get('/tasks?staff=2')->inertiaProps('rows');
    expect(collect($tasks)->firstWhere('id', $task->id)['lead']['email'])->toBe($email);
    $this->getJson('/leads/3/previews')->assertJsonPath('outreach.email', $email)->assertJsonPath('outreach.phone', $phone);
    $this->get('/leads/6')->assertInertia(fn ($page) => $page->where('lead.outreach.contact_id', null)->where('lead.outreach.email', 'jon.bell@example.test'));
    $this->get('/deals/2')->assertInertia(fn ($page) => $page->where('lead.outreach.email', 'eli@example.test'));
    $this->assertDatabaseHas('leads', ['id' => 3, 'email' => 'jo@example.test', 'phone' => '+1 202 555 0103']);
    Http::assertNothingSent();
})->with([1, 2]);

it('blocks dropped channels on fresh or stale previews and keeps undialable callbacks out of the queue', function (): void {
    $this->actingAs(User::findOrFail(1));
    $draft = $this->postJson('/leads/3/previews/draft', outreachInput(['recipient' => 'jo@example.test', 'subject' => 'Review', 'body' => 'Hello']))->assertOk()->json();
    $jo = Contact::findOrFail(3);
    $jo->update(['email' => null]);
    $this->get('/outlook?lead=3')->assertInertia(fn ($page) => $page->where('recipient', null)->where('outreach.email', null));
    $this->postJson('/leads/3/previews/send', outreachInput($draft))->assertJsonValidationErrors('recipient');
    $jo->update(['email' => 'new@example.test', 'phone' => null]);
    $this->postJson('/leads/3/previews/send', outreachInput($draft))->assertJsonValidationErrors('recipient');
    $this->get('/calls?staff=2&due=today')->assertInertia(fn ($page) => $page->where('total', 0));
    expect(Task::findOrFail(1)->state)->toBe('open');
    $this->postJson('/leads/3/previews/start', outreachInput())->assertJsonValidationErrors('phone');
    $this->postJson('/leads/3/tasks', outreachInput(['kind' => 'call', 'subject' => 'Callback', 'assignee_id' => 2, 'due_at' => '2027-01-16T10:30']))->assertJsonValidationErrors('phone');
    $this->assertDatabaseCount('interactions', 0);
    $this->assertDatabaseCount('demo_calls', 0);
    Http::assertNothingSent();
});

it('shows the performer, recorder and next assignee independently after a callback', function (): void {
    $this->actingAs(User::findOrFail(1));
    $this->postJson('/leads/3/interactions', outreachInput([
        'kind' => 'call', 'task_id' => 1, 'revision' => 1, 'direction' => 'outbound', 'participant_id' => 2,
        'outcome' => 'No answer', 'occurred_at' => '2027-01-15T10:00', 'next' => 'callback',
        'due_at' => '2027-01-16T10:00', 'assignee_id' => 1,
    ]))->assertOk();
    $this->get('/calls?staff=1&due=future')->assertInertia(fn ($page) => $page
        ->where('rows.0.task.assignee.name', 'Alex')->where('rows.0.previous.participant.name', 'Sam')
        ->where('rows.0.previous.recorder.name', 'Alex'));
    $this->get('/leads/3')->assertInertia(fn ($page) => $page
        ->where('lead.interactions.0.participant.name', 'Sam')->where('lead.interactions.0.recorder.name', 'Alex')
        ->where('lead.next_task.assignee.name', 'Alex'));
});

it('stops a stale call panel and only uses a fictional alias for external simulation addresses', function (): void {
    $this->actingAs(User::findOrFail(2));
    $version = $this->getJson('/leads/3/previews')->json('outreach.version');
    Contact::findOrFail(3)->update(['phone' => '+1 202 555 0196', 'email' => 'jo@example.com']);
    $this->postJson('/leads/3/previews/start', outreachInput(['outreach_version' => $version]))
        ->assertJsonValidationErrors('phone');
    $context = $this->getJson('/leads/3/previews')->assertOk()->json();
    expect($context['outreach']['email'])->toBe('jo@example.com');
    expect($context['preview_recipient'])->toEndWith('@example.test');
    $draft = outreachInput(['recipient' => $context['preview_recipient'], 'subject' => 'Review', 'body' => 'Hello']);
    $this->postJson('/leads/3/previews/draft', $draft)->assertOk();
    $this->assertDatabaseCount('demo_calls', 0);
    $this->assertDatabaseHas('email_drafts', ['recipient' => $context['preview_recipient']]);
    Http::assertNothingSent();
});
