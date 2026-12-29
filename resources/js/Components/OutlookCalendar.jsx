import {
    CalendarDays,
    CalendarPlus,
    ChevronLeft,
    ChevronRight,
    Clock,
    MapPin,
    RefreshCw,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Dialog, pretty } from './Common';
import { outlook } from './outlook';

// Outlook returns wall times in the business timezone. Do calendar arithmetic without a second conversion.
function shiftDay(day, offset) {
    const date = new Date(day + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + offset);
    if (Number.isNaN(date.valueOf()) || date.getUTCFullYear() > 9999) return '9999-12-31';
    return date.toISOString().slice(0, 10);
}

function thisWeek(today) {
    const weekday = new Date(today + 'T00:00:00Z').getUTCDay();
    const from = shiftDay(today, -((weekday + 6) % 7));
    return { from, to: shiftDay(from, 6) };
}

function when(start, end, allDay = false, includeDay = false) {
    if (!start || !end) return 'Time unavailable';
    const first = start.slice(0, 10);
    const last = end.slice(0, 10);
    const date = includeDay ? pretty(first) + ' · ' : '';
    if (allDay) {
        const through = shiftDay(last, -1);
        return date + 'All day' + (through > first ? ' through ' + pretty(through) : '');
    }
    const time = (value) =>
        new Date(value.slice(0, 16) + ':00Z').toLocaleTimeString('en-US', {
            timeZone: 'UTC',
            hour: 'numeric',
            minute: '2-digit',
        });
    return date + time(start) + ' – ' + (last !== first ? pretty(last) + ' · ' : '') + time(end);
}

