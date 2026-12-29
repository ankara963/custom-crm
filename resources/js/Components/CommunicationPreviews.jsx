import { Link, router, usePage } from '@inertiajs/react';
import { MailOpen, PhoneCall, PhoneOff } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Dialog, pretty } from './Common';
import { requestKey } from './LeadForm';
import { money } from './QuoteVersions';

export default function CommunicationPreviews({ lead, task, queue = false, cold = false, onLogged }) {
    const [mode, setMode] = useState(null);
    const [notice, setNotice] = useState('');
    const blocked = lead.outreach?.blocked;
    const reason = blocked
        ? 'Outbound contact is paused. You can still log incoming calls and emails.'
        : undefined;
    function open(value) {
        setNotice('');
        setMode(value);
    }
    function finish() {
        setMode(null);
        if (queue) onLogged();
        else setNotice('Simulated call saved. No call was placed.');
        router.reload();
    }
    return (
        <>
            <button
                type="button"
                className="btn btn-ghost text-brand"
                disabled={blocked}
                title={reason}
                onClick={() => open('call')}
            >
                {!queue && <PhoneCall size={15} />}Simulated call
            </button>
            {!queue && (
                <button
                    type="button"
                    className="btn btn-ghost text-brand"
                    disabled={blocked}
                    title={reason}
                    onClick={() => open('email')}
                >
                    <MailOpen size={15} />
                    Simulate email
                </button>
            )}
            {notice && (
                <p role="status" className="w-full px-3 text-[13px] text-brand">
                    {notice}
                </p>
            )}
            {mode && !blocked && (
                <PreviewPanel
                    {...{ mode, lead, task, queue, cold }}
                    close={() => setMode(null)}
                    finish={finish}
                />
            )}
        </>
    );
}

