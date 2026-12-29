import { usePage, useRemember } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, ChevronDown, FlaskConical, Mail, NotebookPen } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Dialog, pretty } from './Common';
import ActivityPanel from './ActivityPanel';
import { PreviewPanel } from './CommunicationPreviews';
import RecordEmailAction, { emailTarget, readRecordEmail } from './RecordEmailAction';
import { CommunicationByline } from './Timeline';

function jobName(record) {
    return record.deal
        ? record.deal.name + ' · Deal #' + record.deal.id
        : record.name + ' · Lead #' + record.id;
}

function OutlookPreview({ event, blocked }) {
    const [result, setResult] = useState(null);
    const [attempt, setAttempt] = useState(0);
    useEffect(() => {
        if (!event.previewable) return;
        const controller = new AbortController();
        readRecordEmail(event, controller.signal)
            .then(({ data }) => {
                if (!controller.signal.aborted) setResult({ message: data });
            })
            .catch((error) => {
                if (!controller.signal.aborted) setResult({ error });
            });
        return () => controller.abort();
    }, [event.source_id, event.lead_id, event.contact_id, event.previewable, attempt]);

    if (!event.previewable)
        return (
            <p className="text-muted">
                Only the activity details are available. This message has no verified Outlook reference.
            </p>
        );
    if (!result)
        return (
            <p role="status" className="text-muted">
                Opening the linked message…
            </p>
        );
    if (result.error)
        return (
            <p role="alert" className="error">
                {result.error.message}{' '}
                <button
                    type="button"
                    className="btn"
                    onClick={() => {
                        setResult(null);
                        setAttempt(attempt + 1);
                    }}
                >
                    Retry preview
                </button>
            </p>
        );
    const { message } = result;
    return (
        <>
            <h4 className="font-semibold">{message.subject || 'No subject'}</h4>
            <p className="max-h-72 overflow-y-auto whitespace-pre-wrap wrap-anywhere" tabIndex={0}>
                {message.body?.content || message.bodyPreview || 'No message text available.'}
            </p>
            {message.hasAttachments && (
                <p className="text-xs text-muted">Attachments are available in Outlook.</p>
            )}
            {!blocked &&
                (message.outreach?.blocked ? (
                    <p className="text-amber-900">
                        Check the current link and contact preference before replying.
                    </p>
                ) : (
                    <RecordEmailAction event={event} message={message} />
                ))}
        </>
    );
}

function EmailRow({ event, record, open, onToggle }) {
    const { timezone, auth, emailRestricted } = usePage().props;
    const { Direction, Sender, Recipient, Subject, Summary, Origin, Participant, Outcome } = event.changes;
    const incoming = Direction === 'inbound';
    const Arrow = incoming ? ArrowDownLeft : ArrowUpRight;
    const counterpart = (incoming ? Sender : Recipient) || record?.name || 'Customer';
    const live = event.source_type === 'outlook' && auth.canOutlook;
    const blocked = emailRestricted || record?.outreach.blocked || record?.parked_at;
    const subject = Subject || (live ? 'Outlook message' : 'No subject');
    const staff = Participant || event.actor.name;
    const outcome = live
        ? { Accepted: 'Accepted by Outlook', Unknown: 'Status unknown' }[Outcome] || Outcome
        : Outcome;
    const date = pretty(event.occurred_at, timezone, true);
    return (
        <li>
            <button
                type="button"
                aria-expanded={open}
                aria-label={[
                    subject.slice(0, 80),
                    (incoming ? 'From ' : 'To ') + counterpart.slice(0, 42),
                    Origin,
                    date,
                ].join(' · ')}
                onClick={onToggle}
                className="group flex w-full items-center gap-3 px-4 py-3.5 text-left hover:bg-canvas focus-visible:-outline-offset-4 aria-expanded:bg-canvas sm:px-5"
            >
                <span
                    className={
                        'hidden size-8 shrink-0 items-center justify-center rounded-full sm:flex ' +
                        (incoming ? 'bg-emerald-50 text-brand' : 'bg-blue-50 text-blue-800')
                    }
                >
                    <Arrow size={16} aria-hidden />
                </span>
                <span className="grid min-w-0 flex-1 gap-1.5 sm:grid-cols-[minmax(0,1fr)_minmax(8rem,24%)_minmax(8rem,20%)] sm:items-center sm:gap-4">
                    <span className="min-w-0">
                        <span className="block truncate font-semibold text-ink">{subject}</span>
                        <span className="block truncate text-[13px] text-muted">
                            {incoming ? 'From' : 'To'} {counterpart}
                        </span>
                        <span className="block truncate text-xs text-muted">
                            {record ? jobName(record) : 'Contact only'}
                        </span>
                    </span>
                    <span className="flex flex-wrap items-center gap-1.5 wrap-anywhere">
                        <span
                            className={
                                'pill ' +
                                (live
                                    ? 'bg-blue-50 text-blue-900'
                                    : Origin === 'Simulated'
                                      ? 'bg-amber-50 text-amber-900'
                                      : '')
                            }
                        >
                            {Origin || 'Unknown'}
                        </span>
                        <span className="text-xs">{outcome || 'Logged'}</span>
                    </span>
                    <span className="flex flex-wrap items-center gap-x-2 text-xs text-muted sm:block sm:text-right">
                        <time className="sm:block" dateTime={event.occurred_at}>
                            {date}
                        </time>
                        <span className="wrap-anywhere">{staff}</span>
                    </span>
                </span>
                <ChevronDown aria-hidden size={16} className="text-muted group-aria-expanded:rotate-180" />
            </button>
            {open && (
                <section
                    aria-label="Email details"
                    className="space-y-3 border-t bg-canvas px-4 py-4 text-[13px] wrap-anywhere sm:pr-8 sm:pl-16"
                >
                    <CommunicationByline event={event} customer={record?.name} />
                    {live ? (
                        <OutlookPreview event={event} blocked={blocked} />
                    ) : (
                        <>
                            <h4 className="font-semibold">{subject}</h4>
                            <p className="whitespace-pre-wrap">{Summary || 'No summary recorded.'}</p>
                        </>
                    )}
                </section>
            )}
        </li>
    );
}

