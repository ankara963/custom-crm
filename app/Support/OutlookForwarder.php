<?php

namespace App\Support;

use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

final class OutlookForwarder
{
    private const ROOTS = ['messages', 'sendMail', 'mailFolders', 'events', 'calendarView', 'calendar'];

    public function configured(): bool
    {
        $base = $this->baseUrl();
        $key = config('services.outlook.key');

        return is_string($key) && preg_match('/^[!-~]+$/D', $key)
            && filter_var($base, FILTER_VALIDATE_URL)
            && preg_match('~^https://[\w.-]+(?::\d+)?(?:/[\w-]+)*/api/public/outlook$~D', $base)
            && strtolower(rtrim(parse_url($base, PHP_URL_HOST), '.')) !== 'graph.microsoft.com';
    }

    private function baseUrl(): string
    {
        $base = rtrim((string) config('services.outlook.url'), '/');

        return parse_url($base, PHP_URL_PATH) === null ? $base.'/api/public/outlook' : $base;
    }

    /** The forwarder allows mail operations but does not expose the Graph profile endpoint. */
    public function identity(): array
    {
        $primary = ContactKeys::email(config('services.outlook.address'));
        $aliases = array_map(ContactKeys::email(...), config('services.outlook.aliases', []));
        $valid = static fn (?string $address): bool => (bool) filter_var($address, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE);

        return ['from' => $valid($primary) ? $primary : null, 'aliases' => array_values(array_unique(array_filter($aliases, $valid)))];
    }

    public function accountKey(): string
    {
        $identity = trim((string) config('services.outlook.mailbox')) ?: config('services.outlook.key');

        return hash_hmac('sha256', $this->baseUrl().'|'.$identity, config('app.key'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     * @param  array<string, string>  $headers
     * @return array{status:int,data:?array,cursor:?string}
     */
    public function request(
        string $method,
        string $path,
        #[\SensitiveParameter] array $query = [],
        #[\SensitiveParameter] ?array $body = null,
        #[\SensitiveParameter] ?string $cursor = null,
        array $headers = [],
    ): array {
        if (! $this->configured()) {
            throw new OutlookException(503, 'not_configured', 'Configure the HTTPS Outlook forwarding URL and API key first.');
        }

        if (! in_array($method, ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'], true) || ! $this->allowedPath($path)) {
            throw new OutlookException(422, 'invalid_request', 'Choose a supported Outlook operation and item.');
        }

        $rawQuery = $cursor === null ? Arr::query($query) : $this->pageQuery($method, $path, $cursor);
        $url = (string) new Uri($this->baseUrl().$path)->withQuery($rawQuery);
        $write = $method !== 'GET' && ! ($method === 'POST' && $path === '/me/calendar/getSchedule');

        $request = Http::connectTimeout(5)->timeout(25)->withoutRedirecting()
            ->acceptJson()->replaceHeaders(Arr::only($headers, ['Prefer', 'ConsistencyLevel', 'Accept', 'Content-Type']))
            ->withToken(config('services.outlook.key'))
            ->preventStrayRequests()->allowStrayRequests(app()->runningUnitTests() ? [] : [$url]);

        try {
            $response = $request->send($method, $url, $body === null ? [] : ['json' => $body]);
        } catch (HttpClientException|TransferException) {
            throw OutlookException::unconfirmed($write);
        }

        $data = $this->responseData($response, $write);
        $next = $data['@odata.nextLink'] ?? null;

        return [
            'status' => $response->status(),
            'data' => $data === null ? null : $this->withoutODataLinks($data),
            'cursor' => $next === null || $method !== 'GET' ? null : $this->pageCursor($path, $next),
        ];
    }

    private function allowedPath(string $path): bool
    {
        $segments = explode('/', $path);
        if (! str_starts_with($path, '/me/') || ! in_array($segments[2], self::ROOTS, true)) {
            return false;
        }

        foreach (array_slice($segments, 3) as $segment) {
            $id = rawurldecode($segment);
            if ($id === '' || rawurlencode($id) !== $segment || preg_match('/[\x00-\x1f\x7f\\\\%?#]/', $id)
                || array_intersect(explode('/', $id), ['.', '..'])) {
                return false;
            }
        }

        return true;
    }

    private function responseData(#[\SensitiveParameter] Response $response, bool $write): ?array
    {
        $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        $json = $type === 'application/json' || str_ends_with($type, '+json');
        if (! $response->successful()) {
            $error = $json ? $response->json('error') : null;

            throw OutlookException::fromStatus($response->status(), $write, is_string($error) ? $error : null);
        }

        if (trim($response->body()) === '') {
            return null;
        }

        if (! $json || ! is_array($response->json())) {
            throw OutlookException::unconfirmed($write, 'invalid_response');
        }

        return $response->json();
    }

    private function withoutODataLinks(#[\SensitiveParameter] array $data): array
    {
        foreach ($data as $key => $value) {
            if (str_contains((string) $key, '@odata.') && ! in_array($key, ['@odata.type', '@odata.count'], true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->withoutODataLinks($value);
            }
        }

        return $data;
    }

    private function pageCursor(string $path, #[\SensitiveParameter] mixed $next): string
    {
        $expected = 'https://graph.microsoft.com/v1.0'.$path;
        [$resource, $query] = array_pad(explode('?', is_string($next) ? $next : '', 2), 2, '');
        if ($resource !== $expected || $query === '' || new Uri()->withQuery($query)->getQuery() !== $query) {
            throw OutlookException::unconfirmed(false, 'invalid_response');
        }

        return Crypt::encryptString(json_encode(['account' => $this->accountKey(), 'resource' => $this->baseUrl().$path, 'query' => $query], JSON_THROW_ON_ERROR));
    }

    private function pageQuery(string $method, string $path, #[\SensitiveParameter] string $cursor): string
    {
        try {
            $page = json_decode(Crypt::decryptString($cursor), true);
        } catch (DecryptException) {
            $page = null;
        }

        if ($method !== 'GET' || ($page['account'] ?? null) !== $this->accountKey() || ($page['resource'] ?? null) !== $this->baseUrl().$path
            || ! is_string($page['query'] ?? null) || base64_decode($cursor, true) === false) {
            throw new OutlookException(422, 'invalid_cursor', 'This Outlook page is no longer valid. Refresh the list.');
        }

        return $page['query'];
    }
}
