<?php

use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\QuoteRow;
use App\Models\Task;
use App\Models\User;
use App\Support\NextAction;
use App\Support\SalesFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->actingAs($this->sam);
    $this->generation = DemoState::sole()->generation;
});

it('imports undated, dated and parked entries once and preserves the original event key', function (): void {
    $rae = Lead::findOrFail(4);
    $rae->update(['next_action' => 'Contact next month', 'next_action_date' => '2027-02-10', 'parked_at' => '2027-01-14 15:00:00']);
    $ada = Lead::findOrFail(5);
    $ada->update(['next_action' => 'Review service']);
    NextAction::migrateEntries();
    NextAction::migrateEntries();
    expect(Task::count())->toBe(16)
        ->and($rae->tasks()->sole()->migration_key)->toBe('intake-4-41')
        ->and($rae->tasks()->sole()->state)->toBe('paused')
        ->and($rae->tasks()->sole()->due_at->format('Y-m-d H:i'))->toBe('2027-02-10 22:00')
        ->and($ada->tasks()->sole()->due_at->format('Y-m-d H:i'))->toBe('2027-01-03 22:00');
});

it('seeds three jobs and restores all linked rows, callbacks and receipts twice', function (): void {
    $snapshot = fn () => collect([Deal::class, Quote::class, QuoteRow::class, Task::class])->map(fn ($model) => $model::orderBy('id')->get()->toArray())->all();
    $expected = $snapshot();
    expect(array_map('count', $expected))->toBe([3, 3, 6, 14]);
    SalesFixtures::import();
    expect($snapshot())->toEqual($expected);
    $fields = ['generation' => $this->generation, 'request_key' => Str::uuid()->toString(), 'kind' => 'call', 'task_id' => 1, 'revision' => 1,
        'direction' => 'outbound', 'participant_id' => 2, 'outcome' => 'No answer', 'occurred_at' => '2027-01-15T10:00',
        'next' => 'callback', 'due_at' => '2027-01-16T10:00', 'assignee_id' => 2];
    $this->postJson('/leads/3/interactions', $fields)->assertOk();
    $this->assertDatabaseCount('action_receipts', 1);
    $this->actingAs(User::findOrFail(1));
    for ($n = 0; $n < 2; $n++) {
        $this->post('/setup/reset', ['confirmation' => 'RESET', 'generation' => DemoState::sole()->generation])->assertSessionHasNoErrors();
        expect($snapshot())->toBe($expected)->and(DB::select('pragma foreign_key_check'))->toBe([]);
        $this->assertDatabaseCount('action_receipts', 0);
        $this->assertDatabaseCount('interactions', 0);
    }
    $this->postJson('/leads/3/interactions', $fields)->assertUnprocessable()->assertJsonValidationErrors('generation');
    expect(DB::table('invoices')->count())->toBe(2)->and(Schema::hasTable('payments'))->toBeFalse();
});

it('derives all Home work counts from the actual filtered queues for both staff', function (): void {
    foreach (User::all() as $user) {
        $home = $this->actingAs($user)->get('/')->assertOk();
        $work = $home->inertiaProps('work');
        expect($work)->toHaveCount(5)->and($work['today']['count'])->toBe($user->id === 2 ? 1 : 0);
        foreach ($work as $item) {
            expect($this->get($item['url'])->assertOk()->inertiaProps('total'))->toBe($item['count']);
        }
    }
});