function PreviewPanel({ mode, lead, task, queue, cold, close, finish }) {
    const { generation, today, timezone } = usePage().props;
    const [context, setContext] = useState(null);
    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [failure, setFailure] = useState(false);
    const keys = useRef({});
    const panel = useRef(null);
    const url = '/leads/' + lead.id + '/previews';

    useEffect(() => {
        const controller = new AbortController();
        fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } })
            .then((response) => {
                if (!response.ok) throw new Error();
                return response.json();
            })
            .then(setContext)
            .catch(() => {
                if (!controller.signal.aborted)
                    setErrors({ save: 'Could not load this record. Close the preview and try again.' });
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [url]);

    useEffect(() => {
        if (!busy && !loading && Object.keys(errors).length) {
            panel.current?.querySelector('[role=alert], [aria-invalid=true]')?.focus();
        }
    }, [errors, busy, loading]);

    function dismiss() {
        if (!busy && (!dirty || confirm('Discard your unsaved preview edits?'))) close();
    }

    async function post(operation, fields, done, id = lead.id) {
        if (busy) return;
        setBusy(true);
        setErrors({});
        const challenge = failure && ['finish', 'draft'].includes(operation);
        const key = (keys.current[operation] ??= requestKey());
        const token = document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);
        try {
            const response = await fetch('/leads/' + id + '/previews/' + operation, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
                },
                body: JSON.stringify({
                    ...fields,
                    generation,
                    request_key: key,
                    ...(challenge && { simulate_failure: true }),
                }),
            });
            const result = await response.json();
            if (!response.ok) {
                if (result.errors) {
                    setErrors(
                        Object.fromEntries(
                            Object.entries(result.errors).map(([field, messages]) => [field, messages[0]]),
                        ),
                    );
                    if (challenge && result.errors.save) setFailure(false);
                } else
                    setErrors({ save: 'The selected record or session is unavailable. Reopen the preview.' });
                return;
            }
            delete keys.current[operation];
            setDirty(false);
            setFailure(false);
            done(result);
        } catch {
            setErrors({ save: 'Connection interrupted. Retry with the same details to recover the result.' });
        } finally {
            setBusy(false);
        }
    }

    function field(name, label, value, change, { options, rows, ...attrs } = {}) {
        const Element = options ? 'select' : rows ? 'textarea' : 'input';
        const id = 'preview-' + name;
        return (
            <div className="min-w-0">
                <label className="label" htmlFor={id}>
                    {label}
                </label>
                <Element
                    id={id}
                    value={value ?? ''}
                    className="field"
                    rows={rows}
                    aria-invalid={!!errors[name]}
                    aria-describedby={errors[name] ? id + '-error' : undefined}
                    onChange={(e) => change(e.target.value)}
                    {...attrs}
                >
                    {options?.map(([key, title]) => (
                        <option key={key} value={key}>
                            {title}
                        </option>
                    ))}
                </Element>
                {errors[name] && (
                    <p id={id + '-error'} className="error">
                        {errors[name]}
                    </p>
                )}
            </div>
        );
    }

    const fault = (
        <label className="flex items-center gap-2 text-[13px] text-muted">
            <input type="checkbox" checked={failure} onChange={(event) => setFailure(event.target.checked)} />
            Simulate next save failure
        </label>
    );
    const props = { lead, context, close, dismiss, post, errors, field, fault, setDirty, busy };
    const general =
        errors.save ||
        errors.phone ||
        errors.session_id ||
        errors.generation ||
        errors.revision ||
        errors.task_id ||
        errors.request_key ||
        errors.draft_id;

    return (
        <Dialog title={mode === 'call' ? 'Simulated call' : 'Simulate email'} onClose={dismiss}>
            <div ref={panel}>
                <section className="space-y-1 border-b bg-canvas px-5 py-4 wrap-anywhere">
                    <p className="font-semibold">{context?.outreach.name || lead.name}</p>
                    <p className="text-xs text-muted">CRM simulation · {pretty(today, timezone)}</p>
                    {context?.deal && <p className="text-[13px] text-muted">Deal · {context.deal.name}</p>}
                    <p className="text-[13px] font-medium text-brand">
                        {mode === 'call'
                            ? 'Local simulation only. No call will be placed.'
                            : 'Demo mailbox. No message will leave the app.'}
                    </p>
                </section>
                {general && (
                    <div
                        role="alert"
                        tabIndex={-1}
                        className="m-4 rounded-md bg-red-50 p-3 text-[13px] text-red-900"
                    >
                        {general}
                    </div>
                )}
                {loading && (
                    <p role="status" className="p-5 text-muted">
                        Loading preview…
                    </p>
                )}
                {context &&
                    (mode === 'call' ? (
                        <Call {...props} task={task} queue={queue} cold={cold} finish={finish} />
                    ) : (
                        <Email {...props} />
                    ))}
            </div>
        </Dialog>
    );
}

function Elapsed({ session }) {
    const [seconds, setSeconds] = useState(session.elapsed);
    useEffect(() => {
        if (session.state !== 'started') return;
        const start = performance.now();
        const timer = setInterval(
            () => setSeconds(session.elapsed + Math.floor((performance.now() - start) / 1000)),
            500,
        );
        return () => clearInterval(timer);
    }, [session]);
    const elapsed = session.state === 'started' ? seconds : session.elapsed;
    return (
        <span role="timer" aria-live="off" className="font-mono text-lg tabular-nums">
            {String(Math.floor(elapsed / 60)).padStart(2, '0')}:{String(elapsed % 60).padStart(2, '0')}
        </span>
    );
}

