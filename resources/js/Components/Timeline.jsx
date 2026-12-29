import { Link, usePage, useRemember } from '@inertiajs/react';
import RecordEmailAction from './RecordEmailAction';
import { ArrowRight, ChevronDown, Mail } from 'lucide-react';
import { Avatar, pretty } from './Common';

const eventNames = {
    created: 'Lead created',
    updated: 'Details updated',
    reassigned: 'Owner changed',
    parked: 'Lead parked',
    restored: 'Lead restored',
    call: 'Call logged',
    email: 'Email logged',
    note: 'Note added',
    task_scheduled: 'Activity scheduled',
    task_rescheduled: 'Activity rescheduled',
    task_canceled: 'Activity canceled',
    task_completed: 'Activity completed',
    task_reassigned: 'Activity reassigned',
    converted: 'Lead converted',
    given: 'Quote given',
    pending: 'Stage changed',
    declined: 'Quote declined',
    postponed: 'Follow-up postponed',
    resumed: 'Follow-up resumed',
    reopened: 'Deal reopened',
    restricted: 'Do not contact',
    permission: 'Contact permission restored',
    draft: 'Quote draft saved',
    signature: 'Signed agreement recorded',
    receipt: 'Sample payment recorded',
    payment_reallocated: 'Payment split updated',
    closed: 'Deal closed',
    completed: 'Work completed',
};
const title = (type) => eventNames[type] ?? type.replaceAll('_', ' ');

export function withProviderEvents(events, providerEvents) {
    return [...events, ...providerEvents].sort(
        (a, b) => Date.parse(b.occurred_at) - Date.parse(a.occurred_at),
    );
}

export function CommunicationByline({ event, item, customer }) {
    const { timezone } = usePage().props;
    const details = event?.changes ?? {};
    const direction = details.Direction ?? item?.direction;
    const source = details.Origin?.toLowerCase() ?? item?.origin;
    const participant = details.Participant ?? item?.participant?.name;
    const recorder = details.Recorder ?? event?.actor?.name ?? item?.recorder?.name;
    const email = (event?.type ?? item?.kind) === 'email';
    const simulated = email && source === 'simulated';
    const credit =
        {
            outlook: 'Outlook · ' + participant + (direction === 'inbound' ? ' · ' + recorder : ''),
            dialer: 'Dialer · Performed by ' + participant,
            simulated: 'Simulated and recorded by ' + recorder,
            manual: 'Manual log · Recorded by ' + recorder,
        }[source] ?? 'Origin unknown · Recorded by ' + recorder;
    // Earlier events stored the staff participant and, for previews, just the fictional address.
    const address = (value, side) => {
        if (!direction) return value || 'Unknown';
        if (direction === side) return value || participant || 'Unknown staff';
        if (simulated) return value ? 'Fictional customer (' + value + ')' : 'Fictional customer';
        return value || customer || 'Customer';
    };
    return (
        <div className="mt-1 space-y-1 text-[13px] wrap-anywhere">
            <p>
                <span className="text-muted">From</span> {address(details.Sender, 'outbound')}
                <span className="text-muted"> · To</span> {address(details.Recipient, 'inbound')}
            </p>
            <p className="text-xs text-muted">
                {!item && direction && <span className="capitalize">{direction} · </span>}
                {credit}
                {!email && source !== 'dialer' && participant && ' · Performed by ' + participant}
                {item && ' · ' + pretty(item.occurred_at, timezone, true)}
            </p>
        </div>
    );
}

