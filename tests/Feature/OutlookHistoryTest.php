<?php

use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\User;
use App\Support\OutlookHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->actingAs(User::findOrFail(1));
    config([
        'services.outlook.url' => 'https://forwarder.test',
        'services.outlook.key' => 'isolated-forwarder-test',
        'services.outlook.mailbox' => 'shared-mailbox',
        'services.outlook.address' => 'shared@example.test',
    ]);
    Http::preventStrayRequests();
    $this->fake = Http::fakeSequence()->push(['value' => []]);
    $this->getJson('/outlook/api/check')->assertOk();
    $this->lead = Lead::findOrFail(3);
    $this->peer = ['emailAddress' => ['address' => 'jo@example.test']];
    $this->linked = [
        'to' => ['jo@example.test'], 'subject' => 'Sensitive title', 'body' => 'Private note',
        'outreach' => ['lead_id' => 3, 'version' => $this->get('/outlook?lead=3')->inertiaProps('outreach.version')],
    ];
});

function historyWrite(array $fields): array
{
    return $fields + ['from' => 'shared@example.test', 'request_key' => (string) Str::uuid(), 'confirmed' => true];
}

function sentHistoryMessage(string $id = 'msg1'): array
{
    $message = Http::recorded(fn (Request $request): bool => $request->method() === 'POST')->last()[0]->data();

    return [
        'id' => $id, 'internetMessageId' => '<'.$id.'@office.test>', 'conversationId' => 'same-thread',
        'sentDateTime' => '2026-12-30T10:00:00Z', 'toRecipients' => [test()->peer],
        'internetMessageHeaders' => $message['message']['internetMessageHeaders'] ?? $message['internetMessageHeaders'],
    ];
}

function inboxHistoryMessage(): array
{
    return [
        'id' => 'mail+1/=', 'internetMessageId' => '<incoming@customer.test>', 'conversationId' => 'same-thread',
        'receivedDateTime' => '2026-12-30T10:04:00Z', 'from' => test()->peer,
        'internetMessageHeaders' => [['name' => 'In-Reply-To', 'value' => '<msg1@office.test>']],
        'subject' => 'Private subject', 'body' => ['content' => 'Secret mail'], 'attachments' => [['contentBytes' => 'Private attachment']],
    ];
}

it('keeps explicit replies in the conversation and rejects reused message identifiers from another sender', function (): void {
    $this->fake->push('', 202);
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
    $reply = inboxHistoryMessage();
    unset($reply['conversationId']);
    $this->fake->push(['value' => [sentHistoryMessage()]])->push(['value' => [$reply]]);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.received', 1);
    $history = app(OutlookHistory::class);
    expect($history->events()->where('direction', 'inbound')->value('conversation_key'))->toBe($history->digest('same-thread'));

    $conflict = ['id' => 'reused', 'from' => ['emailAddress' => ['address' => 'different@example.test']]] + $reply;
    $this->fake->push($conflict)->push($conflict);
    $this->getJson('/outlook/api/message?message_id=reused&with_context=1')
        ->assertOk()->assertJsonPath('data.outreach_conflict', true)->assertJsonMissingPath('data.crm.linked');
    $this->postJson('/outlook/api/context', ['message_id' => 'reused'])->assertConflict()->assertJsonPath('reason', 'link_changed');
    $this->assertDatabaseCount('outlook_events', 2);
});

