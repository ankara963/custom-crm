<?php

use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityQueue;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
});

it('05.C schedules a first call for a referral and shares counts, views and links between Home and queues', function () {
    $sam = auth()->user();
    $generation = DemoState::firstOrFail()->generation;
    $this->post('/leads', [
        'generation' => $generation, 'request_key' => (string) Str::uuid(),
        'source' => 'broker', 'owner_id' => 1, 'broker_id' => 1, 'name' => 'Jay Lee', 'phone' => '202-555-0193',
    ])->assertSessionHasNoErrors();
    $lead = Lead::where('name', 'Jay Lee')->sole();
    $payload = [
        'generation' => $generation, 'request_key' => (string) Str::uuid(), 'kind' => 'call', 'subject' => 'First referral call',
        'assignee_id' => 2, 'cold' => true, 'due_at' => '2027-01-15T14:00',
    ];
    $this->from('/calls?view=cold')->post("/leads/{$lead->id}/tasks", $payload)->assertRedirect('/calls?view=cold')->assertSessionHasNoErrors();

    $views = ['cold', 'followups', 'today', 'tasks', 'overdue'];
    $home = $this->get('/')->assertOk();
    foreach ($views as $view) {
        $summary = ActivityQueue::forUser($view, $sam);
        $home->assertInertia(fn ($page) => $page->where("work.{$view}.count", $summary['count'])
            ->where("work.{$view}.url", $summary['url']));
        $this->get($summary['url'])->assertOk()->assertInertia(fn ($page) => $page
            ->component('Activities')->where('total', $summary['count'])->where('filters.staff', $sam->id));
    }
    $this->get(ActivityQueue::forUser('today', $sam)['url'])->assertInertia(fn ($page) => $page
        ->where('rows.0.lead.name', 'Jo Park')->where('rows.0.task.id', 1)
        ->where('rows.1.lead.name', 'Jay Lee')->where('rows.1.task.assignee.name', 'Sam')
        ->where('rows.1.period', 'today')->where('rows.1.lead.owner.name', 'Alex'));
    $this->get('/calls?staff=1')->assertInertia(fn ($page) => $page->where('total', 0));
});

it('uses local midnight boundaries and stable due-time order including completed work', function () {
    $data = ['lead_id' => 1, 'kind' => 'call', 'subject' => 'Collections callback', 'assignee_id' => 2];
    $past = Task::create($data + ['due_at' => LocalTime::parse('2027-01-14T23:59')]);
    $first = Task::create($data + ['due_at' => LocalTime::parse('2027-01-15T00:00')]);
    $second = Task::create($data + ['due_at' => LocalTime::parse('2027-01-15T00:00')]);
    $last = Task::create($data + ['due_at' => LocalTime::parse('2027-01-15T23:59')]);
    $future = Task::create($data + ['due_at' => LocalTime::parse('2027-01-16T00:00')]);
    $paused = Task::create($data + ['due_at' => $first->due_at, 'state' => 'paused']);
    $this->get('/calls?view=followups&due=today')->assertInertia(fn ($page) => $page
        ->where('total', 4)->where('rows.0.id', $first->id)->where('rows.1.id', $second->id)
        ->where('rows.2.id', 1)->where('rows.3.id', $last->id)->where('rows.0.lead.stage', 'Completed'));
    $this->get('/calls?due=future')->assertInertia(fn ($page) => $page->where('total', 1)->where('rows.0.id', $future->id));
    $this->get('/calls?due=overdue')->assertInertia(fn ($page) => $page->where('total', 1)->where('rows.0.id', $past->id));
    expect((new ActivityQueue('overdue', 2, 'overdue'))->query()->whereKey($past->id)->exists())->toBeTrue()
        ->and((new ActivityQueue('followups', 2))->query()->whereKey($paused->id)->exists())->toBeFalse();
});

it('excludes parked work and missing numbers and filters by caller independently of owner', function () {
    $cold = new ActivityQueue('cold', 2);
    expect($cold->query()->whereKey(4)->exists())->toBeTrue();
    Contact::findOrFail(4)->update(['phone' => null]);
    expect($cold->query()->whereKey(4)->exists())->toBeFalse();
    Lead::whereKey(4)->update(['phone' => null]);
    Contact::findOrFail(4)->update(['phone' => '202-555-0196']);
    expect($cold->query()->whereKey(4)->exists())->toBeTrue();
    Lead::whereKey(4)->update(['contact_id' => null]);
    expect($cold->query()->whereKey(4)->exists())->toBeFalse();

    $call = Task::create(['lead_id' => 4, 'kind' => 'call', 'assignee_id' => 2, 'subject' => 'Test', 'due_at' => LocalTime::parse('2027-01-14T11:30')]);
    $this->patch('/leads/4/owner', [
        'owner_id' => 1, 'generation' => DemoState::firstOrFail()->generation,
        'version' => Lead::findOrFail(4)->version,
    ])->assertSessionHasNoErrors();
    $open = new ActivityQueue('followups', 2);
    expect($open->query()->whereKey($call->id)->exists())->toBeFalse();
    Lead::findOrFail(4)->update(['phone' => '202-555-0196']);
    expect($open->query()->whereKey($call->id)->exists())->toBeTrue();
    Lead::whereKey(4)->update(['parked_at' => now()]);
    expect($open->query()->whereKey($call->id)->exists())->toBeFalse();
});

it('protects queues and activity writes from unauthenticated access', function () {
    auth()->logout();
    $this->get('/tasks')->assertRedirectToRoute('login');
    $this->get('/calls')->assertRedirectToRoute('login');
    $this->postJson('/leads/4/tasks')->assertUnauthorized();
    $this->postJson('/leads/4/interactions')->assertUnauthorized();
});
