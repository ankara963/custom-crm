import { test, shot } from './fixtures';
import { expect } from '@playwright/test';

const button = (root, name) => root.getByRole('button', { name, exact: true });
const local = (dateTime) => ({ dateTime: dateTime + ':00', timeZone: 'America/New_York' });
const event = (id, subject, start, end, location) => ({
    id,
    subject,
    start: local(start),
    end: local(end),
    location: { displayName: location },
});

async function openCalendar(page, session, respond) {
    await session.signIn('alex');
    await page.clock.setFixedTime('2027-01-27T01:00:00Z');
    await page.route('**/outlook/api/**', (route) => {
        const request = route.request();
        const url = new URL(request.url());
        const operation = url.pathname.split('/').at(-1);
        const reply = (data, cursor = null, status = 200) =>
            route.fulfill({ json: { data, cursor, status } });
        if (operation === 'check') return reply({ configured: true, connected: true });
        const params =
            request.method() === 'GET' ? Object.fromEntries(url.searchParams) : request.postDataJSON();
        return respond(operation, params, reply, route);
    });
    await page.goto('/outlook?tab=calendar');
    return page.getByRole('region', { name: 'Shared calendar' });
}

test('Outlook shows the business week, paginates, filters and checks availability without booking', async ({
    page,
    session,
}) => {
    const requests = [];
    const rows = [
        event('one', 'Broker onboarding', '2027-01-26T09:30', '2027-01-26T10:00', 'Conference room'),
        event('two', 'Client follow-up', '2027-01-26T14:00', '2027-01-26T14:30', 'Phone'),
        event('three', 'Sales review', '2027-01-27T10:30', '2027-01-27T11:00', 'Teams'),
    ];
    const calendar = await openCalendar(page, session, (operation, params, reply, route) => {
        requests.push({ operation, params });
        if (operation === 'calendar') {
            if (params.cursor === 'next+/=')
                return reply({
                    value: [event('four', 'Office hours', '2027-01-29T09:00', '2027-01-29T12:00', 'Office')],
                });
            if (params.from === '2027-02-01') return reply({ value: [] });
            return reply({ value: rows }, 'next+/=');
        }
        if (operation === 'events') return reply({ value: [{ ...rows[2], type: 'seriesMaster' }] });
        if (operation === 'availability')
            return reply({
                value: [
                    {
                        scheduleId: 'alex@example.test',
                        scheduleItems: [{ status: 'busy', start: rows[2].start, end: rows[2].end }],
                    },
                    { scheduleId: 'sam@example.test', availabilityView: '0000' },
                    { scheduleId: 'guest@example.test', error: { message: 'Unavailable' } },
                ],
            });
        return route.abort();
    });

    await expect(calendar.getByRole('article')).toHaveCount(3);
    expect(requests[0]).toEqual({ operation: 'calendar', params: { from: '2027-01-25', to: '2027-01-31' } });
    await expect(calendar).toContainText('Today · Jan 26, 2027');
    await expect(calendar.getByRole('article', { name: 'Broker onboarding' })).toContainText('9:30 AM');
    await shot(page, 'outlook-calendar');
    await button(calendar, 'Next page').click();
    await expect(calendar).toContainText('Office hours');
    await button(calendar, 'Previous page').click();
    await expect(calendar).toContainText('Sales review');
    await calendar.getByLabel('From', { exact: true }).fill('2027-02-01');
    await calendar.getByLabel('To', { exact: true }).fill('2027-02-05');
    await button(calendar, 'Apply dates').click();
    await expect(calendar).toContainText('No events in this date range.');
    expect(requests.at(-1).params).toEqual({ from: '2027-02-01', to: '2027-02-05' });
    await button(calendar, 'All events').click();
    await expect(calendar).toContainText('Recurring series');
    await button(calendar, 'Delete').click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('entire recurring series');
    await button(dialog, 'Cancel').click();
    await button(calendar, 'Check availability').click();
    await dialog
        .getByLabel('Email addresses')
        .fill('alex@example.test, sam@example.test, guest@example.test');
    await button(dialog, 'Check schedules').click();
    await expect(dialog).toContainText('Busy · Jan 27, 2027 · 10:30 AM');
    await expect(dialog).toContainText('Free during this window.');
    await expect(dialog).toContainText('Schedule unavailable for this address.');
    expect(requests.at(-1).params).toMatchObject({
        schedules: ['alex@example.test', 'sam@example.test', 'guest@example.test'],
        start: '2027-01-27T09:00',
        end: '2027-01-27T17:00',
        interval: 30,
    });
    expect(requests.map((request) => request.operation)).not.toContain('delete-event');
});

