import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowUpRight,
    CalendarPlus,
    Link2,
    Search,
    StickyNote,
    Unlink,
    UserPlus,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Avatar, Stage, pretty } from './Common';
import ActivityPanel from './ActivityPanel';
import LeadForm from './LeadForm';
import { outlook } from './outlook';

function MatchList({ matches, onPick, current }) {
    const options = matches.filter((item) => item.url !== current);
    if (!options.length) return <p className="text-muted">No other records found.</p>;
    return (
        <ul className="max-h-64 divide-y overflow-y-auto rounded-lg border bg-white">
            {options.map((item) => (
                <li key={item.url}>
                    <button
                        type="button"
                        className="w-full p-3 text-left hover:bg-canvas focus-visible:-outline-offset-4"
                        onClick={() => onPick(item)}
                    >
                        <strong className="block font-semibold">{item.name}</strong>
                        <span className="block text-brand">{item.label}</span>
                        <span className="text-xs text-muted">
                            {item.email || 'No email'} {item.blocked && ' · Restricted'}
                        </span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

export function useMessageRecord(id, context, problem) {
    const [state, setState] = useState({});
    const [attempt, setAttempt] = useState(0);
    const refresh = () => setAttempt((n) => n + 1);
    useEffect(() => {
        if (!id || (!attempt && (context || problem))) return;
        const controller = new AbortController();
        setState({ loading: true });
        outlook('context', { message_id: id }, { signal: controller.signal })
            .then(({ data }) => {
                if (!controller.signal.aborted) setState({ data });
            })
            .catch((error) => {
                if (!controller.signal.aborted) setState({ error });
            });
        return () => controller.abort();
    }, [id, context, problem, attempt]);
    const current =
        attempt || state.data ? state : { data: context, error: problem ? new Error(problem) : null };
    return { ...current, refresh, setData: (data) => setState({ data }) };
}

export default function OutlookDetails({ message, record, onBack, onChange, focus }) {
    const { timezone, staff } = usePage().props;
    const [mode, setMode] = useState(null);
    const [query, setQuery] = useState('');
    const [found, setFound] = useState(null);
    const [target, setTarget] = useState(null);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const ref = useRef();
    const { data } = record;
    const linked = data?.linked;
    const creator = message.from?.emailAddress;
    const search = query.trim();
    const restricted = data?.blocked || linked?.blocked;
    const different = target && !data?.addresses.includes(target.email?.toLowerCase());
    const [confirmed, setConfirmed] = useState(false);
    const choose = (item) => {
        setTarget(item);
        setConfirmed(false);
        setMode('confirm');
    };
    useEffect(() => {
        if (focus) ref.current?.focus();
    }, [focus]);
    useEffect(() => {
        if (search.length < 2) return;
        const controller = new AbortController();
        const timer = setTimeout(
            () =>
                outlook('records', { query: search }, { signal: controller.signal })
                    .then(({ data }) => {
                        if (!controller.signal.aborted) setFound({ query: search, data });
                    })
                    .catch(() => {
                        if (!controller.signal.aborted) setFound({ query: search, error: true });
                    }),
            250,
        );
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [search]);
    async function associate() {
        setError('');
        setPending(true);
        try {
            const { data: next } = await outlook('associate', {
                message_id: message.id,
                revision: data.revision,
                ...(mode === 'unlink'
                    ? { unlink: true }
                    : {
                          ...(target.lead_id
                              ? { lead_id: target.lead_id }
                              : { contact_id: target.contact_id }),
                          version: target.version,
                          ...(different ? { confirm_other_address: true } : {}),
                      }),
            });
            record.setData(next);
            setNotice(next.linked ? 'Email linked.' : 'Link removed. The message is still in Outlook.');
            setMode(null);
            setQuery('');
            onChange();
        } catch (error) {
            setError(error.message);
        } finally {
            setPending(false);
        }
    }
    const finish = (saved) => {
        setMode(null);
        if (saved === true) record.refresh();
    };
    const jobs =
        linked && !linked.lead_id
            ? data.matches.filter((item) => item.lead_id && item.contact_id === linked.contact_id)
            : [];
    const [inquiry, setInquiry] = useState(null);
    const lead = linked?.lead_id ? linked : jobs.find((job) => job.lead_id === inquiry);
    return (
        <aside
            aria-label="CRM details"
            className="min-w-0 space-y-4 bg-canvas p-4 text-[13px] wrap-anywhere lg:max-h-[70dvh] lg:overflow-y-auto"
        >
            <button className="btn btn-ghost -ml-2 min-[1360px]:hidden" type="button" onClick={onBack}>
                <ArrowLeft size={15} /> Back to message
            </button>
            <h3 ref={ref} tabIndex={-1} className="text-base font-semibold">
                CRM details
            </h3>
            {record.loading && <p role="status">Finding records…</p>}
            {(record.error || error) && (
                <div role="alert" className="space-y-2">
                    <p className="error">{record.error?.message || error}</p>
                    <button
                        type="button"
                        className="btn"
                        onClick={() => {
                            setError('');
                            setMode(null);
                            record.refresh();
                        }}
                    >
                        Refresh CRM details
                    </button>
                </div>
            )}
            {notice && (
                <p role="status" className="text-brand">
                    {notice}
                </p>
            )}
            {data && (
                <>
                    {restricted && (
                        <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-900">
                            Outreach restricted. Internal notes are still available.
                        </p>
                    )}
                    {linked && (
                        <div className="space-y-3">
                            <div className="flex items-center gap-2">
                                <Avatar name={linked.name} />
                                <div className="min-w-0">
                                    <strong className="block text-sm">{linked.name}</strong>
                                    <span className="text-xs text-muted">
                                        {linked.email || 'No current address'}
                                    </span>
                                </div>
                            </div>
                            <div className="space-y-2 border-y py-3">
                                <p className="text-xs font-medium text-muted">Linked to</p>
                                <Link
                                    href={linked.url + '?return_to=/outlook'}
                                    className="flex min-h-7 items-center gap-1 font-semibold text-brand hover:underline"
                                    aria-label={
                                        'Open ' +
                                        (linked.deal_id ? 'deal' : linked.lead_id ? 'lead' : 'contact') +
                                        ' · ' +
                                        linked.label
                                    }
                                >
                                    {linked.label} <ArrowUpRight size={14} />
                                </Link>
                                {linked.stage && <Stage lead={linked} />}
                                <p>Owner · {linked.owner || 'Unassigned'}</p>
                                {linked.contact_id && linked.lead_id && (
                                    <Link
                                        className="inline-flex min-h-6 items-center gap-1 text-brand hover:underline"
                                        href={'/contacts/' + linked.contact_id + '?return_to=/outlook'}
                                    >
                                        Open contact <ArrowUpRight size={13} />
                                    </Link>
                                )}
                                <div className="flex flex-wrap gap-1">
                                    <button className="btn" type="button" onClick={() => setMode('search')}>
                                        Change
                                    </button>
                                    <button
                                        className="btn btn-ghost"
                                        type="button"
                                        onClick={() => setMode('unlink')}
                                    >
                                        <Unlink size={14} />
                                        Unlink
                                    </button>
                                </div>
                            </div>
                            {!!jobs.length && (
                                <label className="block">
                                    <span className="label">Work on an inquiry</span>
                                    <select
                                        className="field"
                                        value={inquiry ?? ''}
                                        onChange={(e) => setInquiry(Number(e.target.value))}
                                    >
                                        <option value="">Choose a job or lead</option>
                                        {jobs.map((job) => (
                                            <option key={job.url} value={job.lead_id}>
                                                {job.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            {lead ? (
                                <>
                                    <p className="font-semibold">Next action</p>
                                    {lead.next ? (
                                        <div>
                                            <p>{lead.next.subject}</p>
                                            <p className="text-xs text-muted">
                                                {
                                                    staff.find(
                                                        (person) => person.id === lead.next.assignee_id,
                                                    )?.name
                                                }{' '}
                                                · {pretty(lead.next.due_at, timezone, true)} · {timezone}
                                            </p>
                                        </div>
                                    ) : (
                                        <p className="text-muted">Nothing scheduled</p>
                                    )}
                                    <div className="flex flex-wrap gap-2">
                                        {!restricted && !lead.blocked && !lead.parked_at && (
                                            <button
                                                type="button"
                                                className="btn"
                                                onClick={() => setMode('schedule')}
                                            >
                                                <CalendarPlus size={15} />
                                                Schedule follow-up
                                            </button>
                                        )}
                                        <button className="btn" type="button" onClick={() => setMode('note')}>
                                            <StickyNote size={15} />
                                            Add note
                                        </button>
                                    </div>
                                </>
                            ) : (
                                !jobs.length && (
                                    <p className="text-muted">
                                        Link an inquiry to schedule work or add a note.
                                    </p>
                                )
                            )}
                        </div>
                    )}
                    {(!linked || mode === 'search') && mode !== 'confirm' && (
                        <>
                            {!linked && (
                                <p className="text-muted">
                                    Mailbox only. Select a record to add this message to its email history.
                                </p>
                            )}
                            {!!data.matches.length && (
                                <>
                                    <h4 className="font-semibold">Possible matches</h4>
                                    <MatchList current={linked?.url} matches={data.matches} onPick={choose} />
                                </>
                            )}
                            <label className="block">
                                <span className="label flex items-center gap-1">
                                    <Search size={14} /> Find record
                                </span>
                                <input
                                    type="search"
                                    placeholder="Name or email"
                                    className="field"
                                    value={query}
                                    maxLength={200}
                                    onChange={(e) => setQuery(e.target.value)}
                                />
                            </label>
                            {search.length >= 2 &&
                                (found?.query !== search ? (
                                    <p role="status">Searching…</p>
                                ) : found.error ? (
                                    <p role="alert">Search unavailable.</p>
                                ) : (
                                    <MatchList current={linked?.url} matches={found.data} onPick={choose} />
                                ))}
                            {message.direction === 'inbound' && creator?.address && !linked && (
                                <button className="btn" type="button" onClick={() => setMode('create')}>
                                    <UserPlus size={15} />
                                    Create lead
                                </button>
                            )}
                            {linked && (
                                <button className="btn" type="button" onClick={() => setMode(null)}>
                                    Cancel
                                </button>
                            )}
                        </>
                    )}
                    {['unlink', 'confirm'].includes(mode) && (
                        <div className="space-y-3 rounded-lg border bg-white p-3">
                            {mode === 'unlink' ? (
                                <p>
                                    Remove this email from the record? The shared mailbox will keep the
                                    original.
                                </p>
                            ) : (
                                <>
                                    <p>
                                        <strong>{target.name}</strong> · {target.label}
                                    </p>
                                    <p>{target.email || 'No email'}</p>
                                    {different && (
                                        <label className="block">
                                            <input
                                                type="checkbox"
                                                checked={confirmed}
                                                onChange={(e) => setConfirmed(e.target.checked)}
                                            />{' '}
                                            The address differs. I verified that this message belongs to this
                                            record.
                                        </label>
                                    )}
                                </>
                            )}
                            <div className="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    disabled={pending || (mode === 'confirm' && different && !confirmed)}
                                    className="btn btn-primary"
                                    onClick={associate}
                                >
                                    <Link2 size={14} />
                                    {mode === 'unlink'
                                        ? 'Confirm unlink'
                                        : linked
                                          ? 'Change link'
                                          : 'Link existing'}
                                </button>
                                <button
                                    type="button"
                                    className="btn"
                                    disabled={pending}
                                    onClick={() => setMode(null)}
                                >
                                    Cancel
                                </button>
                            </div>
                        </div>
                    )}
                    {mode === 'create' && (
                        <LeadForm
                            contact={{ name: creator.name || '', email: creator.address, from_mail: true }}
                            onClose={finish}
                        />
                    )}
                    {lead && ['schedule', 'note'].includes(mode) && (
                        <ActivityPanel
                            lead={{ ...lead, id: lead.lead_id, outreach: lead }}
                            action={mode}
                            onClose={finish}
                        />
                    )}
                </>
            )}
        </aside>
    );
}
