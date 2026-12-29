<?php

use App\Models\Contact;
use App\Models\Lead;
use App\Models\User;
use App\Support\OutlookHistory;
use App\Support\Outreach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function openWorkspace(): array
{
    test()->seed();
    test()->actingAs(User::findOrFail(1));
    config(['services.outlook.url' => 'https://forwarder.test', 'services.outlook.key' => 'testing', 'services.outlook.address' => 'team@example.test', 'services.outlook.aliases' => []]);
    Http::preventStrayRequests();
    $mail = ['id' => 'received1', 'from' => ['emailAddress' => ['address' => 'jo@example.test']], 'receivedDateTime' => '2026-12-25T03:15:00Z', 'internetMessageId' => '<message1@customer.test>', 'conversationId' => 'thread', 'subject' => 'Secret text', 'body' => ['content' => 'Mailbox only']];
    Http::fake([
        'https://forwarder.test/api/public/outlook/me/messages/received1?*' => Http::response($mail),
        'https://forwarder.test/api/public/outlook/me/messages?*' => Http::response(['value' => []]),
    ]);
    test()->getJson('/outlook/api/check')->assertOk();

    return ['message_id' => 'received1'];
}

it('requires an explicit selection, audits reassociation and unlinking without creating duplicate events or editing Outlook', function (): void {
    $params = openWorkspace();
    Contact::factory()->create(['email' => 'jo@example.test']);
    $data = $this->postJson('/outlook/api/context', $params)->assertOk()->assertJsonPath('data.linked', null)->assertDontSee('Secret text')->json('data');
    expect(count($data['matches']))->toBeGreaterThan(2);
    $match = collect($data['matches'])->firstWhere('lead_id', 3);
    expect($match['deal_id'])->toBe(3);
    $link = $params + ['lead_id' => 3, 'revision' => $data['revision'], 'version' => $match['version'], 'confirmed' => true];
    $linked = $this->postJson('/outlook/api/associate', $link)->assertOk()->assertJsonPath('data.linked.url', '/deals/3')->json('data');
    $this->postJson('/outlook/api/associate', $link)->assertConflict();
    $this->assertDatabaseCount('outlook_events', 1);
    $emails = OutlookHistory::forRecord(Lead::findOrFail(3));
    expect($emails)->toHaveCount(1)->and($emails[0]['changes']['Recorder'])->toBe('Alex');
    $this->postJson('/outlook/api/links', ['ids' => ['received1', 'unknown']])->assertOk()->assertJsonPath('data.1', 'unlinked');
    $person = collect($data['matches'])->firstWhere('url', '/contacts/3');
    $changed = $this->postJson('/outlook/api/associate', $params + ['contact_id' => 3, 'version' => $person['version'], 'revision' => $linked['revision'], 'confirmed' => true])
        ->assertOk()->assertJsonPath('data.linked.url', '/contacts/3')->json('data');
    $this->postJson('/outlook/api/associate', $params + ['revision' => $changed['revision'], 'unlink' => true, 'confirmed' => true])
        ->assertOk()->assertJsonPath('data.linked', null);
    $this->assertDatabaseCount('outlook_link_history', 3);
    expect(OutlookHistory::forRecord(Contact::findOrFail(3)))->toBeEmpty();
    Http::assertNotSent(fn ($request): bool => $request->method() !== 'GET');
});

it('keeps stale address selections and unreviewed different addresses out of customer history', function (): void {
    $params = openWorkspace();
    $record = $this->postJson('/outlook/api/records', ['contact_id' => 1])->assertOk()->json('data.0');
    $this->postJson('/outlook/api/records', ['query' => $record['name']])->assertOk()->assertJsonFragment(['url' => '/contacts/1']);
    $revision = $this->postJson('/outlook/api/context', $params)->json('data.revision');
    $link = $params + ['confirmed' => true, 'revision' => $revision, 'contact_id' => 1, 'version' => $record['version']];
    $this->postJson('/outlook/api/associate', $link)->assertStatus(422)->assertJsonPath('reason', 'different_address');
    Contact::findOrFail(1)->update(['email' => 'different@example.test']);
    $this->postJson('/outlook/api/associate', $link + ['confirm_other_address' => true])->assertConflict();
    $this->assertDatabaseCount('outlook_events', 0);
});