function Changes({ event, blocked }) {
    const { timezone, auth } = usePage().props;
    const { source_type: source, source_id: id } = event;
    const reply =
        !blocked &&
        auth.canOutlook &&
        source === 'outlook' &&
        event.previewable &&
        event.changes.Direction === 'inbound';
    const href = ['outlook', 'dialer'].includes(source)
        ? event.lead_id
            ? '/leads/' + event.lead_id + '#interactions'
            : '/contacts/' + event.contact_id
        : event.changes?.['Invoice ID'] && ['signature', 'receipt'].includes(source)
          ? '/invoices/' + event.changes['Invoice ID']
          : source === 'contact'
            ? '/contacts/' + id
            : source === 'quote'
              ? '/quotes/' + id
              : source === 'deal'
                ? '/deals/' + id
                : '/leads/' +
                  event.lead_id +
                  (source === 'task' ? '?task=' + id : source === 'interaction' ? '?interaction=' + id : '');
    return (
        <div className="mt-3 rounded-lg border bg-canvas p-3">
            <div className="mb-2 flex flex-wrap justify-between gap-2">
                <strong className="font-medium">{title(event.type)}</strong>
                {reply ? (
                    <RecordEmailAction event={event} />
                ) : (
                    <Link href={href} className="text-[13px] font-medium text-brand hover:underline">
                        {'Open ' +
                            (href.startsWith('/invoices/')
                                ? 'invoice'
                                : ['dialer', 'outlook'].includes(source)
                                  ? 'record'
                                  : source || 'lead')}{' '}
                        ↗
                    </Link>
                )}
            </div>
            <dl className="space-y-1.5 text-[13px]">
                {Object.entries(event.changes || {}).map(([key, delta]) => (
                    <div key={key} className="grid gap-1 sm:grid-cols-[146px_1fr]">
                        <dt className="text-muted">
                            {key === 'Participant'
                                ? event.type === 'email'
                                    ? 'Staff participant'
                                    : 'Performed by'
                                : key}
                        </dt>
                        <dd className="min-w-0 whitespace-pre-wrap wrap-anywhere">
                            {delta?.old != null && (
                                <>
                                    <span className="text-muted">{delta.old}</span>
                                    <ArrowRight
                                        aria-label="changed to"
                                        className="mx-2 inline-block"
                                        size={14}
                                    />
                                </>
                            )}
                            {typeof delta === 'object' ? String(delta?.new ?? 'Cleared') : String(delta)}
                        </dd>
                    </div>
                ))}
            </dl>
            <p className="mt-3 text-xs text-muted">
                Occurred {pretty(event.occurred_at, timezone, true)} · Recorded{' '}
                {pretty(event.created_at, timezone, true)} by {event.changes?.Recorder ?? event.actor.name}
            </p>
        </div>
    );
}

