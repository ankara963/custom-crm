import { CalendarClock, ExternalLink, FileText, Link2, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { pretty } from './Common';
import { outlook } from './outlook';

function useRecords(query, contactId) {
    const [result, setResult] = useState(null);
    const key = contactId || query;
    useEffect(() => {
        if (!key) return;
        const controller = new AbortController();
        const params = contactId ? { contact_id: contactId } : { query };
        const timer = setTimeout(
            () => {
                outlook('records', params, { signal: controller.signal })
                    .then(({ data }) => {
                        if (!controller.signal.aborted) setResult({ key, options: data });
                    })
                    .catch((error) => {
                        if (!controller.signal.aborted) setResult({ key, error });
                    });
            },
            contactId ? 0 : 300,
        );
        return () => {
            controller.abort();
            clearTimeout(timer);
        };
    }, [query, contactId, key]);
    return result?.key === key ? result : null;
}

function recordName(record) {
    if (record.deal_id) return 'Deal #' + record.deal_id + (record.service ? ' · ' + record.service : '');
    if (record.lead_id) return 'Lead #' + record.lead_id;
    return 'Contact only';
}

export function LinkedRecord({ record }) {
    if (!record) return <span className="text-muted">Mailbox only</span>;
    if (!record.deal_id && !record.lead_id && !record.contact_id)
        return <span className="text-amber-900">CRM link unavailable</span>;
    const path = record.deal_id
        ? '/deals/' + record.deal_id
        : record.lead_id
          ? '/leads/' + record.lead_id
          : '/contacts/' + record.contact_id;
    return (
        <a
            className="inline-flex min-h-6 items-center gap-1 font-medium text-brand hover:underline"
            href={record.url || path}
            target="_blank"
            rel="noopener noreferrer"
        >
            <Link2 size={15} aria-hidden />
            <span>
                {record.lead_id || record.deal_id ? 'Linked to ' : ''}
                {record.name} · {recordName(record)}
            </span>
            <ExternalLink size={13} aria-hidden />
            <span className="sr-only">Opens a new tab</span>
        </a>
    );
}

export function ContactJobs({ contact, selected, onChange }) {
    const result = useRecords('', contact.contact_id);
    if (!result && contact.contact_id)
        return (
            <p role="status" className="text-xs text-muted">
                Checking for related jobs…
            </p>
        );
    if (result?.error)
        return (
            <p role="alert" className="error">
                Jobs unavailable. This message will be linked to the contact only.
            </p>
        );
    const options = Array.isArray(result?.options)
        ? result.options.filter((option) => option.deal_id && option.contact_id === contact.contact_id)
        : [];
    if (!options.length) return null;
    return (
        <div>
            <label htmlFor="mail-job" className="label">
                Record email on
            </label>
            <select
                id="mail-job"
                className="field"
                value={selected.deal_id || ''}
                onChange={(event) =>
                    onChange(options.find((job) => String(job.deal_id) === event.target.value) || contact)
                }
            >
                <option value="">Contact only</option>
                {options.map((job) => (
                    <option
                        key={job.deal_id}
                        value={job.deal_id}
                        disabled={job.blocked || !!job.parked_at || job.email !== contact.email}
                    >
                        {recordName(job)}
                        {job.blocked || job.parked_at ? ' · Restricted' : ''}
                    </option>
                ))}
            </select>
        </div>
    );
}

export function RecipientSuggestions({ value, onSelect }) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const input = (open ? search : value).trim();
    const query = input.length >= 2 && input.length <= 254 && !input.includes(',') ? input : '';
    const result = useRecords(query);
    return (
        <div className="mt-1 space-y-2">
            <button
                type="button"
                aria-expanded={open}
                className="inline-flex min-h-8 items-center gap-1.5 text-[13px] font-medium text-brand hover:underline"
                onClick={() => {
                    setSearch('');
                    setOpen(!open);
                }}
            >
                <Search size={14} aria-hidden /> {open ? 'Close CRM search' : 'Find CRM record'}
            </button>
            {open && (
                <input
                    className="field"
                    type="search"
                    aria-label="Search CRM records"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Name or email"
                    maxLength={100}
                />
            )}
            {query && (
                <div className="text-[13px]">
                    {result?.error ? (
                        <p role="status" className="text-muted">
                            CRM lookup unavailable.
                        </p>
                    ) : !result ? (
                        <p role="status" className="text-muted">
                            Searching CRM…
                        </p>
                    ) : result.options?.length ? (
                        <>
                            <p className="mb-1 text-xs text-muted" role="status">
                                Choose a record to link this email.
                            </p>
                            <ul className="max-h-44 divide-y overflow-y-auto rounded-lg border">
                                {result.options.map((option) => (
                                    <li key={option.url}>
                                        <button
                                            type="button"
                                            className="w-full px-3 py-2 text-left hover:bg-canvas focus-visible:-outline-offset-4"
                                            disabled={option.blocked || !!option.parked_at || !option.email}
                                            onClick={() => onSelect(option)}
                                        >
                                            <span className="block font-medium">
                                                {option.name} · {recordName(option)}
                                            </span>
                                            <span className="text-muted">
                                                {option.email || 'No email'}
                                                {option.blocked || option.parked_at ? ' · Restricted' : ''}
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </>
                    ) : open ? (
                        <p role="status" className="text-muted">
                            No matching CRM records.
                        </p>
                    ) : null}
                </div>
            )}
        </div>
    );
}

export function unresolved(value) {
    return value.includes('{{') || value.includes('}}');
}

export function Templates({ record, templates, onApply }) {
    const [index, setIndex] = useState('');
    if (!templates?.length) return null;
    const item = templates[index];
    const resolve = (text) =>
        (text || '').replace(
            /\{\{\s*(name|quote_number|service)\s*\}\}/g,
            (tag, field) => record[field] || tag,
        );
    const subject = resolve(item?.subject);
    const body = resolve(item?.body);
    return (
        <details className="text-[13px]">
            <summary className="flex min-h-8 items-center gap-1.5 font-medium text-brand hover:underline">
                <FileText size={15} aria-hidden /> Insert template
            </summary>
            <select
                className="field mt-2"
                aria-label="Email template"
                value={index}
                onChange={(event) => setIndex(event.target.value)}
            >
                <option value="">Choose a template</option>
                {templates.map(({ name }, i) => (
                    <option key={name} value={i}>
                        {name}
                    </option>
                ))}
            </select>
            {item && (
                <div className="mt-2 space-y-2 rounded-lg border bg-canvas p-3">
                    <h3 className="font-semibold">{subject}</h3>
                    <p className="whitespace-pre-wrap">{body}</p>
                    {unresolved(subject + body) && (
                        <p className="text-amber-900">
                            Complete the missing values in the editor before review.
                        </p>
                    )}
                    <button
                        className="btn"
                        type="button"
                        onClick={(event) => {
                            event.currentTarget.closest('details').open = false;
                            setIndex('');
                            onApply(subject, body);
                        }}
                    >
                        Insert text
                    </button>
                </div>
            )}
        </details>
    );
}

export function NoReplyReminder({ eventId }) {
    const [deadline, setDeadline] = useState('');
    const [result, setResult] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    async function schedule(event) {
        event.preventDefault();
        if (busy || result) return;
        if (new Date(deadline).getTime() <= Date.now()) {
            setError('Choose a date and time in the future.');
            return;
        }
        setBusy(true);
        setError('');
        try {
            const { data } = await outlook('reminder', {
                event_id: eventId,
                deadline: new Date(deadline).toISOString(),
            });
            setResult(data);
        } catch (failure) {
            setError(failure.errors?.deadline?.[0] || failure.message);
        } finally {
            setBusy(false);
        }
    }
    if (result) {
        return (
            <p role="status" className="text-brand">
                {result.state === 'waiting'
                    ? 'Reply check scheduled for ' +
                      pretty(new Date(deadline).toISOString(), zone, true) +
                      ' · ' +
                      zone
                    : 'Reply check · ' + result.state}
            </p>
        );
    }
    return (
        <form onSubmit={schedule} className="space-y-3 border-t pt-5">
            <h3 className="flex items-center gap-2 font-semibold">
                <CalendarClock size={18} aria-hidden /> Remind me if no reply
            </h3>
            <p className="text-[13px] text-muted">
                The CRM will check for a matching reply and flag any sync gaps. Only you receive a reminder.
                No email goes out.
            </p>
            <label className="label" htmlFor="mail-deadline">
                Deadline · {zone}
            </label>
            <input
                className="field"
                type="datetime-local"
                required
                id="mail-deadline"
                value={deadline}
                onChange={(event) => setDeadline(event.target.value)}
            />
            <button type="submit" className="btn" disabled={busy}>
                {busy ? 'Scheduling…' : 'Set reminder'}
            </button>
            {error && (
                <p className="error" role="alert">
                    {error}
                </p>
            )}
        </form>
    );
}
