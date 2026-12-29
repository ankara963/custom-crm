import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Phone, PhoneOff } from 'lucide-react';
import { Dialog, FormErrors, pretty } from './Common';
import { requestKey } from './LeadForm';

function openTasks(lead) {
    return (lead.tasks ?? []).filter((t) => t.kind === 'call' && t.state === 'open');
}

export default function Dialer({
    records,
    events = [],
    current,
    task,
    cold = false,
    queue = false,
    followUp,
}) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const mine = (id) => auth.user.role === 'admin' || auth.user.id === id;
    const active =
        current && !current.ended_at ? current : events.find((e) => e.call && !e.call.ended_at)?.call;
    const call = followUp ?? active;
    const eligible = records.filter(
        (lead) =>
            !lead.parked_at &&
            !lead.outreach.blocked &&
            lead.outreach.phone &&
            (call
                ? call.lead_id === lead.id
                : task
                  ? mine(task.assignee_id)
                  : openTasks(lead).length
                    ? openTasks(lead).some((t) => mine(t.assignee_id))
                    : mine(lead.owner_id)),
    );
    if (call && call.actor.id !== auth.user.id) {
        return followUp ? null : <span className="text-xs text-muted">On call · {call.caller}</span>;
    }
    if (followUp?.followed_up_at) return null;
    if (!call && !eligible.length) return null;
    if (!call && !auth.canDial) {
        return queue ? null : (
            <span className="px-2 self-center text-xs text-muted">Live dialing unavailable</span>
        );
    }
    const label = followUp ? 'Add call follow-up' : active ? 'View call' : 'Dial';

    return (
        <>
            <button
                type="button"
                className={followUp ? 'btn btn-ghost text-brand' : 'btn btn-primary'}
                onClick={() => setOpen(true)}
            >
                <Phone size={14} /> {label}
            </button>
            {open && (
                <CallPanel
                    records={eligible}
                    task={task}
                    cold={cold}
                    initial={call}
                    onClose={(refresh) => {
                        setOpen(false);
                        if (refresh) router.reload();
                    }}
                />
            )}
        </>
    );
}