function Call({
    lead,
    context,
    task,
    cold,
    queue,
    close,
    finish,
    post,
    field,
    errors,
    fault,
    setDirty,
    busy,
}) {
    const { staff, timezone, today } = usePage().props;
    const tomorrow = new Date(today + 'T00:00Z');
    tomorrow.setUTCDate(tomorrow.getUTCDate() + 1);
    const [session, setSession] = useState(context.session);
    const [taskId, setTaskId] = useState(task?.id ?? '');
    const selected = queue ? task : context.calls.find((t) => t.id === Number(taskId));
    const [values, setValues] = useState({
        outcome: '',
        summary: '',
        next: 'none',
        due_at: tomorrow.toISOString().slice(0, 10) + 'T10:00',
        due_offset: '',
        assignee_id:
            context.calls.find((t) => t.id === context.session?.task_id)?.assignee_id ??
            selected?.assignee_id ??
            lead.owner_id,
        reason: '',
    });
    const root = useRef(null);
    const conflict =
        session && (session.lead_id !== lead.id || (queue && session.task_id !== (task?.id ?? null)));
    const ended = session?.state === 'ended';
    const offsets = errors.due_at?.match(/[+-]\d\d:\d\d/g);
    useEffect(() => {
        root.current?.querySelector('[data-focus]')?.focus();
    }, [session?.state]);
    function change(patch) {
        setDirty(true);
        setValues({ ...values, ...patch });
    }
    function submit(event) {
        event.preventDefault();
        if (!session) {
            post(
                'start',
                {
                    cold,
                    outreach_version: context.outreach.version,
                    ...(selected && { task_id: selected.id, revision: selected.revision }),
                },
                (r) => setSession(r.session),
            );
        } else if (!ended) {
            post('end', { session_id: session.id }, (r) => setSession(r.session));
        } else {
            const { outcome, summary, next, due_at, due_offset, assignee_id, reason } = values;
            post(
                'finish',
                {
                    session_id: session.id,
                    outcome,
                    summary,
                    next,
                    ...(next === 'callback' && { due_at, due_offset, assignee_id }),
                    ...(next === 'stop' && { reason }),
                },
                finish,
            );
        }
    }
    function cancel() {
        if (session) post('cancel', { session_id: session.id }, close, session.lead_id);
        else close();
    }
    if (conflict)
        return (
            <div className="dialog-body">
                <p>
                    You already have a simulated call open for {session.name}. Open that record to resume or
                    cancel it here.
                </p>
                <div className="flex flex-wrap gap-2">
                    <Link className="btn btn-primary" href={'/leads/' + session.lead_id} onClick={close}>
                        Open {session.name}
                    </Link>
                    <button disabled={busy} type="button" onClick={cancel} className="btn">
                        Cancel active preview
                    </button>
                </div>
            </div>
        );
    return (
        <form ref={root} noValidate onSubmit={submit}>
            <fieldset disabled={busy} className="dialog-body min-w-0">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="text-base font-semibold wrap-anywhere">
                        {context.outreach.phone || 'No current phone'}
                    </span>
                    {session && <Elapsed session={session} />}
                </div>
                {context.outreach.phone_conflict && (
                    <p className="text-amber-800">
                        The phone differs from the original inquiry. Review the current contact first.
                    </p>
                )}
                {context.last_note && (
                    <div>
                        <p className="label">Last note</p>
                        <p className="max-h-20 overflow-auto text-[13px] whitespace-pre-wrap wrap-anywhere text-muted">
                            {context.last_note}
                        </p>
                    </div>
                )}
                {!session &&
                    !queue &&
                    context.calls.length > 0 &&
                    field(
                        'task_id',
                        'Call to complete',
                        taskId,
                        (value) => {
                            setTaskId(value);
                            setValues({
                                ...values,
                                assignee_id:
                                    context.calls.find((t) => t.id === Number(value))?.assignee_id ??
                                    lead.owner_id,
                            });
                        },
                        {
                            options: [
                                ['', 'Separate attempt'],
                                ...context.calls.map((t) => [
                                    t.id,
                                    t.subject + ' · ' + pretty(t.due_at, timezone, true),
                                ]),
                            ],
                        },
                    )}
                {!session && queue && selected && (
                    <p className="text-[13px] wrap-anywhere">
                        {selected.subject} · {pretty(selected.due_at, timezone, true)}
                    </p>
                )}
                {session && (
                    <div className="rounded-lg bg-canvas p-3 text-[13px] wrap-anywhere">
                        {session.subject && <p className="font-medium">{session.subject}</p>}
                        <p role="status">
                            {ended
                                ? 'Simulation ended. Record the outcome below.'
                                : 'Simulation in progress. End to record an outcome.'}
                        </p>
                        <p className="mt-1 text-muted">
                            You can reopen this preview for 30 minutes from the start.
                        </p>
                    </div>
                )}
                {ended && (
                    <>
                        {field(
                            'outcome',
                            'Outcome',
                            values.outcome,
                            (value) => change({ outcome: value, next: value === 'No answer' ? '' : 'none' }),
                            {
                                'data-focus': true,
                                options: [['', 'Choose outcome'], ...context.outcomes.map((v) => [v, v])],
                            },
                        )}
                        {field('summary', 'Notes', values.summary, (v) => change({ summary: v }), {
                            rows: 3,
                            maxLength: 2000,
                        })}
                        {field('next', 'Next step', values.next, (v) => change({ next: v }), {
                            options: [
                                values.outcome === 'No answer'
                                    ? ['', 'Choose next step']
                                    : ['none', 'No callback'],
                                ['callback', 'Schedule callback'],
                                ['stop', 'Stop attempts'],
                            ],
                        })}
                        {values.next === 'stop' &&
                            field('reason', 'Reason', values.reason, (v) => change({ reason: v }), {
                                maxLength: 500,
                            })}
                        {values.next === 'callback' && (
                            <>
                                {field(
                                    'due_at',
                                    'Due date and time',
                                    values.due_at,
                                    (v) => change({ due_at: v, due_offset: '' }),
                                    { type: 'datetime-local' },
                                )}
                                {offsets &&
                                    field(
                                        'due_offset',
                                        'UTC offset',
                                        values.due_offset,
                                        (v) => change({ due_offset: v }),
                                        { options: [['', 'Choose offset'], ...offsets.map((v) => [v, v])] },
                                    )}
                                {field(
                                    'assignee_id',
                                    'Assignee',
                                    values.assignee_id,
                                    (v) => change({ assignee_id: v }),
                                    { options: staff.filter((s) => s.active).map((s) => [s.id, s.name]) },
                                )}
                            </>
                        )}
                        {fault}
                    </>
                )}
            </fieldset>
            <footer className="dialog-footer">
                <button type="button" disabled={busy} onClick={cancel} className="btn">
                    Cancel
                </button>
                <button
                    type="submit"
                    data-focus={!ended || undefined}
                    className={'btn ' + (session && !ended ? 'btn-danger' : 'btn-primary')}
                    disabled={busy || (!session && !context.outreach.phone)}
                >
                    {session && !ended ? <PhoneOff size={15} /> : <PhoneCall size={15} />}
                    {!session ? 'Start demo call' : ended ? 'Save simulated call' : 'End'}
                </button>
            </footer>
        </form>
    );
}

