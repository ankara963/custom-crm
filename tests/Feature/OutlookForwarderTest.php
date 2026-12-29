<?php

use App\Support\OutlookException;
use App\Support\OutlookForwarder;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'services.outlook.url' => 'https://forwarder.test/api/public/outlook',
        'services.outlook.key' => 'crm-test-key',
    ]);
});

it('uses the Outlook API path exactly once for a forwarding site or complete API address', function (string $base, string $expected): void {
    config(['services.outlook.url' => $base]);
    Http::fake([$expected => Http::response(['value' => []])]);

    $this->artisan('outlook:check')->assertSuccessful();

    Http::assertSentInOrder([fn (Request $request): bool => $request->url() === $expected
        && $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer crm-test-key')]);
})->with([
    'site' => ['https://forwarder.test', 'https://forwarder.test/api/public/outlook/me/messages?%24top=1&%24select=id'],
    'site with slash' => ['https://forwarder.test/', 'https://forwarder.test/api/public/outlook/me/messages?%24top=1&%24select=id'],
    'explicit port' => ['https://forwarder.test:8443/', 'https://forwarder.test:8443/api/public/outlook/me/messages?%24top=1&%24select=id'],
    'complete base' => ['https://forwarder.test/api/public/outlook/', 'https://forwarder.test/api/public/outlook/me/messages?%24top=1&%24select=id'],
    'subdirectory' => ['https://forwarder.test/test/api/public/outlook', 'https://forwarder.test/test/api/public/outlook/me/messages?%24top=1&%24select=id'],
]);

it('sends the bearer key only to the forwarder and preserves opaque Graph pagination', function (): void {
    $forwarder = new OutlookForwarder;
    $first = 'https://forwarder.test/api/public/outlook/me/messages?%24top=10&%24orderby=receivedDateTime%20desc';
    $query = '$skiptoken=a+b%2Fc%3D%3D&$top=10&test=value&test=another';
    $second = 'https://forwarder.test/api/public/outlook/me/messages?'.$query;
    Http::fake([
        $first => Http::response([
            '@odata.context' => 'https://graph.microsoft.com/v1.0/$metadata#messages',
            '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/me/messages?'.$query,
            'value' => [['id' => 'a+b/c==', 'attachments@odata.nextLink' => 'sensitive']],
        ]),
        $second => Http::response(['value' => []]),
    ]);

    $result = $forwarder->request('GET', '/me/messages', ['$top' => 10, '$orderby' => 'receivedDateTime desc'], headers: [
        'Authorization' => 'untrusted', 'x-api-key' => 'untrusted', 'Prefer' => 'outlook.body-content-type="text"',
    ]);
    expect($result['data'])->toBe(['value' => [['id' => 'a+b/c==']]]);
    expect($result['cursor'])->toBeString()->not->toContain('skiptoken', 'graph.microsoft.com');
    $page = $forwarder->request('GET', '/me/messages', ['$top' => 99], cursor: $result['cursor']);

    expect($page)->toBe(['status' => 200, 'data' => ['value' => []], 'cursor' => null]);
    Http::assertSentInOrder([
        fn (Request $request): bool => $request->url() === $first && $request->method() === 'GET'
            && $request->header('Authorization') === ['Bearer crm-test-key']
            && ! $request->hasHeader('x-api-key')
            && $request->hasHeader('Prefer', 'outlook.body-content-type="text"'),
        fn (Request $request): bool => $request->url() === $second && $request->hasHeader('Authorization', 'Bearer crm-test-key'),
    ]);
});

it('posts JSON to the encoded message ID once and accepts a 202 with no body', function (): void {
    $url = 'https://forwarder.test/api/public/outlook/me/messages/a%2Bb%2Fc%3D%3D/reply';
    Http::fake([$url => 202]);

    $result = (new OutlookForwarder)->request('POST', '/me/messages/a%2Bb%2Fc%3D%3D/reply', body: ['comment' => 'Thanks']);

    expect($result)->toBe(['status' => 202, 'data' => null, 'cursor' => null]);
    Http::assertSentInOrder([fn (Request $request): bool => $request->url() === $url && $request->method() === 'POST'
        && $request->hasHeader('Content-Type', 'application/json') && $request->data() === ['comment' => 'Thanks']]);
});

it('keeps returned Outlook item IDs and accepts empty 204 responses', function (): void {
    $url = 'https://forwarder.test/api/public/outlook/me/events';
    Http::fake([$url => Http::response(['id' => 'event-7'], 201), $url.'/event-7' => 204]);
    $forwarder = new OutlookForwarder;

    $event = $forwarder->request('POST', '/me/events', body: ['subject' => 'Planning']);
    $deleted = $forwarder->request('DELETE', '/me/events/'.$event['data']['id']);

    expect($event)->toBe(['status' => 201, 'data' => ['id' => 'event-7'], 'cursor' => null]);
    expect($deleted)->toBe(['status' => 204, 'data' => null, 'cursor' => null]);
    Http::assertSentInOrder([$url, $url.'/event-7']);
});

it('rejects missing or unsafe configuration with 503 before sending a request', function (string $url, string $key): void {
    config(['services.outlook.url' => $url, 'services.outlook.key' => $key]);
    $forwarder = new OutlookForwarder;

    expect($forwarder->configured())->toBeFalse();
    expect(fn () => $forwarder->request('GET', '/me/messages'))->toThrow(function (OutlookException $failure): void {
        expect($failure)->status->toBe(503)->reason->toBe('not_configured');
    });
    Http::assertNothingSent();
})->with([
    'missing key' => ['https://forwarder.test/api/public/outlook', ''],
    'malformed key' => ['https://forwarder.test/api/public/outlook', "bad\nvalue"],
    'empty URL' => ['', 'test'],
    'HTTP' => ['http://forwarder.test/api/public/outlook', 'test'],
    'embedded credentials' => ['https://person@forwarder.test/api/public/outlook', 'test'],
    'query in base' => ['https://forwarder.test/api/public/outlook?next=', 'test'],
    'insecure site' => ['http://forwarder.test', 'test'],
    'site with query' => ['https://forwarder.test?target=other', 'test'],
    'site with userinfo' => ['https://person@forwarder.test/', 'test'],
    'bare Graph site' => ['https://graph.microsoft.com/', 'test'],
    'Graph URL' => ['https://graph.microsoft.com/api/public/outlook', 'test'],
    'canonical Graph URL' => ['https://graph.microsoft.com./api/public/outlook', 'test'],
    'incorrect API prefix' => ['https://forwarder.test/v1.0', 'test'],
]);

it('rejects resources outside the supported roots or with unsafe segments with 422', function (string $path): void {
    expect(fn () => (new OutlookForwarder)->request('GET', $path))->toThrow(function (OutlookException $failure): void {
        expect($failure)->status->toBe(422)->reason->toBe('invalid_request');
    });
    Http::assertNothingSent();
})->with([
    'https://other.test/me/messages', '/me/drive', '/me/messagesOther', '/me/events?x=1',
    '/me/messages/../drive', '/me/messages/%2E%2E', '/me/messages/%252E%252E', '/me/messages/a%2F..%2Fb',
    '/me/messages/a%5C..%5Cb', '/me/messages/a%3Fsecret', '/me/messages/%0D%0A', '/me/messages//reply',
]);

it('rejects untrusted next links with 502 and makes no second request', function (string $link): void {
    $url = 'https://forwarder.test/api/public/outlook/me/messages';
    Http::fake([$url => Http::response(['@odata.nextLink' => $link, 'value' => []])]);

    expect(fn () => (new OutlookForwarder)->request('GET', '/me/messages'))->toThrow(function (OutlookException $failure): void {
        expect($failure)->status->toBe(502)->reason->toBe('invalid_response')->uncertain->toBeFalse();
    });
    Http::assertSentInOrder([$url]);
})->with([
    'wrong scheme' => 'http://graph.microsoft.com/v1.0/me/messages?x=1',
    'fake host' => 'https://graph.microsoft.com.attacker.test/v1.0/me/messages?x=1',
    'userinfo' => 'https://graph.microsoft.com@attacker.test/v1.0/me/messages?x=1',
    'other resource' => 'https://graph.microsoft.com/v1.0/me/events?x=1',
    'fragment' => 'https://graph.microsoft.com/v1.0/me/messages?x=1#other',
    'malformed opaque token' => 'https://graph.microsoft.com/v1.0/me/messages?x=%bad%',
    'no query' => 'https://graph.microsoft.com/v1.0/me/messages',
]);

it('binds the encrypted cursor to its resource and rejects forged cursors with 422', function (): void {
    $url = 'https://forwarder.test/api/public/outlook/me/messages';
    Http::fake([$url => Http::response(['@odata.nextLink' => 'https://graph.microsoft.com/v1.0/me/messages?$skip=10'])]);
    $forwarder = new OutlookForwarder;
    $cursor = $forwarder->request('GET', '/me/messages')['cursor'];

    expect(fn () => $forwarder->request('GET', '/me/events', cursor: $cursor))->toThrow(OutlookException::class);
    expect(fn () => $forwarder->request('POST', '/me/messages', cursor: $cursor))->toThrow(OutlookException::class);
    expect(fn () => $forwarder->request('GET', '/me/messages', cursor: $cursor.'!'))->toThrow(OutlookException::class);
    expect(fn () => $forwarder->request('GET', '/me/messages', cursor: 'forged'))->toThrow(function (OutlookException $failure): void {
        expect($failure)->status->toBe(422)->reason->toBe('invalid_cursor');
    });
    Http::assertSentInOrder([$url]);
});

it('does not follow redirects or relay upstream errors and never retries writes', function (int $status, string $code, int $expected, string $reason, bool $uncertain): void {
    $url = 'https://forwarder.test/api/public/outlook/me/sendMail';
    Http::fake([$url => Http::response(['error' => $code, 'message' => 'private message crm-test-key'], $status, ['Location' => 'https://other.test'])]);

    expect(fn () => (new OutlookForwarder)->request('POST', '/me/sendMail', body: ['subject' => 'private message']))
        ->toThrow(function (OutlookException $failure) use ($expected, $reason, $uncertain): void {
            expect($failure)->status->toBe($expected)->reason->toBe($reason)->uncertain->toBe($uncertain);
            expect($failure->getMessage())->not->toContain('private message', 'crm-test-key');
            expect($failure->getPrevious())->toBeNull();
        });
    Http::assertSentInOrder([$url]);
})->with([
    'redirect' => [307, 'unexpected', 502, 'invalid_response', true],
    'bad input' => [400, 'unexpected', 422, 'invalid_request', false],
    'revoked key' => [401, 'revoked_key', 503, 'invalid_key', false],
    'missing permission' => [403, 'unexpected', 403, 'access_denied', false],
    'unavailable resource' => [404, 'unexpected', 404, 'not_found', false],
    'unsupported path' => [404, 'path_not_allowed', 502, 'path_not_allowed', false],
    'stale item' => [412, 'unexpected', 409, 'conflict', false],
    'large attachment' => [413, 'unexpected', 413, 'too_large', false],
    'throttled' => [429, 'unexpected', 429, 'rate_limited', false],
    'mailbox disconnected' => [503, 'outlook_not_connected', 503, 'outlook_not_connected', false],
    'server failure' => [502, 'outlook_unreachable', 502, 'outlook_unreachable', true],
]);

it('rejects unexpected nonempty success responses with 502', function (string $type, string $body): void {
    $url = 'https://forwarder.test/api/public/outlook/me/messages';
    Http::fake([$url => Http::response($body, 200, ['Content-Type' => $type])]);

    expect(fn () => (new OutlookForwarder)->request('GET', '/me/messages'))->toThrow(function (OutlookException $failure): void {
        expect($failure)->status->toBe(502)->reason->toBe('invalid_response')->uncertain->toBeFalse();
    });
    Http::assertSentInOrder([$url]);
})->with([
    'login page' => ['text/html', '<html>private</html>'],
    'truncated JSON' => ['application/json; charset=utf-8', '{"value":'],
]);

it('marks only unresolved writes uncertain when the connection fails with 502', function (string $method, string $path, bool $uncertain): void {
    $url = 'https://forwarder.test/api/public/outlook'.$path;
    Http::fake([$url => Http::failedConnection('private connection details')]);

    expect(fn () => (new OutlookForwarder)->request($method, $path))->toThrow(function (OutlookException $failure) use ($uncertain): void {
        expect($failure)->status->toBe(502)->reason->toBe('outlook_unreachable')->uncertain->toBe($uncertain);
        expect($failure->getMessage())->not->toContain('private connection details');
        expect($failure->getPrevious())->toBeNull();
    });
    Http::assertSentInOrder([$url]);
})->with([
    'read' => ['GET', '/me/mailFolders', false],
    'availability' => ['POST', '/me/calendar/getSchedule', false],
    'email send' => ['POST', '/me/sendMail', true],
    'event edit' => ['PATCH', '/me/events/event-7', true],
]);

it('keeps the stray request guard active in tests even for the configured endpoint', function (): void {
    expect(fn () => (new OutlookForwarder)->request('GET', '/me/messages'))->toThrow(StrayRequestException::class);
    expect(Http::preventingStrayRequests())->toBeTrue();
});