test('Outlook writes one event per confirmation and only updates changed fields', async ({
    page,
    session,
}) => {
    const changes = [];
    let item;
    const calendar = await openCalendar(page, session, (operation, params, reply, route) => {
        if (operation === 'calendar') return reply({ value: item ? [item] : [] });
        changes.push({ operation, params });
        if (operation === 'create-event') {
            item = event('client+1=', params.subject, params.start, params.end, params.location);
            return reply({ id: item.id }, null, 201);
        }
        if (operation === 'update-event') {
            item.subject = params.subject;
            return reply({ id: item.id });
        }
        if (operation === 'delete-event') {
            item = null;
            return reply(null, null, 204);
        }
        return route.abort();
    });

    await expect(calendar).toContainText('No events in this date range.');
    await button(calendar, 'New event').click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Subject').fill('Client call');
    await dialog.getByLabel('Location').fill('Teams');
    await dialog.getByLabel('Notes').fill('Check the application.');
    await dialog.getByLabel('End', { exact: true }).fill('2027-01-27T09:00');
    await button(dialog, 'Review event').click();
    await expect(dialog.getByRole('alert')).toContainText('Choose an end time after the start.');
    await dialog.getByLabel('End', { exact: true }).fill('2027-01-27T11:00');
    await button(dialog, 'Review event').click();
    await expect(dialog).toContainText('No guests will be invited.');
    expect(changes).toHaveLength(0);
    await button(dialog, 'Confirm creation').click();
    await expect(calendar.getByRole('article', { name: 'Client call' })).toContainText('Teams');
    expect(changes[0].params).toMatchObject({
        subject: 'Client call',
        location: 'Teams',
        body: 'Check the application.',
        start: '2027-01-27T10:00',
        end: '2027-01-27T11:00',
        confirmed: true,
    });

    await button(calendar, 'Edit').click();
    await dialog.getByLabel('Subject').fill('Follow-up');
    await button(dialog, 'Review changes').click();
    await expect(dialog).toContainText('Outlook may send updates to attendees.');
    expect(changes).toHaveLength(1);
    await button(dialog, 'Confirm changes').click();
    await expect(calendar.getByRole('article', { name: 'Follow-up' })).toBeVisible();
    expect(changes[1].params).toMatchObject({ event_id: 'client+1=', subject: 'Follow-up', confirmed: true });
    for (const key of ['start', 'end', 'location', 'body']) expect(changes[1].params).not.toHaveProperty(key);

    await button(calendar, 'Delete').click();
    await expect(dialog).toContainText('Follow-up');
    expect(changes).toHaveLength(2);
    await button(dialog, 'Confirm deletion').click();
    await expect(calendar).toContainText('Event deleted.');
    await expect(calendar).toContainText('No events in this date range.');
    expect(changes[2].params).toMatchObject({ event_id: 'client+1=', confirmed: true });
    expect(changes.map(({ operation }) => operation)).toEqual([
        'create-event',
        'update-event',
        'delete-event',
    ]);
    expect(new Set(changes.map(({ params }) => params.request_key)).size).toBe(3);
});

test('Outlook blocks a second confirmation if an event request is interrupted on mobile', async ({
    page,
    session,
}) => {
    let attempts = 0;
    await page.setViewportSize({ width: 390, height: 844 });
    const calendar = await openCalendar(page, session, (operation, params, reply, route) => {
        if (operation === 'calendar') return reply({ value: [] });
        if (operation === 'create-event') attempts++;
        return route.abort('failed');
    });
    await expect(calendar).toContainText('No events in this date range.');
    expect(await calendar.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    await button(calendar, 'New event').click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Subject').fill('Planning call');
    expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    await button(dialog, 'Review event').click();
    await button(dialog, 'Confirm creation').click();
    await expect(dialog.getByRole('alert')).toContainText('Check Outlook before trying again.');
    await expect(button(dialog, 'Confirm creation')).toHaveCount(0);
    expect(attempts).toBe(1);
});