export default function OutlookCalendar({ timezone }) {
    const today = new Intl.DateTimeFormat('sv-SE', { timeZone: timezone }).format(new Date());
    const [dates, setDates] = useState(() => thisWeek(today));
    const [view, setView] = useState({ range: dates, pages: [] });
    const [result, setResult] = useState(null);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [dialog, setDialog] = useState(null);
    const { range, pages } = view;
    const loading = !result && !error;
    const tomorrow = shiftDay(today, 1);
    const proposedDay = range?.from > tomorrow ? range.from : tomorrow;

    useEffect(() => {
        const controller = new AbortController();
        const params = { ...range, ...(pages.length && { cursor: pages.at(-1) }) };
        outlook(range ? 'calendar' : 'events', params, { signal: controller.signal })
            .then((response) => {
                if (!controller.signal.aborted) setResult(response);
            })
            .catch((failure) => {
                if (!controller.signal.aborted) setError(failure.message);
            });
        return () => controller.abort();
    }, [view]);

    function visit(nextRange, nextPages = [], message = '') {
        if (nextRange) setDates(nextRange);
        setError('');
        setNotice(message);
        setResult(null);
        setView({ range: nextRange, pages: nextPages });
    }

    function saved(message, eventDate) {
        setDialog(null);
        const outside = range && eventDate && (eventDate < range.from || eventDate > range.to);
        visit(outside ? thisWeek(eventDate) : range, [], message);
    }

    const events = [...(result?.data?.value ?? [])].sort((a, b) =>
        (a.start?.dateTime ?? '').localeCompare(b.start?.dateTime ?? ''),
    );

    return (
        <section className="panel min-w-0" aria-label="Shared calendar">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b p-4 sm:px-5">
                <div>
                    <h2 className="text-base font-semibold">{range ? 'Agenda' : 'All events'}</h2>
                    <p className="mt-0.5 text-[13px] text-muted">
                        {range && pretty(range.from) + ' – ' + pretty(range.to) + ' · '}
                        {timezone.replaceAll('_', ' ')}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <button className="btn" onClick={() => setDialog({ mode: 'availability' })}>
                        <Clock size={15} /> Check availability
                    </button>
                    <button className="btn btn-primary" onClick={() => setDialog({ mode: 'create' })}>
                        <CalendarPlus size={15} /> New event
                    </button>
                </div>
            </header>
            <form
                className="flex flex-wrap items-end gap-2 border-b p-4 sm:px-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    visit(dates);
                }}
            >
                {['from', 'to'].map((field) => (
                    <div key={field} className="min-w-0 grow sm:max-w-44">
                        <label className="label" htmlFor={'calendar-' + field}>
                            {field === 'from' ? 'From' : 'To'}
                        </label>
                        <input
                            className="field"
                            type="date"
                            required
                            id={'calendar-' + field}
                            value={dates[field]}
                            min={field === 'to' ? dates.from : undefined}
                            max={field === 'to' && dates.from ? shiftDay(dates.from, 89) : '9999-12-31'}
                            onChange={(e) => setDates({ ...dates, [field]: e.target.value })}
                        />
                    </div>
                ))}
                <button className="btn min-h-10">Apply dates</button>
                <button
                    type="button"
                    className="btn btn-ghost min-h-10"
                    onClick={() => visit(thisWeek(today))}
                >
                    This week
                </button>
                <button
                    type="button"
                    className="btn btn-ghost min-h-10"
                    aria-pressed={!range}
                    onClick={() => visit(null)}
                >
                    All events
                </button>
                <button
                    type="button"
                    className="icon-btn mb-0.5 ml-auto"
                    aria-label="Refresh calendar"
                    disabled={loading}
                    onClick={() => visit(range)}
                >
                    <RefreshCw size={16} />
                </button>
            </form>
            {notice && (
                <p role="status" className="border-b bg-brand-wash px-5 py-3 text-brand">
                    {notice}
                </p>
            )}
            {loading && (
                <p role="status" className="p-6 text-muted">
                    Loading events…
                </p>
            )}
            {error && (
                <div role="alert" className="flex flex-wrap items-center gap-3 p-5 text-red-800">
                    {error}
                    <button className="btn" onClick={() => visit(range)}>
                        Reload calendar
                    </button>
                </div>
            )}
            {result && !events.length && (
                <div className="flex flex-col items-center gap-3 px-5 py-12 text-muted" role="status">
                    <CalendarDays size={24} />
                    {range ? 'No events in this date range.' : 'No events to display.'}
                </div>
            )}
            {events.map((item, index) => {
                const day = item.start?.dateTime?.slice(0, 10);
                return (
                    <div key={item.id}>
                        {(!index || day !== events[index - 1].start?.dateTime?.slice(0, 10)) && (
                            <h3 className="border-b bg-canvas px-5 py-2 text-xs font-semibold text-muted">
                                {day === today && <span className="text-brand">Today · </span>}
                                {pretty(day)}
                            </h3>
                        )}
                        <article
                            className="flex flex-wrap items-center gap-x-5 gap-y-2 border-b px-5 py-4"
                            aria-label={item.subject || 'Untitled event'}
                        >
                            <p className="w-full text-[13px] font-medium tabular-nums sm:w-44">
                                {when(item.start?.dateTime, item.end?.dateTime, item.isAllDay)}
                            </p>
                            <div className="min-w-0 basis-full wrap-anywhere sm:flex-1">
                                <h4 className="font-semibold">{item.subject || 'Untitled event'}</h4>
                                {item.location?.displayName && (
                                    <p className="mt-1 flex items-start gap-1 text-[13px] text-muted">
                                        <MapPin className="mt-0.5 shrink-0" size={14} />
                                        {item.location.displayName}
                                    </p>
                                )}
                                {item.isCancelled && (
                                    <span className="pill mt-1 bg-red-50 text-red-800">Cancelled</span>
                                )}
                                {item.type === 'seriesMaster' && (
                                    <span className="pill mt-1">Recurring series</span>
                                )}
                            </div>
                            <div className="flex gap-1">
                                {!item.isCancelled && (
                                    <button
                                        className="btn"
                                        onClick={() => setDialog({ mode: 'update', item })}
                                    >
                                        Edit
                                    </button>
                                )}
                                <button
                                    className="btn btn-ghost text-red-700"
                                    onClick={() => setDialog({ mode: 'delete', item })}
                                >
                                    Delete
                                </button>
                            </div>
                        </article>
                    </div>
                );
            })}
            {result && (pages.length > 0 || result.cursor) && (
                <footer className="flex flex-wrap items-center justify-end gap-2 p-4">
                    <span className="mr-auto text-[13px] text-muted">Page {pages.length + 1}</span>
                    <button
                        className="btn"
                        aria-label="Previous page"
                        disabled={!pages.length}
                        onClick={() => visit(range, pages.slice(0, -1))}
                    >
                        <ChevronLeft size={15} />
                        Previous
                    </button>
                    <button
                        className="btn"
                        aria-label="Next page"
                        disabled={!result.cursor}
                        onClick={() => visit(range, [...pages, result.cursor])}
                    >
                        Next
                        <ChevronRight size={15} />
                    </button>
                </footer>
            )}
            {dialog?.mode === 'availability' ? (
                <Availability day={proposedDay} timezone={timezone} close={() => setDialog(null)} />
            ) : (
                dialog && (
                    <EventDialog
                        {...dialog}
                        day={proposedDay}
                        timezone={timezone}
                        saved={saved}
                        close={() => setDialog(null)}
                    />
                )
            )}
        </section>
    );
}

