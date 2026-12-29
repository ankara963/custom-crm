<?php

use App\Http\Requests\OutlookRequest;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\User;
use App\Support\DemoDataset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->alex = User::where('demo_account', 'alex')->sole();
    $this->sam = User::where('demo_account', 'sam')->sole();
    config([
        'services.outlook.url' => 'https://forwarder.test/api/public/outlook',
        'services.outlook.key' => 'outlook-key-for-test-only',
    ]);
    Http::preventStrayRequests();
});

function confirmedOutlook(array $fields = []): array
{
    return $fields + ['confirmed' => true, 'request_key' => (string) Str::uuid()];
}

function verifyOutlook(): void
{
    test()->actingAs(test()->alex)->getJson('/outlook/api/check')->assertOk()
        ->assertJsonPath('data.connected', true)->assertDontSee('outlook-key-for-test-only')->assertDontSee('sample-id');
}

it('requires the active admin on every outlook page, read, and action', function (): void {
    $this->get('/outlook')->assertRedirect('/login');
    $this->getJson('/outlook/api/messages')->assertUnauthorized();
    $this->postJson('/outlook/api/send')->assertUnauthorized();
    $this->actingAs($this->sam)->get('/outlook')->assertForbidden();
    foreach (OutlookRequest::READS as $op) {
        $this->getJson('/outlook/api/'.$op)->assertForbidden();
    }
    foreach ([...OutlookRequest::WRITES, 'availability'] as $op) {
        $this->postJson('/outlook/api/'.$op)->assertForbidden();
    }
    $this->actingAs($this->alex)->getJson('/outlook/api/send')->assertStatus(405);
    $this->postJson('/outlook/api/me/drive')->assertNotFound();
    $this->getJson('/outlook/api/unknown')->assertNotFound();
    $this->alex->forceFill(['active' => false])->save();
    $this->actingAs($this->alex->refresh())->getJson('/outlook/api/check')->assertForbidden();
    Http::assertNothingSent();
});

it('loads the shared mailbox without exposing the key or reading mail in the Inertia payload', function (): void {
    $this->actingAs($this->alex)->get('/outlook?lead=3')
        ->assertInertia(fn ($page) => $page->component('Outlook')->where('auth.canOutlook', true)
            ->where('recipient', Lead::findOrFail(3)->email)->where('timezone', 'America/New_York')->where('tab', 'mail'))
        ->assertDontSee('outlook-key-for-test-only')->assertDontSee('forwarder.test');
    $this->get('/outlook?contact=1')->assertInertia(fn ($page) => $page->where('recipient', Contact::findOrFail(1)->email));
    $this->getJson('/outlook?lead=3&contact=1')->assertJsonValidationErrors('lead');
    $this->get('/outlook?tab=calendar')->assertInertia(fn ($page) => $page->where('tab', 'calendar'));
    config(['services.outlook.key' => '']);
    $this->getJson('/outlook/api/check')->assertOk()->assertJsonPath('data.connected', false);
    $this->getJson('/outlook/api/messages')->assertStatus(503)->assertJsonPath('reason', 'not_configured');
    $this->artisan('outlook:check')->expectsOutputToContain('OUTLOOK_FORWARDER_BASE_URL')->assertFailed();
    Http::assertNothingSent();
});

it('verifies reads with no message output, accepts an empty inbox and rejects malformed lists', function (): void {
    Http::fakeSequence()
        ->push(['value' => [['id' => 'sample-id']]])
        ->push(['value' => []])
        ->push(['unexpected' => 'private'])
        ->push(['error' => 'revoked_key', 'message' => 'private'], 401);
    $this->artisan('outlook:check')->expectsOutputToContain('mailbox read succeeded')->doesntExpectOutputToContain('sample-id')->assertSuccessful();
    verifyOutlook();
    $this->getJson('/outlook/api/check')->assertStatus(502)->assertJsonPath('reason', 'invalid_response')->assertDontSee('private');
    $this->getJson('/outlook/api/check')->assertStatus(503)->assertJsonPath('reason', 'invalid_key')->assertDontSee('private');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://forwarder.test/api/public/outlook/me/messages?%24top=1&%24select=id');
});