it('keeps the CRM panel and reminder actions private to the active administrator and mailbox', function (): void {
    $params = openWorkspace();
    config(['services.outlook.mailbox' => 'changed']);
    $this->postJson('/outlook/api/context', $params)->assertConflict();
    $this->actingAs(User::findOrFail(2));
    foreach (['context', 'associate', 'links', 'records', 'reminder', 'reminders', 'dismiss'] as $operation) {
        $this->postJson('/outlook/api/'.$operation, $params)->assertForbidden();
    }
    Http::assertSentCount(1);
});

it('shows a single private reminder with sync uncertainty and clears it for a matching late reply', function (): void {
    openWorkspace();
    $this->freezeSecond();
    $history = app(OutlookHistory::class);
    $lead = Lead::findOrFail(3);
    $event = $history->begin(['lead_id' => 3, 'deal_id' => 3, 'version' => Outreach::for($lead)['version']], User::findOrFail(1));
    $history->finish($event, 'accepted');
    $fields = ['confirmed' => true, 'event_id' => $event, 'deadline' => now()->addHour()->toISOString()];
    $this->postJson('/outlook/api/reminder', $fields)->assertOk();
    $this->postJson('/outlook/api/reminder', $fields)->assertOk();
    $this->assertDatabaseCount('outlook_reminders', 1);
    $this->postJson('/outlook/api/reminders')->assertJsonCount(0, 'data');
    $this->travel(65)->minutes();
    $this->postJson('/outlook/api/reminders')->assertJsonPath('data.0.state', 'uncertain');
    $history->events()->where('id', $event)->update(['outcome' => 'sent', 'conversation_key' => $history->digest('thread')]);
    Cache::forever('outlook-state:'.implode(':', $history->scope()), ['failed' => false, 'last_success' => now()->toISOString()]);
    $this->postJson('/outlook/api/reminders')->assertJsonPath('data.0.state', 'no_reply');
    $row = (array) $history->events()->first();
    unset($row['id'],$row['correlation_key']);
    $row['occurred_at'] = now();
    $row['direction'] = 'inbound';
    $row['outcome'] = 'received';
    $row['conversation_key'] = $history->digest('unrelated');
    $reply = DB::table('outlook_events')->insertGetId($row);
    $this->postJson('/outlook/api/reminders')->assertJsonCount(1, 'data');
    $history->events()->where('id', $reply)->update(['conversation_key' => $history->digest('thread')]);
    $this->postJson('/outlook/api/reminders')->assertJsonCount(0, 'data');
    Http::assertSentCount(1);
});

it('opens the reader and CRM matches in one provider read and keeps opt-out notes available', function (): void {
    $params = openWorkspace();
    Contact::findOrFail(3)->forceFill(['do_not_contact_at' => now()])->save();
    $data = $this->getJson('/outlook/api/message?message_id=received1&with_context=1')
        ->assertOk()->assertJsonPath('data.crm.blocked', true)->assertJsonPath('data.crm.linked', null)
        ->assertJsonMissingPath('data.internetMessageId')->assertJsonMissingPath('data.correlation_key')->json('data.crm');
    Http::assertSentCount(2);
    $lead = collect($data['matches'])->firstWhere('lead_id', 3);
    $this->postJson('/outlook/api/associate', $params + ['revision' => $data['revision'], 'lead_id' => 3, 'version' => $lead['version'], 'confirmed' => true])
        ->assertOk()->assertJsonPath('data.blocked', true)->assertJsonPath('data.linked.deal_id', 3);
    $this->getJson('/outlook/api/message?message_id=received1&with_context=1')
        ->assertOk()->assertJsonPath('data.crm.linked.owner', 'Sam')->assertJsonPath('data.outreach.blocked', true);
    $this->assertDatabaseCount('outlook_events', 1);
});