function CallPanel({ records, task, cold, initial, onClose }) {
    const { auth, staff, timezone, generation } = usePage().props;
    const [recordId, setRecordId] = useState(records.length === 1 ? records[0].id : '');
    const [taskId, setTaskId] = useState(task?.id ?? '');
    const [call, setCall] = useState(initial);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState({});
    const [offline, setOffline] = useState(false);
    const [follow, setFollow] = useState({
        notes: '',
        callback: false,
        assignee_id: auth.user.id,
        due_at: '',
    });
    const pending = useRef(false);
    const keys = useRef({});
    const lead = records.find((record) => record.id === Number(recordId));
    const choices = lead
        ? openTasks(lead).filter((item) => auth.user.role === 'admin' || item.assignee_id === auth.user.id)
        : [];
    const selected =
        task ?? choices.find((t) => t.id === Number(taskId)) ?? (choices.length === 1 ? choices[0] : null);
    const patch = (values) => setFollow({ ...follow, ...values });
    const offsets = errors.due_at?.match(/[+-]\d\d:\d\d/g);
    const callId = call?.id;
    const ended = Boolean(call?.ended_at);
    const canSchedule = call?.can_schedule === true;
    const needsCheck = !ended || call?.can_schedule === undefined;

    // Only read the existing attempt while waiting for callbacks. Never repeat a dial on a timer.
    useEffect(() => {
        if (!callId || !needsCheck || busy) return;
        const controller = new AbortController();
        let timer;
        async function poll() {
            try {
                const res = await fetch('/calls/' + callId, {
                    headers: { Accept: 'application/json' },
                    signal: AbortSignal.any([controller.signal, AbortSignal.timeout(10000)]),
                });
                if (!res.ok) throw new Error();
                const data = await res.json();
                if (!controller.signal.aborted) {
                    if (data.call.can_end) delete keys.current.end;
                    setCall(data.call);
                    setOffline(false);
                }
            } catch {
                if (!controller.signal.aborted) setOffline(true);
            }
            if (!controller.signal.aborted) timer = setTimeout(poll, 2000);
        }
        poll();
        return () => {
            controller.abort();
            clearTimeout(timer);
        };
    }, [callId, needsCheck, busy]);

    function close() {
        if (pending.current) return;
        if ((!follow.notes && !follow.callback) || confirm('Discard your unsaved follow-up?')) {
            onClose(Boolean(call || keys.current.start));
        }
    }

    async function submit(operation) {
        if (pending.current) return;
        pending.current = true;
        setBusy(true);
        setErrors({});
        const path =
            operation === 'start' ? '/leads/' + lead.id + '/calls' : '/calls/' + callId + '/' + operation;
        const fields =
            operation === 'start'
                ? {
                      outreach_version: lead.outreach.version,
                      cold,
                      task_id: selected?.id,
                      revision: selected?.revision,
                  }
                : operation === 'follow-up'
                  ? follow
                  : {};
        const token = document.cookie
            .split('; ')
            .find((pair) => pair.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);
        try {
            const res = await fetch(path, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
                },
                body: JSON.stringify({
                    ...fields,
                    generation,
                    request_key: (keys.current[operation] ??= requestKey()),
                }),
                signal: AbortSignal.timeout(20000),
            });
            const data = await res.json();
            if (!res.ok) {
                if (res.status === 422) {
                    delete keys.current[operation];
                    setErrors(
                        Object.fromEntries(
                            Object.entries(data.errors ?? { message: [data.message] }).map(
                                ([key, messages]) => [key, messages[0]],
                            ),
                        ),
                    );
                } else {
                    setErrors({
                        error:
                            res.status === 503
                                ? 'Live dialing unavailable.'
                                : 'Could not confirm this action. Close and check the latest record.',
                    });
                }
            } else if (operation === 'follow-up') {
                onClose(true);
            } else {
                if (operation === 'end') delete keys.current.end;
                setCall(data.call);
            }
        } catch {
            setErrors({
                error: 'Response unavailable. Close and check the call history before trying again.',
            });
        } finally {
            pending.current = false;
            setBusy(false);
        }
    }

    return (
        <Dialog title="Live call" onClose={close}>
            <div className="dialog-body">
                {!call && records.length > 1 && (
                    <label className="block">
                        <span className="label">Select a job or inquiry</span>
                        <select
                            className="field"
                            value={recordId}
                            onChange={(e) => {
                                setRecordId(e.target.value);
                                setTaskId('');
                            }}
                        >
                            <option value="">Choose a record</option>
                            {records.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.deal?.name || r.service?.name || r.name} · #{r.id}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                {(call || lead) && (
                    <div className="rounded-lg bg-canvas p-4 wrap-anywhere">
                        <p className="font-semibold">{call?.recipient ?? lead.outreach.name}</p>
                        <p className="mt-1 text-lg tabular-nums">{call?.phone ?? lead.outreach.phone}</p>
                        <p className="mt-1 text-xs text-muted">
                            Caller · {call?.caller ?? auth.user.name}
                            {call && ' · ' + pretty(call.started_at, timezone, true)}
                        </p>
                    </div>
                )}
                {!call && lead && (
                    <>
                        {choices.length > 1 && !task && (
                            <label className="block">
                                <span className="label">Scheduled call</span>
                                <select
                                    className="field"
                                    value={taskId}
                                    onChange={(e) => setTaskId(e.target.value)}
                                >
                                    <option value="">Choose a callback</option>
                                    {choices.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {pretty(t.due_at, timezone, true)} · #{t.id}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {selected && <p>Callback · {pretty(selected.due_at, timezone, true)}</p>}
                        {lead.outreach.phone_conflict && (
                            <p className="text-amber-800">
                                The current number differs from the original inquiry.
                            </p>
                        )}
                        <p>
                            Starting this call will dial the number shown above and record the outcome in the
                            client’s history.
                        </p>
                    </>
                )}
                {call && (
                    <p
                        role="status"
                        className={call.state === 'failed' ? 'error' : 'font-semibold text-brand'}
                    >
                        {call.outcome}
                    </p>
                )}
                {offline && needsCheck && <p role="alert">Unable to refresh the call. Checking again…</p>}
                {call && !ended && (
                    <p className="text-sm text-muted">
                        Closing this window keeps the call active. Use View call to return.
                    </p>
                )}
                {ended && !call.followed_up_at && (
                    <>
                        <label className="block">
                            <span className="label">Call notes</span>
                            <textarea
                                className="field"
                                rows={3}
                                maxLength={2000}
                                value={follow.notes}
                                onChange={(e) => patch({ notes: e.target.value })}
                            />
                        </label>
                        {canSchedule && (
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={follow.callback}
                                    onChange={(e) => patch({ callback: e.target.checked })}
                                />
                                Schedule callback
                            </label>
                        )}
                        {follow.callback && (
                            <>
                                <label className="block">
                                    <span className="label">Callback date and time · {timezone}</span>
                                    <input
                                        type="datetime-local"
                                        className="field"
                                        value={follow.due_at}
                                        onChange={(e) => patch({ due_at: e.target.value, due_offset: '' })}
                                    />
                                </label>
                                {offsets && (
                                    <label className="block">
                                        <span className="label">UTC offset</span>
                                        <select
                                            className="field"
                                            value={follow.due_offset ?? ''}
                                            onChange={(e) => patch({ due_offset: e.target.value })}
                                        >
                                            <option value="">Choose offset</option>
                                            {offsets.map((offset) => (
                                                <option key={offset}>{offset}</option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                                <label className="block">
                                    <span className="label">Assigned to</span>
                                    <select
                                        className="field"
                                        value={follow.assignee_id}
                                        onChange={(e) => patch({ assignee_id: e.target.value })}
                                    >
                                        {staff
                                            .filter((user) => user.active)
                                            .map((user) => (
                                                <option key={user.id} value={user.id}>
                                                    {user.name}
                                                </option>
                                            ))}
                                    </select>
                                </label>
                            </>
                        )}
                    </>
                )}
                <FormErrors errors={errors} />
            </div>
            <div className="dialog-footer">
                <button type="button" className="btn" onClick={close} disabled={busy}>
                    {ended ? 'Done' : call ? 'Minimize' : 'Cancel'}
                </button>
                {!call && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        disabled={busy || !lead || (choices.length > 1 && !selected) || !!errors.error}
                        onClick={() => submit('start')}
                    >
                        <Phone size={15} /> Start call
                    </button>
                )}
                {call?.can_end && (
                    <button
                        type="button"
                        className="btn bg-red-700 text-white"
                        disabled={busy}
                        onClick={() => submit('end')}
                    >
                        <PhoneOff size={15} /> End call
                    </button>
                )}
                {ended && !call.followed_up_at && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        disabled={busy || (!follow.notes.trim() && !follow.callback)}
                        onClick={() => submit('follow-up')}
                    >
                        Save follow-up
                    </button>
                )}
            </div>
        </Dialog>
    );
}