it('fetches folder mail through opaque pagination, strips active content and returns only file bytes on download', function (): void {
    $base = 'https://forwarder.test/api/public/outlook/me';
    $next = 'mailFolders/a%2Bb%2F%3D/messages?$skiptoken=a+b%2F%3D';
    Http::fakeSequence()
        ->push(['value' => [['id' => 'a+b/=', 'displayName' => 'Inbox']]])
        ->push(['value' => [['id' => 'm1', 'body' => 'private-body']], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/me/'.$next])
        ->push(['value' => [['id' => 'm2']]])
        ->push(['id' => 'm2', 'body' => ['contentType' => 'html', 'content' => '<head><style>hidden</style></head><p>Hello &amp; welcome</p><img src="https://tracker.test"><script>bad</script>']])
        ->push(['value' => [['id' => 'a1', 'name' => 'file.txt', 'contentBytes' => 'private-body']]])
        ->push(['id' => 'a1', 'name' => 'file.txt', 'contentBytes' => 'aGk=', '@odata.type' => '#microsoft.graph.fileAttachment'])
        ->push(['id' => 'a1', '@odata.type' => '#microsoft.graph.itemAttachment']);
    $this->actingAs($this->alex)->getJson('/outlook/api/folders')->assertOk()->assertJsonPath('data.value.0.displayName', 'Inbox');
    $url = '/outlook/api/messages?folder_id=a%2Bb%2F%3D';
    $page = $this->getJson($url)->assertOk()->assertDontSee('private-body')->assertDontSee('graph.microsoft.com')
        ->assertHeader('Cache-Control', 'no-store, private')->json('cursor');
    $this->getJson('/outlook/api/messages?cursor='.rawurlencode($page))->assertUnprocessable()->assertJsonPath('reason', 'invalid_cursor');
    $this->getJson($url.'&cursor='.rawurlencode($page))->assertOk()->assertJsonPath('data.value.0.id', 'm2');
    $this->getJson('/outlook/api/message?message_id=m2')->assertOk()->assertJsonPath('data.body.content', 'Hello & welcome')
        ->assertJsonPath('data.body.wasHtml', true)->assertDontSee('tracker.test')->assertDontSee('script');
    $this->getJson('/outlook/api/attachments?message_id=m2')->assertOk()->assertJsonPath('data.value.0.name', 'file.txt')->assertDontSee('private-body');
    $file = '/outlook/api/attachment?message_id=m2&attachment_id=a1';
    $this->getJson($file)->assertOk()->assertJsonPath('data.contentBytes', 'aGk=');
    $this->getJson($file)->assertUnprocessable()->assertJsonPath('reason', 'unsupported_attachment');
    Http::assertSentInOrder([
        fn (Request $r): bool => str_starts_with($r->url(), $base.'/mailFolders?'), fn (Request $r): bool => str_starts_with($r->url(), $base.'/mailFolders/a%2Bb%2F%3D/messages?'), $base.'/'.$next, fn (Request $r): bool => str_starts_with($r->url(), $base.'/messages/m2?'),
        fn (Request $r): bool => str_starts_with($r->url(), $base.'/messages/m2/attachments?'), $base.'/messages/m2/attachments/a1', $base.'/messages/m2/attachments/a1',
    ]);
});

it('requires an initial read, confirmation and a unique request key, then replays success without sending twice', function (): void {
    Http::fakeSequence()->push(['value' => []])->push('', 202)->push(['value' => []]);
    $payload = confirmedOutlook(['to' => ['one@example.test', 'two@example.test'], 'subject' => 'Test appointment', 'body' => 'Private content']);
    $url = '/outlook/api/send';
    $this->actingAs($this->alex)->postJson($url, $payload)->assertConflict()->assertJsonPath('reason', 'check_required');
    verifyOutlook();
    $this->postJson($url, ['confirmed' => false] + $payload)->assertJsonValidationErrors('confirmed');
    $response = $this->postJson($url, $payload)->assertOk()->assertExactJson(['data' => null, 'status' => 202, 'cursor' => null])->json();
    $this->postJson($url, $payload)->assertExactJson($response);
    $this->postJson($url, ['subject' => 'different'] + $payload)->assertConflict()->assertJsonPath('reason', 'key_conflict');
    Http::assertSent(fn (Request $req): bool => $req->url() === 'https://forwarder.test/api/public/outlook/me/sendMail'
        && $req->method() === 'POST' && $req->data() === ['message' => [
            'subject' => 'Test appointment',
            'body' => ['contentType' => 'Text', 'content' => 'Private content'],
            'toRecipients' => [['emailAddress' => ['address' => 'one@example.test']], ['emailAddress' => ['address' => 'two@example.test']]],
        ]]);
    $receipt = DB::table('action_receipts')->sole();
    expect($receipt->result)->not->toContain('Private content', 'one@example.test', 'outlook-key-for-test-only');
    app(DemoDataset::class)->reset();
    $this->postJson($url, $payload)->assertConflict()->assertJsonPath('reason', 'check_required');
    verifyOutlook();
    $this->postJson($url, $payload)->assertExactJson($response);
    config(['services.outlook.key' => 'rotated']);
    $this->postJson($url, confirmedOutlook())->assertUnprocessable();
    $this->postJson($url, $payload)->assertConflict()->assertJsonPath('reason', 'check_required');
    Http::assertSentCount(3);
});

it('preserves an unknown send after a timeout and permits correction of a rejected request', function (): void {
    $message = ['id' => 'm1', 'from' => ['emailAddress' => ['address' => 'one@example.test']]];
    Http::fakeSequence()->push(['value' => []])->push($message)->push(['error' => ['message' => 'private']], 400)
        ->push($message)->pushFailedConnection();
    verifyOutlook();
    $payload = confirmedOutlook(['message_id' => 'm1', 'comment' => 'hello']);
    $url = '/outlook/api/reply';
    $this->postJson($url, $payload)->assertUnprocessable()->assertJsonPath('uncertain', false)->assertDontSee('private');
    $this->postJson($url, $payload)->assertStatus(502)->assertJsonPath('uncertain', true);
    $this->postJson($url, $payload)->assertConflict()->assertJsonPath('uncertain', true);
    expect(DB::table('action_receipts')->count())->toBe(1);
});

it('maps draft, attachment, reply, forward, move and delete operations and strips outgoing-only fields', function (): void {
    $base = 'https://forwarder.test/api/public/outlook/me/messages';
    $id = 'm+/=';
    $path = $base.'/'.rawurlencode($id);
    $draft = ['id' => $id, 'subject' => 'private', 'body' => ['content' => 'private']];
    $recipient = ['emailAddress' => ['address' => 'one@example.test']];
    $metadata = ['id' => $id, 'isDraft' => true, 'toRecipients' => [$recipient]];
    Http::fakeSequence()->push(['value' => []])->push($draft, 201)
        ->push(['toRecipients' => []] + $metadata)->push($draft)
        ->push($metadata)->push(['id' => 'file1'], 201)->push($metadata)->push('', 202)
        ->push(['id' => $id, 'from' => $recipient])->push('', 202)->push('', 202)->push(['id' => 'm3'], 201)->push('', 204);
    verifyOutlook();
    $data = confirmedOutlook(['to' => [], 'subject' => 'Draft']);
    $this->postJson('/outlook/api/draft', $data)->assertOk()->assertExactJson(['data' => ['id' => $id], 'status' => 201, 'cursor' => null]);
    $this->postJson('/outlook/api/draft', $data)->assertOk()->assertJsonPath('data.id', $id);
    $message = ['message_id' => $id];
    $send = function (string $action, array $fields = []) use ($message) {
        return $this->postJson('/outlook/api/'.$action, confirmedOutlook($fields + $message))->assertOk();
    };
    $send('update-draft', ['to' => ['one@example.test'], 'subject' => 'Edited', 'body' => 'Hi', 'bccRecipients' => ['hidden@example.test']]);
    $send('add-attachment', ['name' => 'sample.txt', 'content_bytes' => 'aGVsbG8=']);
    $send('send-draft');
    $send('reply', ['comment' => 'Thanks']);
    $send('forward', ['to' => ['a@example.test'], 'comment' => 'Read this']);
    $send('move', ['destination_id' => 'archive'])->assertJsonPath('data.id', 'm3');
    $send('delete-message')->assertJsonPath('status', 204);
    Http::assertSentInOrder([
        fn (Request $r): bool => str_starts_with($r->url(), $base.'?'),
        fn (Request $r): bool => $r->method() === 'POST' && $r->url() === $base && $r['toRecipients'] === [],
        fn (Request $r): bool => $r->method() === 'GET' && str_contains($r->url(), 'bccRecipients'),
        fn (Request $r): bool => $r->method() === 'PATCH' && $r->url() === $path && $r['subject'] === 'Edited' && ! isset($r['bccRecipients']),
        fn (Request $r): bool => $r->method() === 'GET' && str_contains($r->url(), 'bccRecipients'),
        fn (Request $r): bool => $r->url() === $path.'/attachments' && $r['contentBytes'] === 'aGVsbG8=' && $r['@odata.type'] === '#microsoft.graph.fileAttachment',
        fn (Request $r): bool => $r->method() === 'GET' && str_contains($r->url(), 'bccRecipients'),
        fn (Request $r): bool => $r->url() === $path.'/send' && $r->body() === '',
        fn (Request $r): bool => $r->method() === 'GET' && str_contains($r->url(), 'replyTo'),
        fn (Request $r): bool => $r->url() === $path.'/reply' && $r->data() === ['comment' => 'Thanks'],
        fn (Request $r): bool => $r->url() === $path.'/forward' && $r['toRecipients'][0]['emailAddress']['address'] === 'a@example.test',
        fn (Request $r): bool => $r->url() === $path.'/move' && $r->data() === ['destinationId' => 'archive'],
        fn (Request $r): bool => $r->url() === $path && $r->method() === 'DELETE',
    ]);
    expect(DB::table('action_receipts')->first()->result)->not->toContain($id, 'private');
});

it('requests inclusive local calendar dates, converts returned times and checks availability without creating an event', function (): void {
    $entry = ['id' => 'abc', 'subject' => 'Call', 'start' => ['dateTime' => '2027-03-14T14:30:00.0000000', 'timeZone' => 'UTC'], 'end' => ['dateTime' => '2027-03-14T15:00:00', 'timeZone' => 'UTC']];
    Http::fakeSequence()->push(['value' => [$entry]])->push(['value' => [$entry]])->push(['value' => [
        ['scheduleId' => 'a@example.test', 'availabilityView' => '02', 'scheduleItems' => [['status' => 'busy'] + $entry]],
        ['scheduleId' => 'b@example.test', 'error' => ['message' => 'raw diagnostics']],
    ]]);
    $this->actingAs($this->alex)->getJson('/outlook/api/events')->assertOk()->assertJsonPath('data.value.0.start.dateTime', '2027-03-14T10:30:00');
    $this->getJson('/outlook/api/calendar?from=2027-03-13&to=2027-03-14')->assertOk()->assertJsonPath('data.value.0.end.timeZone', 'America/New_York');
    $this->postJson('/outlook/api/availability', [
        'schedules' => ['a@example.test', 'b@example.test'], 'start' => '2027-03-14T10:00', 'end' => '2027-03-14T11:00', 'interval' => 30,
    ])->assertOk()->assertJsonPath('data.value.0.scheduleItems.0.start.dateTime', '2027-03-14T10:30:00')->assertDontSee('raw diagnostics');
    Http::assertSentInOrder([
        fn (Request $r): bool => str_starts_with($r->url(), 'https://forwarder.test/api/public/outlook/me/events?'),
        function (Request $r): bool {
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $query);

            return str_contains($r->url(), '/me/calendarView?') && $query['startDateTime'] === '2027-03-13T00:00:00-05:00'
                && $query['endDateTime'] === '2027-03-15T00:00:00-04:00';
        },
        fn (Request $r): bool => str_ends_with($r->url(), '/me/calendar/getSchedule') && $r['startTime'] === ['dateTime' => '2027-03-14T10:00:00', 'timeZone' => 'America/New_York'] && $r['availabilityViewInterval'] === 30,
    ]);
    expect(DB::table('action_receipts')->count())->toBe(0);
});

it('creates, edits and deletes a calendar event in the business timezone without discarding untouched fields', function (): void {
    $base = 'https://forwarder.test/api/public/outlook/me/events';
    $metadata = ['id' => 'created', 'attendees' => []];
    Http::fakeSequence()->push(['value' => []])->push(['id' => 'created'], 201)
        ->push($metadata)->push(['id' => 'created'])->push($metadata)->push('', 204);
    verifyOutlook();
    $event = confirmedOutlook(['subject' => 'Call', 'start' => '2027-01-04T09:00', 'end' => '2027-01-04T09:30', 'location' => 'HQ', 'body' => 'Private note']);
    $this->postJson('/outlook/api/create-event', $event)->assertOk()->assertJsonPath('data.id', 'created');
    $this->postJson('/outlook/api/create-event', $event)->assertOk()->assertJsonPath('data.id', 'created');
    $this->postJson('/outlook/api/update-event', confirmedOutlook(['event_id' => 'created', 'subject' => 'Planning']))->assertOk();
    $this->postJson('/outlook/api/delete-event', confirmedOutlook(['event_id' => 'created']))->assertOk();
    Http::assertSentInOrder([
        fn (Request $r): bool => str_starts_with($r->url(), 'https://forwarder.test/api/public/outlook/me/messages?'),
        fn (Request $r): bool => $r->url() === $base && $r['transactionId'] === $event['request_key'] && $r['start']['timeZone'] === 'America/New_York'
            && $r['end']['dateTime'] === '2027-01-04T09:30:00' && $r['location']['displayName'] === 'HQ',
        fn (Request $r): bool => $r->method() === 'GET' && str_starts_with($r->url(), $base.'/created?') && str_contains($r->url(), 'attendees'),
        fn (Request $r): bool => $r->method() === 'PATCH' && $r->url() === $base.'/created' && $r->data() === ['subject' => 'Planning'],
        fn (Request $r): bool => $r->method() === 'GET' && str_starts_with($r->url(), $base.'/created?') && str_contains($r->url(), 'attendees'),
        fn (Request $r): bool => $r->method() === 'DELETE' && $r->url() === $base.'/created',
    ]);
});

it('rejects invalid recipients, identifiers, dates and file uploads before dispatch', function (): void {
    $this->actingAs($this->alex);
    $this->getJson('/outlook/api/message?message_id=..%2Fdrive')->assertJsonValidationErrors('message_id');
    $this->getJson('/outlook/api/calendar?from=2027-01-01&to=2027-05-01')->assertJsonValidationErrors('to');
    $this->postJson('/outlook/api/send', confirmedOutlook(['subject' => 'a', 'body' => 'b', 'to' => ['invalid']]))->assertJsonValidationErrors('to.0');
    $this->postJson('/outlook/api/send', confirmedOutlook(['subject' => 'a', 'body' => 'b', 'to' => ['a@example.test', 'A@example.test']]))->assertJsonValidationErrors('to.1');
    $this->postJson('/outlook/api/delete-message', ['message_id' => 'm1', 'confirmed' => true])->assertJsonValidationErrors('request_key');
    foreach ([['name' => '../test', 'content_bytes' => 'YQ=='], ['name' => 'mail.txt', 'content_bytes' => '*'], ['name' => 'a', 'content_bytes' => str_repeat('a', 2097153)]] as $invalid) {
        $this->postJson('/outlook/api/add-attachment', confirmedOutlook(['message_id' => 'm1'] + $invalid))->assertUnprocessable();
    }
    $this->postJson('/outlook/api/create-event', confirmedOutlook(['subject' => 'Invalid hour', 'start' => '2027-03-14T02:30', 'end' => '2027-03-14T04:00']))->assertJsonValidationErrors('start');
    $this->postJson('/outlook/api/update-event', confirmedOutlook(['event_id' => 'm1']))->assertJsonValidationErrors('subject');
    $this->postJson('/outlook/api/availability', ['schedules' => ['a@example.test'], 'start' => '2027-01-01T10:00', 'end' => '2027-05-01T11:00', 'interval' => 30])->assertJsonValidationErrors('end');
    Http::assertNothingSent();
});

it('rechecks the CRM recipient before dispatch, preserves successful replays and never logs a demo interaction', function (): void {
    Http::fakeSequence()->push(['value' => []])->push('', 202);
    verifyOutlook();
    $contact = Contact::findOrFail(3);
    $contact->update(['email' => 'new-jo@example.test']);
    foreach (['lead', 'contact'] as $entry) {
        $outlook = $this->get('/outlook?'.$entry.'=3')->assertInertia(fn ($page) => $page->where('recipient', 'new-jo@example.test'));
        $versions[$entry] = $outlook->inertiaProps('outreach.version');
    }
    $send = confirmedOutlook(['to' => ['new-jo@example.test'], 'subject' => 'Review', 'body' => 'Hello', 'outreach' => ['lead_id' => 3, 'version' => $versions['lead']]]);
    $this->postJson('/outlook/api/send', ['to' => ['jo@example.test']] + $send)->assertConflict()->assertJsonPath('reason', 'recipient_changed')->assertJsonPath('uncertain', false);
    $this->postJson('/outlook/api/send', $send)->assertOk()->assertJsonPath('status', 202);
    $contact->update(['email' => null]);
    $this->postJson('/outlook/api/send', $send)->assertOk()->assertJsonPath('status', 202);
    foreach (['lead', 'contact'] as $entry) {
        $stale = ['request_key' => (string) Str::uuid(), 'outreach' => [$entry.'_id' => 3, 'version' => $versions[$entry]]] + $send;
        $this->postJson('/outlook/api/send', $stale)->assertConflict()->assertJsonPath('reason', 'recipient_changed');
        $this->postJson('/outlook/api/draft', $stale)->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    }
    $this->assertDatabaseCount('interactions', 0);
    Http::assertSentCount(2);
});

it('guards reopened linked drafts against profile edits, address substitution, removal and a workspace reset', function (): void {
    Http::fakeSequence()->push(['value' => []])->push(['id' => 'draft-123'], 201)->push(['id' => 'moved-123'], 201)
        ->push(['value' => []]);
    verifyOutlook();
    $jo = Contact::findOrFail(3);
    $original = [
        'name' => $jo->name, 'phone' => $jo->phone, 'email' => $jo->email, 'phone_conflict' => false,
        'email_conflict' => false, 'lead_id' => 3, 'contact_id' => $jo->id,
    ];
    // A pre-upgrade draft should still open if the linked record is unchanged.
    $version = hash_hmac('sha256', json_encode([$original, $jo->version], JSON_THROW_ON_ERROR), config('app.key'));
    expect($this->get('/outlook?lead=3')->inertiaProps('outreach.version'))->toBe($version);
    $draft = confirmedOutlook(['to' => ['jo@example.test'], 'subject' => 'Review', 'body' => 'Hello', 'outreach' => ['lead_id' => 3, 'version' => $version]]);
    $this->postJson('/outlook/api/draft', $draft)->assertOk()->assertExactJson(['data' => ['id' => 'draft-123'], 'status' => 201, 'cursor' => null]);
    $saved = DB::table('action_receipts')->sole();
    expect($saved->result)->not->toContain('draft-123', 'jo@example.test', 'Hello', $version);
    $this->postJson('/outlook/api/move', confirmedOutlook(['message_id' => 'draft-123', 'destination_id' => 'folder-2']))->assertOk();
    $message = ['message_id' => 'moved-123'];
    $this->postJson('/outlook/api/update-draft', confirmedOutlook($message + ['to' => ['other@example.test'], 'subject' => 'Review']))->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    foreach (['qa-new@example.test', null] as $email) {
        $jo->update(['email' => $email]);
        $this->postJson('/outlook/api/add-attachment', confirmedOutlook($message + ['name' => 'file.txt', 'content_bytes' => 'aGVsbG8=']))->assertConflict()->assertJsonPath('reason', 'recipient_changed');
        $this->postJson('/outlook/api/send-draft', confirmedOutlook($message))->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    }
    app(DemoDataset::class)->reset();
    verifyOutlook();
    $this->postJson('/outlook/api/send-draft', confirmedOutlook($message))->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    Http::assertSentCount(4);
});

it('compares the saved Outlook draft recipients before sending a CRM draft exactly once', function (): void {
    $draft = ['id' => 'draft-321', 'isDraft' => true, 'toRecipients' => [['emailAddress' => ['address' => 'jo@example.test']]]];
    Http::fakeSequence()->push(['value' => []])->push(['id' => 'draft-321'], 201)
        ->push(['ccRecipients' => [['emailAddress' => ['address' => 'other@example.test']]]] + $draft)
        ->push(['toRecipients' => [['emailAddress' => ['address' => 'old@example.test']]]] + $draft)
        ->push($draft)->push('', 202);
    verifyOutlook();
    $version = $this->get('/outlook?contact=3')->inertiaProps('outreach.version');
    $input = confirmedOutlook(['to' => ['jo@example.test'], 'subject' => 'Review', 'body' => 'Hello', 'outreach' => ['contact_id' => 3, 'version' => $version]]);
    $this->postJson('/outlook/api/draft', $input)->assertOk();
    $send = confirmedOutlook(['message_id' => 'draft-321']);
    $url = '/outlook/api/send-draft';
    for ($i = 0; $i < 2; $i++) {
        $this->postJson($url, $send)->assertConflict()->assertJsonPath('reason', 'recipient_changed');
    }
    $this->postJson($url, $send)->assertOk()->assertJsonPath('status', 202);
    $this->postJson($url, $send)->assertOk()->assertJsonPath('status', 202);
    $this->assertDatabaseCount('interactions', 0);
    Http::assertSentCount(6);
});

it('rejects incomplete and mixed CRM contexts without contacting the gateway', function (): void {
    $payload = confirmedOutlook(['to' => ['jo@example.test'], 'subject' => 'Review', 'body' => 'Hello']);
    foreach ([[], ['lead_id' => 3], ['contact_id' => 3, 'lead_id' => 3, 'version' => str_repeat('a', 64)], ['version' => str_repeat('a', 64)]] as $context) {
        $this->actingAs($this->alex)->postJson('/outlook/api/send', $payload + ['outreach' => $context])->assertUnprocessable();
    }
    Http::assertNothingSent();
});

it('honors an opt-out on CRM links, saved drafts, forwards and directly typed Outlook addresses', function (): void {
    Http::fakeSequence()->push(['value' => []])->push(['id' => 'saved'], 201);
    verifyOutlook();
    $version = $this->get('/outlook?lead=3')->inertiaProps('outreach.version');
    $input = ['to' => ['jo@example.test'], 'subject' => 'Quote', 'body' => 'Details', 'outreach' => ['lead_id' => 3, 'version' => $version]];
    $this->postJson('/outlook/api/draft', confirmedOutlook($input))->assertOk();
    Contact::whereKey(3)->update(['do_not_contact_at' => now()]);
    foreach (['lead', 'contact'] as $source) {
        $this->get('/outlook?'.$source.'=3')->assertInertia(fn ($page) => $page->where('recipient', null)->where('outreach.blocked', true));
    }
    $manual = ['to' => ['other@example.test', 'JO@EXAMPLE.TEST'], 'subject' => 'Quote', 'body' => 'Details'];
    foreach ([
        ['send', $input], ['send', $manual], ['draft', $manual], ['forward', ['message_id' => 'src'] + $manual],
        ['update-draft', ['message_id' => 'manual'] + $manual], ['send-draft', ['message_id' => 'saved']],
        ['add-attachment', ['message_id' => 'saved', 'name' => 'file.txt', 'content_bytes' => 'aGVsbG8=']],
    ] as [$action, $fields]) {
        $this->postJson('/outlook/api/'.$action, confirmedOutlook($fields))->assertConflict()
            ->assertJsonPath('reason', 'outreach_blocked')->assertJsonPath('uncertain', false);
    }
    Http::assertSentCount(2);
    expect(DB::table('action_receipts')->count())->toBe(1);
});

it('blocks linked Outlook composition for an inactive deal without changing the contact preference', function (string $status): void {
    Http::fakeSequence()->push(['value' => []]);
    verifyOutlook();
    $version = $this->get('/outlook?lead=3')->inertiaProps('outreach.version');
    Lead::findOrFail(3)->deal()->update(['follow_up_status' => $status, 'follow_up_at' => '2027-01-16 15:00:00']);
    $this->get('/outlook?lead=3')->assertInertia(fn ($page) => $page->where('recipient', null)->where('outreach.blocked', true));
    $this->get('/outlook?contact=3')->assertInertia(fn ($page) => $page->where('recipient', 'jo@example.test')->where('outreach.blocked', false));
    $this->postJson('/outlook/api/send', confirmedOutlook([
        'to' => ['jo@example.test'], 'subject' => 'Quote', 'body' => 'Follow up', 'outreach' => ['lead_id' => 3, 'version' => $version],
    ]))->assertConflict()->assertJsonPath('reason', 'outreach_blocked');
    Http::assertSentCount(1);
})->with(['declined', 'postponed']);

it('checks real reply and draft destinations server-side and refuses incomplete provider responses', function (): void {
    $allowed = ['emailAddress' => ['address' => 'other@example.test']];
    $blocked = ['emailAddress' => ['address' => 'JO@example.test']];
    $draft = ['id' => 'm1', 'isDraft' => true, 'toRecipients' => [$allowed]];
    Http::fakeSequence()->push(['value' => []])
        ->push(['id' => 'm1', 'from' => $blocked])
        ->push(['id' => 'm1', 'from' => $allowed, 'replyTo' => [$allowed, $blocked]])
        ->push(['toRecipients' => [$allowed, $blocked]] + $draft)
        ->push(['ccRecipients' => [$blocked]] + $draft)
        ->push(['bccRecipients' => [$blocked]] + $draft)
        ->push(['id' => 'other', 'from' => $allowed])
        ->push(['bccRecipients' => [['emailAddress' => []]]] + $draft);
    verifyOutlook();
    Contact::whereKey(3)->update(['do_not_contact_at' => now()]);
    $fields = confirmedOutlook(['message_id' => 'm1', 'comment' => 'Thanks', 'to' => ['other@example.test']]);
    foreach (['reply', 'reply', 'send-draft', 'send-draft', 'send-draft'] as $action) {
        $this->postJson('/outlook/api/'.$action, $fields)->assertConflict()->assertJsonPath('reason', 'outreach_blocked');
    }
    foreach (['reply', 'send-draft'] as $action) {
        $this->postJson('/outlook/api/'.$action, $fields)->assertConflict()->assertJsonPath('reason', 'recipient_unverified');
    }
    Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
    expect(DB::table('action_receipts')->count())->toBe(0);
});

it('checks retained draft recipients and meeting participants before changing Outlook records', function (): void {
    $blocked = ['emailAddress' => ['address' => 'jo@example.test']];
    $draft = ['id' => 'm1', 'isDraft' => true, 'toRecipients' => [], 'ccRecipients' => [$blocked]];
    Http::fakeSequence()->push(['value' => []])->push($draft)->push($draft)
        ->push(['id' => 'event', 'attendees' => [$blocked]])
        ->push(['id' => 'event', 'attendees' => [], 'isOrganizer' => false, 'organizer' => $blocked])
        ->push(['id' => 'event']);
    verifyOutlook();
    $contact = Contact::findOrFail(3);
    $contact->forceFill(['email' => 'second@example.test', 'do_not_contact_at' => now()])->save();
    foreach ([
        'update-draft' => ['message_id' => 'm1', 'to' => ['other@example.test']],
        'add-attachment' => ['message_id' => 'm1', 'name' => 'file.txt', 'content_bytes' => 'aGVsbG8='],
        'update-event' => ['event_id' => 'event', 'subject' => 'Planning'],
        'delete-event' => ['event_id' => 'event'],
    ] as $action => $fields) {
        $this->postJson('/outlook/api/'.$action, confirmedOutlook($fields))->assertConflict()->assertJsonPath('reason', 'outreach_blocked');
    }
    $this->postJson('/outlook/api/delete-event', confirmedOutlook(['event_id' => 'event']))->assertConflict()->assertJsonPath('reason', 'recipient_unverified');
    Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
    expect(DB::table('action_receipts')->count())->toBe(0);
});