export default function RecordEmails({ events, records, current, contact }) {
    const { auth, deal, emailRestricted, timezone, generation } = usePage().props;
    const key = [generation, auth.user.id, deal?.id, current?.id, contact?.contact_id].join('/');
    const [filters, setFilters] = useRemember(
        { job: String(current?.id ?? ''), source: '' },
        'Emails:' + key,
    );
    const [open, setOpen] = useState(null);
    const [action, setAction] = useState(null);
    const [notice, setNotice] = useState('');
    const [demo, setDemo] = useState(false);
    const selected = records.find((lead) => String(lead.id) === filters.job);
    const target = selected ? emailTarget(selected) : contact;
    const restricted =
        target?.blocked ||
        selected?.parked_at ||
        current?.outreach.blocked ||
        current?.parked_at ||
        emailRestricted;
    const choices = selected ? [selected] : records;
    const byId = new Map(records.map((lead) => [lead.id, lead]));
    const rows = events.filter(
        (event) =>
            event.type === 'email' &&
            (!filters.job || String(event.lead_id) === filters.job) &&
            (!filters.source || filters.source === event.changes.Origin),
    );
    function filter(change) {
        setFilters({ ...filters, ...change });
        setOpen(null);
        setDemo(false);
        setNotice('');
    }
    function start(mode, record) {
        setNotice('');
        setAction({ mode, record: record || (choices.length === 1 ? choices[0] : null) });
    }
    const close = () => setAction(null);
    return (
        <section className="panel" aria-labelledby="record-emails">
            <header className="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-5">
                <div>
                    <h2 className="text-base font-semibold" id="record-emails" tabIndex={-1}>
                        Emails
                    </h2>
                    <p className="mt-1 text-xs text-muted wrap-anywhere">
                        {selected ? jobName(selected) : 'All contact emails'} ·{' '}
                        {timezone.replaceAll('_', ' ')}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {!restricted && target && (
                        <RecordEmailAction key={filters.job} outreach={target} primary />
                    )}
                    <button
                        type="button"
                        className="btn"
                        disabled={!choices.length || !!selected?.parked_at}
                        onClick={() => start('log')}
                    >
                        <NotebookPen aria-hidden size={15} />
                        Log email
                    </button>
                    {choices.length > 0 && (
                        <button
                            type="button"
                            className="btn btn-ghost"
                            aria-expanded={demo}
                            onClick={() => setDemo(!demo)}
                        >
                            <FlaskConical aria-hidden size={15} />
                            Demo tools
                            <ChevronDown aria-hidden size={14} />
                        </button>
                    )}
                </div>
                {demo && (
                    <div className="flex basis-full flex-wrap items-center justify-between gap-2 rounded-lg bg-canvas p-3 text-[13px] text-muted">
                        <span>Try a fictional email. Nothing leaves the CRM.</span>
                        <button
                            type="button"
                            className="btn"
                            disabled={!!restricted || choices.every((r) => r.outreach.blocked || r.parked_at)}
                            onClick={() => start('demo')}
                        >
                            Simulate email
                        </button>
                    </div>
                )}
                {restricted && (
                    <p className="basis-full text-[13px] text-amber-900">
                        {selected?.parked_at
                            ? 'Restore this inquiry before adding activity.'
                            : 'Outbound email is paused. You can still log received email.'}
                    </p>
                )}
                {!restricted && auth.canOutlook && !target?.email && (
                    <p className="basis-full text-[13px] text-muted">
                        Add a current email address to send mail.
                    </p>
                )}
                {!choices.length && (
                    <p className="basis-full text-[13px] text-muted">Start an inquiry to log activity.</p>
                )}
                {notice && (
                    <p className="basis-full text-brand" role="status">
                        {notice}
                    </p>
                )}
            </header>
            <div className="flex flex-wrap items-center gap-2 border-y bg-canvas px-4 py-2.5 sm:px-5">
                {current && contact && (
                    <div
                        className="flex max-w-full rounded-lg border bg-white p-0.5"
                        role="group"
                        aria-label="Email scope"
                    >
                        {[
                            [String(current.id), deal ? 'This deal' : 'This lead'],
                            ['', 'All contact emails'],
                        ].map(([value, label]) => (
                            <button
                                type="button"
                                className="min-h-9 rounded-md px-2 text-[13px] font-medium text-muted aria-pressed:bg-brand aria-pressed:text-white"
                                key={value}
                                aria-pressed={filters.job === value}
                                onClick={() => filter({ job: value })}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                )}
                {!current && records.length > 0 && (
                    <select
                        aria-label="Filter emails by job"
                        className="field w-auto max-w-full"
                        value={filters.job}
                        onChange={(e) => filter({ job: e.target.value })}
                    >
                        <option value="">All contact emails</option>
                        {records.map((record) => (
                            <option key={record.id} value={record.id}>
                                {jobName(record)}
                            </option>
                        ))}
                    </select>
                )}
                <select
                    aria-label="Email source"
                    className="field w-auto max-w-full"
                    value={filters.source}
                    onChange={(e) => filter({ source: e.target.value })}
                >
                    <option value="">All sources</option>
                    {auth.canOutlook && <option>Outlook</option>}
                    <option>Manual</option>
                    <option>Simulated</option>
                </select>
                <p className="ml-auto text-xs text-muted" role="status">
                    {rows.length} {rows.length === 1 ? 'email' : 'emails'}
                </p>
            </div>
            {rows.length ? (
                <ul className="divide-y">
                    {rows.map((event) => (
                        <EmailRow
                            key={event.id}
                            event={event}
                            record={byId.get(event.lead_id)}
                            open={open === event.id}
                            onToggle={() => setOpen(open === event.id ? null : event.id)}
                        />
                    ))}
                </ul>
            ) : (
                <div className="space-y-1 p-7 text-center">
                    <Mail size={23} aria-hidden className="mx-auto mb-3 text-muted" />
                    <p className="font-medium">
                        {filters.source ? 'No matching emails' : 'No emails recorded here yet'}
                    </p>
                    {filters.source ? (
                        <button
                            type="button"
                            className="btn btn-ghost text-brand"
                            onClick={() => filter({ source: '' })}
                        >
                            Show all sources
                        </button>
                    ) : (
                        <p className="text-[13px] text-muted">Use Log email for past conversations.</p>
                    )}
                </div>
            )}
            {action && !action.record && (
                <Dialog title="Choose a job or inquiry" onClose={close}>
                    <div className="dialog-body">
                        <p>
                            Choose where to record this {action.mode === 'demo' ? 'simulated' : 'past'} email.
                        </p>
                        {choices.map((record) => (
                            <button
                                type="button"
                                className="block min-h-11 w-full rounded-lg border p-3 text-left font-medium wrap-anywhere hover:bg-canvas"
                                key={record.id}
                                disabled={
                                    !!record.parked_at || (action.mode === 'demo' && record.outreach.blocked)
                                }
                                onClick={() => start(action.mode, record)}
                            >
                                {jobName(record)}
                                {record.parked_at
                                    ? ' · Parked'
                                    : record.outreach.blocked
                                      ? ' · Inbound only'
                                      : ''}
                            </button>
                        ))}
                    </div>
                </Dialog>
            )}
            {action?.record && action.mode === 'log' && (
                <ActivityPanel
                    action="email"
                    lead={action.record}
                    onClose={(saved) => {
                        if (saved) {
                            setNotice(
                                'Email logged on ' +
                                    jobName(action.record) +
                                    '.' +
                                    (filters.source && filters.source !== 'Manual'
                                        ? ' Clear the source filter to see it.'
                                        : ''),
                            );
                        }
                        close();
                    }}
                />
            )}
            {action?.record && action.mode === 'demo' && (
                <PreviewPanel mode="email" lead={action.record} close={close} />
            )}
        </section>
    );
}