it('logs one linked send, verifies Sent Items and records the matched inbound reply once in the right job', function (): void {
    $this->fake->push('', 202);
    $fields = historyWrite($this->linked);
    $this->postJson('/outlook/api/send', $fields)->assertOk();
    $this->postJson('/outlook/api/send', $fields)->assertOk();
    Http::assertSentCount(2);
    $events = OutlookHistory::forRecord($this->lead);
    expect($events)->toHaveCount(1)
        ->and($events[0]['changes']['Outcome'])->toBe('Accepted')
        ->and($events[0]['deal_id'])->toBe(3)
        ->and($events[0]['actor']['name'])->toBe('Alex')
        ->and($events[0]['occurred_at'])->toStartWith(now()->utc()->toDateString());
    $sent = sentHistoryMessage();
    $inbox = inboxHistoryMessage();
    $unrelated = ['id' => 'other', 'internetMessageId' => '<other>', 'conversationId' => 'other', 'internetMessageHeaders' => []] + $inbox;
    $wrong = ['id' => 'wrong', 'internetMessageId' => '<wrong>', 'from' => ['emailAddress' => ['address' => 'wrong@example.test']]] + $inbox;
    // Mailbox order can be different from the order of arrival.
    $this->fake->push(['value' => []])->push(['value' => [$inbox]]);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.received', 0);
    for ($i = 0; $i < 2; $i++) {
        $this->fake->push(['value' => [$sent]])->push(['value' => [$unrelated, $wrong, $inbox, $inbox]]);
        $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.sent', 1 - $i)->assertJsonPath('data.received', 1 - $i);
    }
    $events = OutlookHistory::forRecord($this->lead->contact);
    expect($events)->toHaveCount(2)
        ->and($events[0]['changes'])->toMatchArray(['Sender' => 'Jo Park', 'Direction' => 'inbound', 'Origin' => 'Outlook', 'Outcome' => 'Received', 'Recorder' => 'Automatic sync'])
        ->and($events[0]['occurred_at'])->toBe('2026-12-30T10:04:00.000000Z')
        ->and($events[1]['changes']['Outcome'])->toBe('Sent')
        ->and(OutlookHistory::forRecord(Lead::findOrFail(4)))->toBe([]);
    $this->assertDatabaseCount('interactions', 0);
    $this->assertDatabaseCount('outlook_events', 2);
    foreach (['/leads/3', '/deals/3', '/contacts/3'] as $url) {
        $this->get($url)->assertInertia(fn ($page) => $page->has('providerEvents', 2)
            ->where('providerEvents.0.changes.Origin', 'Outlook')
            ->where('providerEvents.0.changes.Sender', 'Jo Park')
            ->where('providerEvents.1.changes.Outcome', 'Sent'))
            ->assertDontSee('Private subject')->assertDontSee('mail+1/=');
    }
    $this->actingAs(User::findOrFail(2))->get('/leads/3')->assertInertia(fn ($page) => $page->has('providerEvents', 0));
    $this->get('/outlook?reply='.$events[0]['source_id'])->assertForbidden();
    $this->actingAs(User::findOrFail(1));
    expect(DB::table('outlook_events')->get()->toJson())->not->toContain('jo@example.test', 'Sensitive title', 'Private note', 'Private subject', 'Secret mail', 'Private attachment', '<incoming@customer.test>');
    $this->get('/outlook?reply='.$events[0]['source_id'])->assertInertia(fn ($page) => $page->where('reply', $inbox['id']));
    $this->fake->push(['id' => 'moved-message'], 201);
    $this->postJson('/outlook/api/move', historyWrite(['message_id' => $inbox['id'], 'destination_id' => 'archive']))->assertOk();
    $inbox['id'] = 'moved-message';
    $this->get('/outlook?reply='.$events[0]['source_id'])->assertInertia(fn ($page) => $page->where('reply', $inbox['id']));
    $this->fake->push($inbox)->push('', 202);
    $this->postJson('/outlook/api/reply', historyWrite(['message_id' => $inbox['id'], 'to' => ['jo@example.test'], 'outreach' => $this->linked['outreach'], 'comment' => 'Thanks']))->assertOk();
    $this->assertDatabaseCount('outlook_events', 3);
    expect(DB::table('outlook_events')->latest('id')->first())->toMatchObject(['outcome' => 'accepted', 'lead_id' => 3, 'actor_id' => 1]);
    Contact::whereKey(3)->update(['do_not_contact_at' => now()]);
    $this->fake->push($inbox);
    $this->postJson('/outlook/api/reply', historyWrite(['message_id' => $inbox['id'], 'to' => ['jo@example.test'], 'outreach' => $this->linked['outreach'], 'comment' => 'Thanks']))->assertConflict()->assertJsonPath('reason', 'outreach_blocked');
    $this->assertDatabaseCount('outlook_events', 3);
});

