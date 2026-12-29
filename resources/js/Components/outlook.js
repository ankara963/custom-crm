import { requestKey } from './LeadForm';

const reads = new Set([
    'check',
    'follow-up',
    'folders',
    'messages',
    'message',
    'attachments',
    'attachment',
    'events',
    'calendar',
]);

export async function outlook(operation, params = {}, { signal } = {}) {
    const get = reads.has(operation);
    const write =
        !get && !['availability', 'sync', 'records', 'context', 'links', 'reminders'].includes(operation);
    const options = {
        method: get ? 'GET' : 'POST',
        signal,
        credentials: 'same-origin',
        cache: 'no-store',
        redirect: 'error',
        headers: { Accept: 'application/json' },
    };
    let url = '/outlook/api/' + encodeURIComponent(operation);
    if (get) {
        const query = new URLSearchParams(params);
        if (query.size) url += '?' + query;
    } else {
        const cookie = document.cookie.split('; ').find((value) => value.startsWith('XSRF-TOKEN='));
        options.headers['Content-Type'] = 'application/json';
        options.headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '');
        options.body = JSON.stringify(
            write ? { request_key: requestKey(), ...params, confirmed: true } : params,
        );
    }

    let response;
    let payload;
    try {
        response = await fetch(url, options);
        payload = await response.json();
    } catch (error) {
        if (signal?.aborted) throw error;
        throw Object.assign(
            new Error(
                write
                    ? 'Connection interrupted. Check Outlook before repeating this action.'
                    : 'Could not reach the CRM. Check your connection and try again.',
            ),
            { uncertain: write },
        );
    }
    if (response.ok && payload && Object.hasOwn(payload, 'data')) return payload;

    const expired = [401, 419].includes(response.status);
    const uncertain = write && (payload?.uncertain ?? (response.status >= 500 || response.ok));
    let message = 'Could not complete the Outlook request.';
    if (expired) message = 'Your session has expired. Sign in again.';
    else if (payload?.reason) message = payload.message;
    else if (payload?.errors) message = 'Check the highlighted details and try again.';
    else if (response.status === 429) message = 'Too many requests. Wait a minute and try again.';
    else if (response.status === 413) message = 'The attachment is too large.';
    else if (uncertain) message = 'The result is unknown. Check Outlook before repeating this action.';
    throw Object.assign(new Error(message), {
        errors: payload?.errors,
        reason: payload?.reason,
        uncertain,
        status: response.status,
    });
}