export default function Timeline({ events, records, customer, blocked = false }) {
    const { staff, timezone, auth, generation, lead, contact, deal } = usePage().props;
    const [filters, setFilters] = useRemember(
        {},
        ['timeline', generation, auth.user.id, lead?.id, contact?.id, deal?.id].join('/'),
    );
    const filter = (key) => ({
        value: filters[key] || '',
        onChange: (e) => setFilters({ ...filters, [key]: e.target.value }),
    });
    const day = new Intl.DateTimeFormat('sv-SE', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    });
    const groups = new Map();
    for (const event of events) {
        const key = [event.lead_id, event.actor_id, event.action_id || event.id].join('/');
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(event);
    }
    const items = [...groups.values()].filter((group) =>
        group.some(
            (e) =>
                (!filters.lead || String(e.lead_id) === filters.lead) &&
                (!filters.type || e.type === filters.type) &&
                (!filters.origin || e.changes?.Origin === filters.origin) &&
                (!filters.staff ||
                    String(e.actor_id) === filters.staff ||
                    e.changes?.Participant === staff.find((s) => String(s.id) === filters.staff)?.name) &&
                (!filters.date || day.format(new Date(e.occurred_at)) === filters.date),
        ),
    );
    return (
        <section className="panel">
            <div className="flex flex-wrap items-center gap-2 border-b p-4">
                {records && (
                    <select
                        aria-label="Filter by job"
                        className="field w-auto max-w-full"
                        {...filter('lead')}
                    >
                        <option value="">All jobs</option>
                        {records.map((r) => (
                            <option key={r.id} value={r.id}>
                                {r.deal?.name || r.name} · #{r.id}
                            </option>
                        ))}
                    </select>
                )}
                <select aria-label="Event type" className="field w-auto max-w-full" {...filter('type')}>
                    <option value="">All events</option>
                    {[...new Set(events.map((e) => e.type))].map((t) => (
                        <option key={t} value={t}>
                            {title(t)}
                        </option>
                    ))}
                </select>
                <select aria-label="Activity origin" className="field w-auto" {...filter('origin')}>
                    <option value="">All origins</option>
                    <option>Manual</option>
                    <option>Simulated</option>
                    <option>Dialer</option>
                    {auth.canOutlook && <option>Outlook</option>}
                    <option>Unknown</option>
                </select>
                <select aria-label="Filter by staff" className="field w-auto" {...filter('staff')}>
                    <option value="">All staff</option>
                    {staff.map((user) => (
                        <option key={user.id} value={user.id}>
                            {user.name}
                        </option>
                    ))}
                </select>
                <input aria-label="Event date" className="field w-auto" type="date" {...filter('date')} />
                <button className="btn btn-ghost text-brand" onClick={() => setFilters({})}>
                    Clear filters
                </button>
            </div>
            {!items.length && (
                <p className="p-8 text-center text-muted">No activity matches these filters.</p>
            )}
            <ol className="divide-y">
                {items.map((group) => {
                    const event =
                        group.find((e) =>
                            ['call', 'email', 'given', 'completed', 'receipt', 'signature'].includes(e.type),
                        ) || group[0];
                    const scheduled = group.find((e) => e.type === 'task_scheduled')?.changes;
                    const record = records?.find((r) => r.id === event.lead_id);
                    return (
                        <li key={event.id}>
                            <details className="group p-4 sm:px-5">
                                <summary className="flex list-none flex-wrap items-center gap-3">
                                    {event.type === 'email' ? (
                                        <Mail size={19} className="text-brand" aria-hidden="true" />
                                    ) : (
                                        <Avatar name={event.actor.name} />
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <h3 className="font-semibold wrap-anywhere">
                                            {!['call', 'email'].includes(event.type) &&
                                                event.changes?.Origin && (
                                                    <span className="pill mr-1 bg-emerald-50 text-brand">
                                                        {event.changes.Origin}
                                                    </span>
                                                )}
                                            {title(event.type)}{' '}
                                            {['call', 'email'].includes(event.type) ? (
                                                event.type === 'email' &&
                                                event.changes?.Subject &&
                                                '· ' + event.changes.Subject
                                            ) : (
                                                <span className="font-normal text-muted">
                                                    {event.changes?.Participant
                                                        ? '· Performed by ' +
                                                          event.changes.Participant +
                                                          ' · Recorded by ' +
                                                          event.actor.name
                                                        : 'by ' + event.actor.name}
                                                </span>
                                            )}
                                        </h3>
                                        {['call', 'email'].includes(event.type) && (
                                            <CommunicationByline
                                                event={event}
                                                customer={record?.name ?? customer}
                                            />
                                        )}
                                        {record && (
                                            <p className="text-xs text-muted">
                                                {record.deal?.name || record.name} · #{record.id}
                                            </p>
                                        )}
                                        {event.changes?.Outcome && (
                                            <p className="mt-1 text-[13px] text-brand">
                                                {event.changes.Outcome}
                                                {scheduled?.Due ? ' · Next call ' + scheduled.Due : ''}
                                                {scheduled?.Assignee &&
                                                    ' · Assigned to ' + scheduled.Assignee}
                                            </p>
                                        )}
                                        {event.type === 'note' && (
                                            <p className="mt-1 line-clamp-2 wrap-anywhere text-muted">
                                                {event.changes.Note}
                                            </p>
                                        )}
                                    </div>
                                    <time dateTime={event.occurred_at} className="text-xs text-muted">
                                        {pretty(event.occurred_at, timezone, true)}
                                    </time>
                                    <ChevronDown size={15} className="text-muted group-open:rotate-180" />
                                </summary>
                                {group.map((item) => (
                                    <Changes
                                        key={item.id}
                                        event={item}
                                        blocked={blocked || record?.outreach?.blocked || record?.parked_at}
                                    />
                                ))}
                            </details>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