it('accepts a verified provider message ID when the custom header is absent and follows only approved mailbox pages', function (): void {
    $this->fake->push(['id' => 'msg1'], 202);
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
    $sent = ['internetMessageHeaders' => []] + sentHistoryMessage();
    $inbox = inboxHistoryMessage();
    $this->fake->push(['value' => [], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/me/mailFolders/sentitems/messages?$skiptoken=next'])
        ->push(['value' => [$sent]])->push(['value' => [$inbox]]);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.sent', 1)->assertJsonPath('data.received', 1);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'sentitems/messages?$skiptoken=next'));
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'GET'
        && (str_contains($request->url(), 'subject') || str_contains($request->url(), 'body') || str_contains($request->url(), 'attachments')));
    $this->assertDatabaseCount('outlook_events', 2);
});

it('never records a draft as sent and never assigns an ambiguous contact to a job', function (): void {
    Lead::whereKey(4)->update(['contact_id' => 3]);
    $this->fake->push(['id' => 'draft1'], 201);
    $recipient = ['contact_id' => 3, 'version' => $this->get('/outlook?contact=3')->inertiaProps('outreach.version')];
    $this->postJson('/outlook/api/draft', historyWrite(['outreach' => $recipient] + $this->linked))->assertOk();
    $sent = sentHistoryMessage();
    $this->assertDatabaseCount('outlook_events', 0);
    $draft = ['id' => 'draft1', 'isDraft' => true, 'toRecipients' => [$this->peer]];
    $this->fake->push($draft)->push($draft)->push('', 202)
        ->push(['value' => [$sent]])->push(['value' => []]);
    $review = $this->getJson('/outlook/api/message?message_id=draft1')->assertOk()->json('data.version');
    $this->postJson('/outlook/api/send-draft', historyWrite(['message_id' => 'draft1', 'version' => $review]))->assertOk();
    $this->artisan('outlook:sync')->assertSuccessful();
    expect(OutlookHistory::forRecord($this->lead))->toBe([])
        ->and(OutlookHistory::forRecord($this->lead->contact))->toHaveCount(1)
        ->and(DB::table('outlook_events')->sole())->toMatchObject(['outcome' => 'sent', 'contact_id' => 3, 'lead_id' => null, 'deal_id' => null]);
});

it('leaves a thread shared between jobs unlinked without a unique parent message', function (): void {
    Lead::whereKey(4)->update(['contact_id' => 3]);
    $sent = [];
    foreach ([3, 4] as $id) {
        $this->fake->push('', 202);
        $context = ['lead_id' => $id, 'version' => $this->get('/outlook?lead='.$id)->inertiaProps('outreach.version')];
        $this->postJson('/outlook/api/send', historyWrite(['outreach' => $context] + $this->linked))->assertOk();
        $sent[] = sentHistoryMessage('msg'.$id);
    }
    $this->fake->push(['value' => $sent])->push(['value' => [['internetMessageHeaders' => []] + inboxHistoryMessage()]]);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.received', 0);
    $this->assertDatabaseCount('outlook_events', 2);
});

it('keeps failed and uncertain sends separate, never retries a timeout, and enforces scope and permissions', function (): void {
    $this->fake->push(['error' => 'invalid'], 400)->pushFailedConnection();
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertUnprocessable();
    $pending = historyWrite($this->linked);
    $this->postJson('/outlook/api/send', $pending)->assertStatus(502)->assertJsonPath('uncertain', true);
    $this->postJson('/outlook/api/send', $pending)->assertConflict()->assertJsonPath('uncertain', true);
    Http::assertSentCount(3);
    expect(DB::table('outlook_events')->orderBy('id')->pluck('outcome')->all())->toBe(['failed', 'unknown']);
    $this->actingAs(User::findOrFail(2))->postJson('/outlook/api/sync')->assertForbidden();
    expect(OutlookHistory::forRecord($this->lead))->toBe([]);
    $this->actingAs(User::findOrFail(1));
    config(['services.outlook.mailbox' => 'other']);
    expect(OutlookHistory::forRecord($this->lead))->toBe([]);
    config(['services.outlook.mailbox' => 'shared-mailbox']);
    DemoState::query()->update(['generation' => (string) Str::uuid()]);
    expect(OutlookHistory::forRecord($this->lead))->toBe([]);
    $this->assertDatabaseCount('outlook_events', 2);
});

it('skips contradictory provider identifiers without interrupting the remaining sync', function (): void {
    $sent = [];
    foreach (['first', 'conflict', 'third'] as $id) {
        $this->fake->push('', 202);
        $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
        $sent[] = sentHistoryMessage($id);
    }
    $sent[1]['internetMessageId'] = $sent[0]['internetMessageId'];
    $this->fake->push(['value' => $sent])->push(['value' => []]);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.sent', 2);
    expect(DB::table('outlook_events')->orderBy('id')->pluck('outcome')->all())->toBe(['sent', 'accepted', 'sent']);
});

it('matches a follow-up to an earlier incoming reply, never to a duplicate provider ID or impossible parent', function (): void {
    $this->fake->push('', 202);
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
    $sent = sentHistoryMessage();
    $inbox = inboxHistoryMessage();
    $duplicate = ['internetMessageId' => '<same-graph-item>'] + $inbox;
    $early = ['id' => 'early', 'internetMessageId' => '<early>', 'receivedDateTime' => '2026-12-29T10:04:00Z'] + $inbox;
    $second = [
        'id' => 'second', 'internetMessageId' => '<follow-up>', 'receivedDateTime' => '2026-12-30T11:00:00Z',
        'internetMessageHeaders' => [['name' => 'In-Reply-To', 'value' => $inbox['internetMessageId']]],
    ] + $inbox;
    $this->fake->push(['value' => [$sent]])->push(['value' => [$inbox, $duplicate, $early, $second]]);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.received', 2);
    $events = OutlookHistory::forRecord($this->lead);
    expect($events)->toHaveCount(3)->and($events[0]['occurred_at'])->toBe('2026-12-30T11:00:00.000000Z');
});

it('refuses to reply to a draft and never reaches the provider write', function (): void {
    $this->fake->push(['isDraft' => true] + inboxHistoryMessage())->push('', 202);
    $this->postJson('/outlook/api/reply', historyWrite(['message_id' => inboxHistoryMessage()['id'], 'to' => ['jo@example.test'], 'comment' => 'Reply']))
        ->assertConflict()->assertJsonPath('reason', 'recipient_unverified');
    Http::assertSentCount(2);
});

it('isolates accepted mailbox receipts when the same staff member switches accounts', function (): void {
    $this->fake->push(['id' => 'first-mailbox-draft'], 201)->push(['value' => []]);
    $draft = historyWrite($this->linked);
    $this->postJson('/outlook/api/draft', $draft)->assertOk();
    config(['services.outlook.mailbox' => 'other']);
    $this->getJson('/outlook/api/check')->assertOk();
    $this->postJson('/outlook/api/draft', $draft)->assertConflict()
        ->assertJsonPath('uncertain', true)->assertDontSee('first-mailbox-draft');
    Http::assertSentCount(3);
    $draft = ['id' => 'first-mailbox-draft', 'isDraft' => true, 'toRecipients' => [$this->peer]];
    $this->fake->push($draft)->push($draft)->push('', 202);
    $review = $this->getJson('/outlook/api/message?message_id=first-mailbox-draft')->assertOk()->json('data.version');
    $this->postJson('/outlook/api/send-draft', historyWrite(['message_id' => 'first-mailbox-draft', 'version' => $review]))->assertOk();
    $this->assertDatabaseCount('outlook_events', 0);
});

it('stops a mailbox scan when the forwarder repeats the same continuation page', function (): void {
    $this->fake->push('', 202);
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
    $page = ['value' => [], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/me/mailFolders/sentitems/messages?$skiptoken=same'];
    $this->fake->push($page)->push($page)->push(['value' => []])->push(['value' => []]);
    $this->postJson('/outlook/api/sync')->assertStatus(502)->assertJsonPath('reason', 'invalid_response');
    Http::assertSentCount(4);
});

it('does not attach an explicit send to a job under a different customer', function (): void {
    $this->lead->deal->update(['contact_id' => 2]);
    $this->fake->push('', 202);
    $this->postJson('/outlook/api/send', historyWrite($this->linked))
        ->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    $this->assertDatabaseCount('outlook_events', 0);
    Http::assertSentCount(1);
});

it('leaves contradictory correlation and provider IDs unresolved', function (): void {
    $this->fake->push(['id' => 'known-graph-id'], 202)->push('', 202);
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
    $this->fake->push(['value' => [sentHistoryMessage('known-graph-id')]])->push(['value' => []]);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.sent', 0);
    expect(DB::table('outlook_events')->pluck('outcome')->all())->toBe(['accepted', 'accepted']);
});

it('does not claim a linked draft is safely saved without a provider ID', function (): void {
    $this->fake->push([], 201);
    $draft = historyWrite($this->linked);
    $this->postJson('/outlook/api/draft', $draft)->assertStatus(502)->assertJsonPath('uncertain', true);
    $this->postJson('/outlook/api/draft', $draft)->assertConflict()->assertJsonPath('reason', 'unconfirmed');
    Http::assertSentCount(2);
    $this->assertDatabaseCount('outlook_events', 0);
});

it('keeps contact-only sends separate even for one job, and accepts an explicit matching deal', function (): void {
    $this->fake->push('', 202)->push('', 202);
    $contact = ['contact_id' => 3, 'version' => $this->get('/outlook?contact=3')->inertiaProps('outreach.version')];
    $this->postJson('/outlook/api/send', historyWrite(['outreach' => $contact] + $this->linked))->assertOk();
    expect(DB::table('outlook_events')->sole())->toMatchObject(['lead_id' => null, 'deal_id' => null, 'contact_id' => 3]);
    $this->postJson('/outlook/api/send', historyWrite(['outreach' => $contact + ['deal_id' => 2]] + $this->linked))
        ->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    $event = $this->postJson('/outlook/api/send', historyWrite(['outreach' => $contact + ['deal_id' => 3]] + $this->linked))
        ->assertOk()->json('event_id');
    expect(DB::table('outlook_events')->where('id', $event)->sole())->toMatchObject(['lead_id' => 3, 'deal_id' => 3, 'contact_id' => 3]);
    Http::assertSentCount(3);
});

it('allows an on-demand preview only for a linked record including after opt-out and keeps the last successful sync on failure', function (): void {
    $this->fake->push('', 202);
    $event = $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk()->json('event_id');
    $sent = ['from' => ['emailAddress' => ['address' => 'shared@example.test']], 'body' => ['content' => 'Mail text']] + sentHistoryMessage();
    $this->fake->push(['value' => [$sent]])->push(['value' => []])->push($sent)->push($sent)->pushFailedConnection();
    $stamp = $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.sync.failed', false)->json('data.sync.last_success');
    expect($stamp)->not->toBeNull()->and(OutlookHistory::forRecord($this->lead)[0]['previewable'])->toBeTrue();
    $url = '/outlook/api/message?event_id='.$event;
    $this->getJson($url)->assertUnprocessable();
    $this->getJson($url.'&lead_id=2')->assertNotFound();
    $this->getJson($url.'&contact_id=2')->assertNotFound();
    $this->getJson($url.'&lead_id=3')->assertOk()->assertJsonPath('data.outreach.deal_id', 3)
        ->assertJsonPath('data.body.content', 'Mail text')->assertDontSee('internetMessageHeaders')->assertDontSee('correlation_key');
    Contact::whereKey(3)->update(['do_not_contact_at' => now()]);
    $this->getJson($url.'&contact_id=3')->assertOk()->assertJsonPath('data.outreach.blocked', true)->assertJsonPath('data.body.content', 'Mail text');
    $this->postJson('/outlook/api/sync')->assertStatus(502);
    expect(app(OutlookHistory::class)->syncState())->toMatchArray(['last_success' => $stamp, 'failed' => true]);
    $this->actingAs(User::findOrFail(2))->getJson($url.'&lead_id=3')->assertForbidden();
    config(['services.outlook.mailbox' => 'other']);
    expect(app(OutlookHistory::class)->syncState())->toMatchArray(['last_success' => null, 'failed' => false]);
    $this->actingAs(User::findOrFail(1))->getJson($url.'&lead_id=3')->assertNotFound();
    Http::assertSentCount(7);
});

it('requires fresh reply review if CRM details change after opening a thread', function (): void {
    $this->fake->push('', 202);
    $this->postJson('/outlook/api/send', historyWrite($this->linked))->assertOk();
    $inbox = inboxHistoryMessage();
    $this->fake->push(['value' => [sentHistoryMessage()]])->push(['value' => [$inbox]])->push($inbox)->push($inbox);
    $this->postJson('/outlook/api/sync')->assertOk()->assertJsonPath('data.received', 1);
    $this->getJson('/outlook/api/message?message_id='.rawurlencode($inbox['id']))->assertOk()
        ->assertJsonPath('data.outreach.lead_id', 3)->assertJsonPath('data.destinations', ['jo@example.test']);
    $reply = ['to' => ['jo@example.test'], 'comment' => 'Follow up', 'message_id' => $inbox['id']];
    $this->postJson('/outlook/api/reply', historyWrite($reply))->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    Contact::whereKey(3)->update(['email' => 'changed@example.test']);
    $this->postJson('/outlook/api/reply', historyWrite($reply + ['outreach' => $this->linked['outreach']]))
        ->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/reply'));
});

it('blocks parked lead mail before saving or sending and shows the existing deal on legacy compose', function (): void {
    $this->get('/outlook?lead=3')->assertInertia(fn ($page) => $page->where('outreach.deal_id', 3));
    $lead = Lead::factory()->create(['email' => 'parked@example.test']);
    $fields = ['to' => [$lead->email], 'outreach' => ['lead_id' => $lead->id, 'version' => $this->get('/outlook?lead='.$lead->id)->inertiaProps('outreach.version')]] + $this->linked;
    $lead->update(['parked_at' => now(), 'park_reason' => 'Waiting']);
    $this->get('/outlook?lead='.$lead->id)->assertInertia(fn ($page) => $page->where('outreach.blocked', true)->where('recipient', null));
    foreach (['send', 'draft'] as $operation) {
        $this->postJson('/outlook/api/'.$operation, historyWrite($fields))->assertConflict()->assertJsonPath('reason', 'outreach_blocked');
    }
    Http::assertSentCount(1);
});