function Times({ values, change, timezone }) {
    return (
        <div>
            <div className="grid gap-3 sm:grid-cols-2">
                {['start', 'end'].map((name) => (
                    <div key={name} className="min-w-0">
                        <label className="label" htmlFor={'event-' + name}>
                            {name === 'start' ? 'Start' : 'End'}
                        </label>
                        <input
                            className="field px-2"
                            id={'event-' + name}
                            name={name}
                            required
                            type="datetime-local"
                            max="9999-12-31T23:59"
                            value={values[name]}
                            onChange={change}
                        />
                    </div>
                ))}
            </div>
            <p className="mt-2 text-xs text-muted">Times in {timezone.replaceAll('_', ' ')}</p>
        </div>
    );
}

function failureMessage(error) {
    return (
        Object.values(error.errors ?? {})
            .flat()
            .join(' ') || error.message
    );
}

function EventDialog({ mode, item, day, timezone, saved, close }) {
    const creating = mode === 'create';
    const deleting = mode === 'delete';
    const initial = {
        subject: item?.subject ?? '',
        location: item?.location?.displayName ?? '',
        start: item?.start?.dateTime?.slice(0, 16) ?? day + 'T10:00',
        end: item?.end?.dateTime?.slice(0, 16) ?? day + 'T10:30',
        ...(creating && { body: '' }),
    };
    const [values, setValues] = useState(initial);
    const [review, setReview] = useState(deleting);
    const [busy, setBusy] = useState(false);
    const [uncertain, setUncertain] = useState(false);
    const [error, setError] = useState('');
    const submitting = useRef(false);
    const message = useRef(null);
    const changed = Object.fromEntries(
        Object.entries(values).filter(([name, value]) => value !== initial[name]),
    );
    const dirty = Object.keys(changed).length > 0;
    if ('start' in changed || 'end' in changed) {
        changed.start = values.start;
        changed.end = values.end;
    }

    useEffect(() => {
        if (error || review) message.current?.focus();
    }, [error, review]);

    function change(e) {
        setValues({ ...values, [e.target.name]: e.target.value });
        setError('');
    }

    function dismiss() {
        if (!busy && (uncertain || !dirty || window.confirm('Discard unsaved event changes?'))) close();
    }

    function preview(e) {
        e.preventDefault();
        if (!values.subject.trim()) return setError('Enter a subject.');
        if (values.end <= values.start) return setError('Choose an end time after the start.');
        setError('');
        setReview(true);
    }

    async function submit() {
        if (!review || submitting.current || uncertain) return;
        submitting.current = true;
        setBusy(true);
        setError('');
        try {
            await outlook(mode + '-event', creating ? values : { event_id: item.id, ...changed });
            saved(
                creating ? 'Event created.' : deleting ? 'Event deleted.' : 'Event updated.',
                !deleting && values.start.slice(0, 10),
            );
        } catch (failure) {
            setUncertain(!!failure.uncertain);
            setError(
                failure.uncertain
                    ? 'The change may have gone through. Check Outlook before trying again.'
                    : failureMessage(failure),
            );
            setBusy(false);
            submitting.current = false;
        }
    }

    return (
        <Dialog title={creating ? 'New event' : deleting ? 'Delete event' : 'Edit event'} onClose={dismiss}>
            {review ? (
                <div className="dialog-body wrap-anywhere">
                    <div ref={error ? null : message} tabIndex={-1}>
                        <h3 className="font-semibold">{values.subject || 'Untitled event'}</h3>
                        <p className="mt-1 text-[13px]">
                            {when(values.start, values.end, item?.isAllDay, true)} ·{' '}
                            {timezone.replaceAll('_', ' ')}
                        </p>
                        {values.location && <p className="mt-1 text-muted">{values.location}</p>}
                        {values.body && (
                            <p className="mt-3 max-h-40 overflow-auto whitespace-pre-wrap">{values.body}</p>
                        )}
                    </div>
                    <div className="space-y-1 rounded-lg bg-amber-50 p-3 text-[13px] text-amber-950">
                        {creating ? (
                            <p>
                                This adds an event to the shared Outlook calendar. No guests will be invited.
                            </p>
                        ) : (
                            <>
                                <p>
                                    This will {deleting ? 'delete' : 'update'}{' '}
                                    {item.type === 'seriesMaster'
                                        ? 'the entire recurring series'
                                        : 'this event'}{' '}
                                    on the shared Outlook calendar.
                                </p>
                                <p>Outlook may send {deleting ? 'cancellations' : 'updates'} to attendees.</p>
                                {item.attendees?.length > 0 && (
                                    <p>
                                        {item.attendees
                                            .map((person) => person.emailAddress?.address)
                                            .filter(Boolean)
                                            .join(', ')}
                                    </p>
                                )}
                            </>
                        )}
                    </div>
                </div>
            ) : (
                <form id="outlook-event" className="dialog-body" onSubmit={preview}>
                    <div>
                        <label htmlFor="event-subject" className="label">
                            Subject
                        </label>
                        <input
                            id="event-subject"
                            name="subject"
                            data-focus
                            className="field"
                            required
                            maxLength={255}
                            value={values.subject}
                            onChange={change}
                        />
                    </div>
                    {item?.isAllDay ? (
                        <p>{when(values.start, values.end, true, true)}</p>
                    ) : (
                        <Times values={values} change={change} timezone={timezone} />
                    )}
                    <div>
                        <label htmlFor="event-location" className="label">
                            Location
                        </label>
                        <input
                            id="event-location"
                            name="location"
                            className="field"
                            maxLength={255}
                            value={values.location}
                            onChange={change}
                        />
                    </div>
                    {creating && (
                        <div>
                            <label htmlFor="event-notes" className="label">
                                Notes
                            </label>
                            <textarea
                                id="event-notes"
                                name="body"
                                className="field"
                                rows={3}
                                maxLength={100000}
                                value={values.body}
                                onChange={change}
                            />
                        </div>
                    )}
                </form>
            )}
            {error && (
                <p ref={message} className="error mx-5 mb-4" role="alert" tabIndex={-1}>
                    {error}
                </p>
            )}
            <footer className="dialog-footer">
                <button className="btn" disabled={busy} onClick={dismiss}>
                    {uncertain ? 'Close' : 'Cancel'}
                </button>
                {!uncertain &&
                    (review ? (
                        <>
                            {!deleting && (
                                <button
                                    className="btn"
                                    disabled={busy}
                                    onClick={() => {
                                        setReview(false);
                                        setError('');
                                    }}
                                >
                                    Back
                                </button>
                            )}
                            <button
                                className={deleting ? 'btn btn-danger' : 'btn btn-primary'}
                                disabled={busy}
                                onClick={submit}
                            >
                                {busy
                                    ? 'Saving…'
                                    : creating
                                      ? 'Confirm creation'
                                      : deleting
                                        ? 'Confirm deletion'
                                        : 'Confirm changes'}
                            </button>
                        </>
                    ) : (
                        <button
                            type="submit"
                            form="outlook-event"
                            className="btn btn-primary"
                            disabled={!dirty}
                        >
                            {creating ? 'Review event' : 'Review changes'}
                        </button>
                    ))}
            </footer>
        </Dialog>
    );
}