it('handles lead intake changes and restores only chosen paused calls with a new due instant', function (): void {
    $lead = Lead::findOrFail(4);
    $base = ['generation' => $this->generation];
    $this->patch('/leads/4', $base + ['name' => 'Rae Lin', 'email' => 'rae@example.test', 'version' => 1, 'next_action' => 'Intake', 'next_action_date' => '2027-01-18'])->assertSessionHasNoErrors();
    $general = $lead->tasks()->sole();
    $this->patch('/leads/4', $base + ['name' => 'Rae Lin', 'email' => 'rae@example.test', 'version' => 2, 'next_action' => 'Verify intake', 'next_action_date' => '2027-01-19'])->assertSessionHasNoErrors();
    expect($general->refresh()->subject)->toBe('Verify intake')->and($general->revision)->toBe(2);
    $calls = [];
    foreach (['One', 'Two'] as $subject) {
        $calls[] = $this->postJson('/leads/4/tasks', $base + ['kind' => 'call', 'request_key' => Str::uuid()->toString(), 'subject' => $subject, 'due_at' => '2027-01-17T09:00', 'assignee_id' => 1])->assertOk()->json('task_id');
    }
    $lead->refresh();
    expect($lead->next_action)->toBe('One');
    $this->post('/leads/4/park', $base + ['confirmed' => true, 'park_reason' => 'Try later', 'version' => $lead->version])->assertSessionHasNoErrors();
    expect($lead->tasks()->where('state', 'paused')->count())->toBe(3);
    $fields = $base + ['version' => $lead->refresh()->version, 'next_action' => 'Follow up', 'next_action_date' => '2027-01-20', 'request_key' => Str::uuid()->toString()];
    $this->postJson('/leads/4/restore', $fields + ['resume' => [['id' => 1, 'due_at' => '2027-01-16T10:00']]])->assertUnprocessable()->assertJsonValidationErrors('resume');
    $this->postJson('/leads/4/restore', $fields + ['resume' => [['id' => $calls[1], 'due_at' => '2027-01-13T10:00']]])->assertUnprocessable()->assertJsonValidationErrors('resume');
    $fields['resume'] = [['id' => $calls[1], 'due_at' => '2027-01-16T10:00']];
    for ($i = 0; $i < 2; $i++) {
        $this->post('/leads/4/restore', $fields)->assertSessionHasNoErrors();
    }
    $history = $lead->events()->where('type', 'restored')->sole()->changes;
    expect($history['Next action']['new'])->toBe('Two')
        ->and($history['Action date']['new'])->toBe('2027-01-16')
        ->and($history['New task'])->toContain('Follow up', 'Sam', 'Jan 20')
        ->and($history['Resumed call #'.$calls[1]]['new'])->toContain('Two', 'Alex', 'Jan 16')
        ->and($history['Canceled task #'.$general->id])->toContain('Verify intake', 'Sam');
    expect($lead->refresh()->next_action)->toBe('Two')->and($lead->nextTask->assignee_id)->toBe(1)
        ->and($lead->nextTask->due_at->format('Y-m-d H:i'))->toBe('2027-01-16 15:00')
        ->and($lead->tasks()->where('state', 'open')->count())->toBe(2)
        ->and($lead->tasks()->where('state', 'canceled')->count())->toBe(2)
        ->and($lead->events()->where('type', 'restored')->count())->toBe(1);
});

it('keeps converted leads navigable, stage protected and past job terms read only', function (): void {
    $this->get('/leads?view=converted')->assertInertia(fn (Assert $page) => $page->where('total', 3)->where('leads.0.deal_id', 3)->where('leads.0.contact_id', 3));
    $this->get('/deals/1')->assertInertia(fn (Assert $page) => $page->where('lead.stage', 'Completed')->where('deal.current_quote.amount_cents', 30000)->has('quotes', 1));
    foreach ([1, 2, 3] as $id) {
        $lead = Lead::findOrFail($id);
        $this->patchJson('/leads/'.$id, ['name' => 'Override', 'email' => $lead->email, 'version' => 1, 'stage' => 'Completed', 'generation' => $this->generation])->assertUnprocessable();
        expect($lead->fresh()->name)->toBe($lead->name);
    }
});

it('preserves the edited task due date in history when a different task becomes next', function (): void {
    $base = ['generation' => $this->generation];
    foreach (['2027-01-16T13:00', '2027-01-16T14:00'] as $due) {
        $this->postJson('/leads/4/tasks', $base + ['kind' => 'task', 'request_key' => (string) Str::uuid(), 'subject' => 'Check documents', 'due_at' => $due, 'assignee_id' => 2])->assertOk();
    }
    $lead = Lead::findOrFail(4);
    $edited = $lead->nextTask;
    $data = $base + ['name' => $lead->name, 'email' => $lead->email, 'version' => $lead->version, 'request_key' => (string) Str::uuid(), 'next_action' => 'Check documents', 'next_action_date' => '2027-01-20'];
    $this->patch('/leads/4', $data)->assertSessionHasNoErrors();
    $this->patch('/leads/4', $data)->assertSessionHasNoErrors();
    expect($lead->refresh()->version)->toBe($data['version'] + 1)
        ->and($lead->nextTask->id)->not->toBe($edited->id)
        ->and($lead->events()->where('type', 'updated')->sole()->changes['Task #'.$edited->id]['old'])->toContain('2027-01-16 13:00')
        ->and($lead->events()->where('type', 'updated')->sole()->changes['Task #'.$edited->id]['new'])->toContain('2027-01-20');
});