function Email({ context, post, field, fault, setDirty, dismiss, busy }) {
    const { auth } = usePage().props;
    const { draft, preview_recipient: recipient, outreach } = context;
    const [data, setData] = useState({
        recipient,
        subject: draft?.subject ?? '',
        body: draft?.body ?? '',
        quote_id: draft?.quote_id ?? '',
    });
    const [saved, setSaved] = useState(draft ? { draft_id: draft.id, revision: draft.revision } : null);
    const [outgoing, setOutgoing] = useState(context.outgoing);
    const [readOnly, setReadOnly] = useState(false);
    const [edited, setEdited] = useState(!!draft && draft.recipient !== recipient);
    const [message, setMessage] = useState('');
    const root = useRef(null);
    useEffect(() => {
        root.current.querySelector('input')?.focus();
    }, []);
    function edit(key, value) {
        setData({ ...data, [key]: value });
        setEdited(true);
        setDirty(true);
        setMessage('');
    }
    function save(e) {
        e.preventDefault();
        if (readOnly || !edited || !recipient) return;
        post('draft', { ...saved, ...data }, (result) => {
            setSaved(result);
            setEdited(false);
            setMessage('Preview draft saved. Revision ' + result.revision + '. No message was sent.');
        });
    }
    function simulate() {
        post('send', saved, () => {
            setOutgoing({
                id: saved.draft_id,
                revision: saved.revision,
                subject: data.subject,
                recipient: data.recipient,
            });
            setReadOnly(true);
            setMessage('Simulated send recorded. No message left the application.');
            router.reload();
        });
    }
    function reply() {
        post('reply', { draft_id: outgoing.id, revision: outgoing.revision }, () => {
            setOutgoing(null);
            setMessage('Simulated incoming reply recorded. No message left the application.');
            router.reload();
        });
    }
    return (
        <form ref={root} onSubmit={save} noValidate>
            <div className="dialog-body">
                <p className="text-[13px] font-medium">From {auth.user.name} · Simulated email</p>
                <p className="text-[13px] wrap-anywhere text-muted">
                    {outreach.email
                        ? 'Current email · ' + outreach.email
                        : 'No current email. Review contact details before simulating a send.'}
                </p>
                {(outreach.email_conflict || (edited && draft && draft.recipient !== recipient)) && (
                    <p className="text-amber-800">
                        The current email differs from the inquiry or saved draft. Review the address and save
                        the draft before simulating a send.
                    </p>
                )}
                <fieldset disabled={busy || readOnly || !recipient} className="min-w-0 space-y-4">
                    {field('recipient', 'Fictional recipient', data.recipient, (v) => edit('recipient', v), {
                        type: 'email',
                        maxLength: 254,
                        readOnly: true,
                    })}
                    {field('subject', 'Subject', data.subject, (v) => edit('subject', v), { maxLength: 200 })}
                    {field('body', 'Message', data.body, (v) => edit('body', v), {
                        rows: 5,
                        maxLength: 4000,
                    })}
                    {context.quotes.length > 0 &&
                        field(
                            'quote_id',
                            'Quote version (optional)',
                            data.quote_id,
                            (v) => edit('quote_id', v),
                            {
                                options: [
                                    ['', 'No quote'],
                                    ...context.quotes.map((q) => [
                                        q.id,
                                        'Version ' + q.version + ' · ' + money(q.amount_cents),
                                    ]),
                                ],
                            },
                        )}
                    {!readOnly && fault}
                </fieldset>
                <p role="status" className="text-[13px] text-brand">
                    {message ||
                        (saved
                            ? 'Draft revision ' +
                              saved.revision +
                              (edited ? ' · Unsaved edits' : ' · Ready for simulation')
                            : 'Save the draft before simulating a send.')}
                </p>
                {outgoing && (
                    <div className="rounded-lg border bg-canvas p-3 text-[13px] wrap-anywhere">
                        <p className="font-semibold">Incoming reply example</p>
                        <p className="mt-1">
                            From Fictional customer ({outgoing.recipient}) · To {auth.user.name}
                        </p>
                        <p className="mt-1 line-clamp-2">Re: {outgoing.subject}</p>
                        <button type="button" disabled={busy || edited} className="btn mt-3" onClick={reply}>
                            Simulate reply
                        </button>
                    </div>
                )}
            </div>
            <footer className="dialog-footer">
                <button className="btn" type="button" disabled={busy} onClick={dismiss}>
                    Close preview
                </button>
                {!readOnly && (
                    <>
                        <button className="btn" type="submit" disabled={busy || !edited || !recipient}>
                            Save draft
                        </button>
                        <button
                            className="btn btn-primary"
                            type="button"
                            disabled={busy || edited || !saved || !recipient}
                            onClick={simulate}
                        >
                            Simulate send
                        </button>
                    </>
                )}
            </footer>
        </form>
    );
}
