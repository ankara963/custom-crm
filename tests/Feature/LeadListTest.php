<?php

use App\Models\DemoState;
use App\Models\Lead;
use App\Models\PersonalView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['leviosa.now' => '2027-01-15 12:00', 'leviosa.timezone' => 'America/New_York']);
    $this->seed();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->alex = User::where('demo_account', 'alex')->sole();
    $this->saved = [
        'name' => 'My follow-ups',
        'filters' => ['view' => 'mine', 'q' => 'Rae'],
        'columns' => ['name', 'creator'],
        'sort' => 'name',
        'direction' => 'asc',
        'generation' => DemoState::sole()->generation,
    ];
});

it('requires a staff session and uses stable pagination for equal dates', function () {
    $this->get('/leads')->assertRedirect('/login');
    $this->post('/views', $this->saved)->assertRedirect('/login');
    Lead::query()->update(['entered_at' => '2027-01-13 00:00:00']);
    $this->actingAs($this->sam)->get('/leads')->assertInertia(fn (Assert $page) => $page
        ->component('Leads/Index')->where('total', 21)->where('lastPage', 3)
        ->has('leads', 10)->where('leads.0.id', 24)->where('leads.9.id', 15)
        ->missing('leads.0.note')->missing('leads.0.request_hash')
    );
    $second = $this->get('/leads?view=all&per_page=20&page=2&direction=asc')->assertOk();
    expect(array_column($second->inertiaProps('leads'), 'id'))->toBe([21, 22, 23, 24]);

    $this->get('/leads?view=all&per_page=50&sort=name&direction=asc')
        ->assertInertia(fn (Assert $page) => $page->where('leads.0.name', 'Ada Reyes')->has('leads', 24));
});

it('filters by assignment, source, interest and next action, keeping parked work out of open leads', function () {
    $rae = Lead::where('walkthrough_key', 'rae')->sole();
    $rae->update(['next_action' => 'Call', 'next_action_date' => '2027-01-15']);
    $matches = '/leads?view=mine&source=broker&broker=3&owner=2&service=4&action=today';
    $this->actingAs($this->sam)->get($matches)->assertInertia(fn (Assert $page) => $page
        ->where('total', 1)->where('leads.0.name', 'Rae Lin')->where('leads.0.next_action_date', '2027-01-15'));
    $this->actingAs($this->alex)->get($matches)->assertInertia(fn (Assert $page) => $page->where('total', 0));
    $rae->update(['next_action_date' => '2027-01-14']);
    $this->actingAs($this->sam)->get('/leads?action=overdue')->assertInertia(fn (Assert $page) => $page->where('total', 1));
    $rae->update(['parked_at' => now(), 'park_reason' => 'Later']);
    $this->get('/leads')->assertInertia(fn (Assert $page) => $page->where('total', 20));
    $this->get('/leads?view=parked')->assertInertia(fn (Assert $page) => $page
        ->where('total', 1)->where('leads.0.parked', true));
    $this->get('/leads?view=all&action=overdue')->assertInertia(fn (Assert $page) => $page->where('total', 0));
});

it('starts New This Week on local Monday even across a daylight saving change', function () {
    config(['leviosa.now' => '2027-03-13 12:00']);
    foreach (['2027-03-08 04:59:59', '2027-03-08 05:00:00', '2027-03-15 03:59:59', '2027-03-15 04:00:00'] as $i => $utc) {
        Lead::whereKey($i + 1)->update(['entered_at' => $utc]);
    }

    $this->actingAs($this->sam)->get('/leads?view=week')->assertInertia(fn (Assert $page) => $page
        ->where('total', 2)->where('leads.0.id', 3)->where('leads.1.id', 2));
});

it('matches literal names, normalized emails and phone numbers within the selected view only', function () {
    $this->actingAs($this->sam);
    foreach (['MaYa@eXaMpLe.TEST', '+1 (202) 555-0101', 'torres'] as $q) {
        $this->get('/leads?view=all&q='.urlencode($q))->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)->where('leads.0.name', 'Maya Torres'));
    }
    foreach (['/leads?q=maya', '/leads?view=all&q=%25', '/leads?view=all&q=_'] as $url) {
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('total', 0)->where('hasLeads', true));
    }
    Lead::whereKey(1)->update(['is_demo' => false]);
    $this->get('/leads?view=all&q=maya')->assertInertia(fn (Assert $page) => $page->where('total', 0));
});

it('keeps personal views private, restores them across sessions, and lets their creator update or delete them', function () {
    $this->actingAs($this->sam)->post('/views', $this->saved + ['user_id' => $this->alex->id])->assertRedirect();
    $view = PersonalView::sole();
    expect($view->user_id)->toBe($this->sam->id);
    $url = '/leads?saved='.$view->id;
    $edit = '/views/'.$view->id;
    $this->post('/logout')->assertRedirect();
    $this->actingAs($this->alex)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('normalized', true)->where('savedViews', [])->where('criteria.saved', null));
    $this->patch($edit, $this->saved)->assertNotFound();
    $this->delete($edit, $this->saved)->assertNotFound();
    $this->actingAs($this->sam)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('normalized', false)->where('savedViews.0.name', $this->saved['name'])
        ->where('criteria.columns', ['name', 'creator'])->where('criteria.filters.view', 'mine')
        ->where('criteria.direction', 'asc')->where('criteria.sort', 'name')
        ->where('total', 1)->where('leads.0.name', 'Rae Lin'));
    $this->get($url.'&view=mine')->assertInertia(fn (Assert $page) => $page->missing('criteria.filters.q'));
    $this->patch($edit, ['direction' => 'desc'] + $this->saved)->assertRedirect($url);
    expect($view->refresh()->direction)->toBe('desc');
    $this->delete($edit, ['generation' => $this->saved['generation']])->assertRedirect('/leads');
    expect(PersonalView::count())->toBe(0);
});

it('rejects stale and invalid saves, and labels obsolete view settings and invalid page ranges', function () {
    $this->actingAs($this->sam);
    $this->post('/views', ['generation' => 'old'] + $this->saved)->assertSessionHasErrors('generation');
    $this->post('/views', [
        'sort' => 'unknown', 'direction' => 'up', 'columns' => ['name', 'private'],
        'filters' => ['view' => 'deprecated', 'owner' => 9999, 'extra' => 'unsupported'],
    ] + $this->saved)->assertSessionHasErrors(['sort', 'direction', 'columns.1', 'filters', 'filters.owner', 'filters.view']);
    expect(PersonalView::count())->toBe(0);

    $this->post('/views', $this->saved)->assertRedirect();
    $this->post('/views', $this->saved)->assertSessionHasErrors('name');
    $view = PersonalView::sole();
    $view->update(['filters' => ['view' => 'obsolete', 'service' => 9999], 'columns' => ['name', 'old'], 'sort' => 'obsolete']);
    $this->get('/leads?saved='.$view->id.'&page=999&per_page=999')->assertInertia(fn (Assert $page) => $page
        ->where('normalized', true)->where('criteria.columns', ['name'])->where('criteria.filters', ['view' => 'open'])
        ->where('criteria.page', 3)->where('criteria.per_page', 10)->where('criteria.sort', 'entered_at'));
    $this->get('/leads?sort[]=name&columns[]=invalid&owner[]=2&direction[]=asc&q[]=x&per_page[]=99')
        ->assertInertia(fn (Assert $page) => $page->where('normalized', true)->where('total', 21));
});