function Availability({ day, timezone, close }) {
    const [values, setValues] = useState({ addresses: '', start: day + 'T09:00', end: day + 'T17:00' });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [rows, setRows] = useState(null);

    function change(e) {
        setValues({ ...values, [e.target.name]: e.target.value });
        setError('');
        setRows(null);
    }

    async function check(e) {
        e.preventDefault();
        if (busy) return;
        const { addresses, start, end } = values;
        const schedules = [
            ...new Set(
                addresses
                    .trim()
                    .split(/[,;\s]+/)
                    .filter(Boolean),
            ),
        ];
        if (!schedules.length || schedules.length > 20) return setError('Enter up to 20 email addresses.');
        if (end <= start) return setError('Choose an end time after the start.');
        setBusy(true);
        setRows(null);
        setError('');
        try {
            const { data } = await outlook('availability', { schedules, start, end, interval: 30 });
            setRows(data?.value ?? []);
        } catch (failure) {
            setError(failureMessage(failure));
        } finally {
            setBusy(false);
        }
    }

    return (
        <Dialog title="Check availability" onClose={close}>
            <form onSubmit={check}>
                <fieldset className="dialog-body min-w-0" disabled={busy}>
                    <div>
                        <label htmlFor="schedule-addresses" className="label">
                            Email addresses
                        </label>
                        <input
                            data-focus
                            className="field"
                            name="addresses"
                            id="schedule-addresses"
                            value={values.addresses}
                            onChange={change}
                            required
                        />
                        <p className="mt-2 text-xs text-muted">
                            Separate up to 20 addresses with commas. No invitations will be sent.
                        </p>
                    </div>
                    <Times values={values} change={change} timezone={timezone} />
                    {error && (
                        <p role="alert" className="error">
                            {error}
                        </p>
                    )}
                    {rows && (
                        <div
                            role="status"
                            className="divide-y rounded-lg border bg-canvas text-[13px] wrap-anywhere"
                        >
                            {!rows.length && <p className="p-3">No schedules returned.</p>}
                            {rows.map((row, index) => (
                                <div key={index} className="space-y-1 p-3">
                                    <p className="font-semibold">{row.scheduleId}</p>
                                    {row.error ? (
                                        <p className="error">Schedule unavailable for this address.</p>
                                    ) : (
                                        <Schedule row={row} />
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </fieldset>
                <footer className="dialog-footer">
                    <button type="button" className="btn" onClick={close}>
                        Close
                    </button>
                    <button className="btn btn-primary" disabled={busy}>
                        {busy ? 'Checking…' : 'Check schedules'}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

function Schedule({ row }) {
    const labels = {
        free: 'Free',
        tentative: 'Tentative',
        busy: 'Busy',
        oof: 'Out of office',
        workingElsewhere: 'Working elsewhere',
    };
    if (row.scheduleItems?.length) {
        return row.scheduleItems.map((item, index) => (
            <p key={index}>
                {labels[item.status] ?? 'Unknown'} ·{' '}
                {when(item.start?.dateTime, item.end?.dateTime, false, true)}
            </p>
        ));
    }
    if (!row.availabilityView) return <p>No availability information.</p>;
    return (
        <p>
            {/^0+$/.test(row.availabilityView)
                ? 'Free during this window.'
                : 'Some time slots are unavailable.'}
        </p>
    );
}
