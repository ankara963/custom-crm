import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarClock, ChevronLeft, ChevronRight, CircleCheck, Phone } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Dialer from '@/Components/Dialer';
import CommunicationPreviews from '@/Components/CommunicationPreviews';
import ActivityPanel from '@/Components/ActivityPanel';
import { Avatar, pretty, Stage } from '@/Components/Common';
import ModuleToolbar from '@/Components/ModuleToolbar';

const labels = {
    overdue: 'bg-red-50 text-red-800',
    today: 'bg-amber-50 text-amber-900',
    future: 'bg-brand-soft text-brand',
};

export default function Activities({ rows, filters, views, total, lastPage, periods, activeCall }) {
    const {
        url,
        props: { staff, auth, generation, timezone },
    } = usePage();
    const calls = 'cold' in views;
    const cold = filters.view === 'cold';
    const [panel, setPanel] = useState(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [end, setEnd] = useState(false);
    const notice = useRef(null);
    const key = 'leviosa.queue.' + auth.user.id + '.' + generation;
    const title = calls ? 'Calls' : 'Tasks';
    const showActiveCall =
        activeCall && !rows.some((row) => row.task?.kind !== 'task' && row.live_call?.id === activeCall.id);

    function visit(change) {
        setMessage('');
        setEnd(false);
        router.get(
            calls ? '/calls' : '/tasks',
            { ...filters, staff: filters.staff ?? 'all', page: 1, ...change },
            {
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    }

    function remember(row, index) {
        sessionStorage.setItem(
            key,
            JSON.stringify({ url, id: row.id, index, page: filters.page, y: window.scrollY }),
        );
    }

    useEffect(() => {
        if (panel) return;
        const previous = JSON.parse(sessionStorage.getItem(key) ?? 'null');
        if (previous?.url !== url) return;
        sessionStorage.removeItem(key);
        const links = document.querySelectorAll('[data-queue-row]');
        const same = Array.from(links).find((el) => el.dataset.queueRow === String(previous.id));
        const target = same ?? (filters.page === previous.page ? links[previous.index] : null);
        if (!target) setEnd(true);
        requestAnimationFrame(() => {
            if (target) {
                window.scrollTo(0, previous.y);
                target.focus({ preventScroll: true });
                target.scrollIntoView({ block: 'nearest' });
            } else {
                notice.current?.focus();
            }
        });
    }, [rows, url, key, filters.page, panel]);

    return (
        <>
            <Head title={views[filters.view]} />
            <ModuleToolbar
                title={title}
                count={total}
                busy={busy}
                primary={
                    <div className="flex flex-wrap items-center gap-3">
                        <span className="hidden text-xs text-muted sm:block">
                            {timezone.replaceAll('_', ' ')}
                        </span>
                        <Link className="btn" href={calls ? '/tasks' : '/calls'}>
                            {calls ? 'My tasks' : 'Calls'}
                        </Link>
                    </div>
                }
                view={
                    <select
                        className="field w-auto max-w-full"
                        aria-label="Queue"
                        value={filters.view}
                        onChange={(event) => visit({ view: event.target.value, due: 'all' })}
                    >
                        {Object.entries(views).map(([key, name]) => (
                            <option key={key} value={key}>
                                {name}
                            </option>
                        ))}
                    </select>
                }
                search={
                    <select
                        className="field w-auto"
                        aria-label={cold ? 'Owner' : 'Assignee'}
                        value={filters.staff ?? 'all'}
                        onChange={(event) => visit({ staff: event.target.value })}
                    >
                        <option value="all">{cold ? 'All owners' : 'All assignees'}</option>
                        {staff.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                                {person.id === auth.user.id ? ' (me)' : ''}
                            </option>
                        ))}
                    </select>
                }
            >
                {!cold && filters.view !== 'overdue' && (
                    <select
                        className="field w-auto"
                        aria-label="Due date"
                        value={filters.due}
                        onChange={(event) => visit({ due: event.target.value })}
                    >
                        {Object.entries(periods).map(([key, name]) => (
                            <option key={key} value={key}>
                                {name}
                            </option>
                        ))}
                    </select>
                )}
                <select
                    className="field w-auto"
                    aria-label="Sort"
                    value={filters.sort}
                    onChange={(event) => visit({ sort: event.target.value })}
                >
                    <option value="asc">{cold ? 'Oldest first' : 'Earliest first'}</option>
                    <option value="desc">{cold ? 'Newest first' : 'Latest first'}</option>
                </select>
            </ModuleToolbar>
            <p className="mb-3 text-[13px] text-muted">
                Open work only · Completed and canceled activities stay on the record.
                {calls && !auth.canDial && ' · Live dialing unavailable'}
            </p>

            {showActiveCall && (
                <div className="mb-3 flex flex-wrap items-center gap-3 text-sm">
                    <Dialer records={[]} current={activeCall} queue />
                    <span>
                        {activeCall.recipient} · {activeCall.outcome}
                    </span>
                    <Link className="text-brand underline" href={'/leads/' + activeCall.lead_id}>
                        Open inquiry
                    </Link>
                </div>
            )}

            {message && (
                <p role="status" className="mb-3 text-[13px] font-medium text-brand">
                    {message}
                </p>
            )}
            <section className="panel overflow-hidden" aria-label={views[filters.view]} aria-busy={busy}>
                {(end || rows.length === 0) && (
                    <div
                        className="flex flex-col items-center gap-3 border-b px-4 py-9 text-center"
                        role="status"
                        tabIndex={-1}
                        ref={notice}
                    >
                        <CircleCheck size={22} className="text-brand" />
                        <p className="font-semibold">
                            {end ? 'You reached the end of this queue.' : 'No work matches this view.'}
                        </p>
                        {filters.staff || !['all', 'overdue'].includes(filters.due) || filters.page > 1 ? (
                            <button className="btn" onClick={() => visit({ staff: 'all', due: 'all' })}>
                                Show all {views[filters.view].toLowerCase()}
                            </button>
                        ) : (
                            <Link className="btn" href="/">
                                Return Home
                            </Link>
                        )}
                    </div>
                )}
                <div
                    className={
                        'table-heading hidden grid-cols-[1.2fr_1.3fr_1.2fr_0.8fr_8rem] items-center gap-4 border-b px-5 py-3 lg:grid ' +
                        (!rows.length ? 'lg:hidden' : '')
                    }
                >
                    <span>Inquiry</span>
                    <span>{cold ? 'Service' : 'Activity'}</span>
                    <span>{cold ? 'Entered' : 'Previous call'}</span>
                    <span>{cold ? 'Owner' : 'Assignee'}</span>
                    <span className="text-right">Action</span>
                </div>
                <ul className="divide-y">
                    {rows.map((row, index) => {
                        const { task, lead, period, previous } = row;
                        const person = task?.assignee ?? lead.owner;
                        const params = new URLSearchParams({
                            return_to: url,
                            ...(cold ? { cold: 1 } : { task: task.id }),
                        });
                        const action = task?.kind === 'task' ? 'complete' : 'call';
                        const inProgress = row.live_call && !row.live_call.ended_at;
                        const unavailable = action === 'call' && (inProgress || row.active_elsewhere);
                        return (
                            <li
                                key={row.id}
                                className="grid grid-cols-2 items-center gap-3 p-4 hover:bg-canvas lg:grid-cols-[1.2fr_1.3fr_1.2fr_0.8fr_8rem] lg:gap-4 lg:px-5"
                            >
                                <div className="col-span-2 min-w-0 lg:col-auto">
                                    <Link
                                        className="scroll-mt-24 font-semibold wrap-anywhere text-brand hover:underline"
                                        data-queue-row={row.id}
                                        href={'/leads/' + lead.id + '?' + params}
                                        onClick={() => remember(row, index)}
                                    >
                                        {lead.name}
                                    </Link>
                                    <div className="mt-1 text-[13px] wrap-anywhere text-muted">
                                        {lead.phone || 'No current phone'}
                                        {action === 'complete' && (
                                            <div>{lead.email || 'No current email'}</div>
                                        )}
                                        {(lead.outreach.phone_conflict ||
                                            (action === 'complete' && lead.outreach.email_conflict)) && (
                                            <div className="text-xs text-amber-800">
                                                Current details differ from the inquiry. Review before
                                                contact.
                                            </div>
                                        )}
                                    </div>
                                </div>
                                {task ? (
                                    <>
                                        <div className="space-y-1">
                                            <div className="flex items-start gap-1.5 text-[13px] font-medium wrap-anywhere">
                                                {task.kind === 'call' ? (
                                                    <Phone size={14} className="mt-0.5 shrink-0" />
                                                ) : (
                                                    <CalendarClock size={14} className="mt-0.5 shrink-0" />
                                                )}
                                                {task.subject}
                                            </div>
                                            <p className="text-xs leading-5 text-muted">
                                                {pretty(task.due_at, timezone, true)}
                                            </p>
                                            <span className={'pill ' + labels[period]}>
                                                {periods[period]}
                                            </span>
                                        </div>
                                        <div className="text-[13px]">
                                            <span className="mb-1 block text-xs text-muted lg:hidden">
                                                Previous call
                                            </span>
                                            {previous ? (
                                                <>
                                                    <div>
                                                        {previous.origin === 'simulated'
                                                            ? 'Simulated'
                                                            : previous.origin === 'manual'
                                                              ? 'Manual'
                                                              : previous.origin === 'dialer'
                                                                ? 'Dialer'
                                                                : 'Unknown'}{' '}
                                                        · {previous.outcome}
                                                        <div className="mt-1 text-xs text-muted">
                                                            Performed by {previous.participant?.name}
                                                        </div>
                                                    </div>
                                                    <div className="mt-1 text-xs text-muted">
                                                        Recorded by {previous.recorder?.name}
                                                    </div>
                                                    <div className="mt-1 text-xs text-muted">
                                                        {pretty(previous.occurred_at, timezone, true)}
                                                    </div>
                                                </>
                                            ) : (
                                                <span className="text-muted">No prior call</span>
                                            )}
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <p className="min-w-0 text-[13px] wrap-anywhere">
                                            {lead.service?.name ?? 'No service selected'}
                                        </p>
                                        <div className="space-y-1">
                                            <Stage lead={lead} />
                                            <div className="text-xs text-muted">
                                                {pretty(lead.entered_at, timezone, true)}
                                                {lead.next_task && (
                                                    <p className="text-xs text-muted wrap-anywhere">
                                                        Next · {lead.next_task.subject} ·{' '}
                                                        {pretty(lead.next_task.due_at, timezone, true)}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </>
                                )}
                                <div className="flex items-center gap-2 text-[13px]">
                                    <Avatar name={person.name} />
                                    {person.name}
                                </div>
                                <div className="flex flex-wrap justify-end gap-1">
                                    {action === 'call' && row.active_elsewhere && (
                                        <span className="text-xs text-muted">
                                            Call in progress on another record
                                        </span>
                                    )}
                                    {action === 'call' &&
                                        !row.active_elsewhere &&
                                        (!activeCall || inProgress) && (
                                            <Dialer
                                                records={[lead]}
                                                cold={cold}
                                                task={task}
                                                current={row.live_call}
                                                queue
                                            />
                                        )}
                                    {!unavailable && (
                                        <button
                                            className="btn"
                                            onClick={() => setPanel({ row, action, index })}
                                        >
                                            {action === 'call' ? 'Log call' : 'Complete'}
                                        </button>
                                    )}
                                    {action === 'call' && !unavailable && (
                                        <CommunicationPreviews
                                            lead={lead}
                                            task={task}
                                            queue
                                            cold={cold}
                                            onLogged={() => {
                                                remember(row, index);
                                                setMessage(
                                                    'Simulated call saved for ' +
                                                        lead.name +
                                                        '. No call was placed.',
                                                );
                                            }}
                                        />
                                    )}
                                    {cold && !unavailable && (
                                        <button
                                            className="btn btn-ghost text-brand"
                                            onClick={() => setPanel({ row, action: 'schedule', index })}
                                        >
                                            Schedule call
                                        </button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
                {total > 0 && (
                    <footer className="flex items-center justify-between border-t px-4 py-3 text-[13px]">
                        <span>
                            Page {filters.page} of {lastPage}
                        </span>
                        <div className="flex gap-2">
                            <button
                                className="btn"
                                disabled={busy || filters.page === 1}
                                aria-label="Previous page"
                                onClick={() => visit({ page: filters.page - 1 })}
                            >
                                <ChevronLeft size={15} />
                            </button>
                            <button
                                className="btn"
                                disabled={busy || filters.page === lastPage}
                                aria-label="Next page"
                                onClick={() => visit({ page: filters.page + 1 })}
                            >
                                <ChevronRight size={15} />
                            </button>
                        </div>
                    </footer>
                )}
            </section>
            {panel && (
                <ActivityPanel
                    lead={panel.row.lead}
                    action={panel.action}
                    task={panel.row.task}
                    previous={panel.row.previous}
                    cold={cold}
                    onClose={(saved) => {
                        if (saved) remember(panel.row, panel.index);
                        setPanel(null);
                    }}
                />
            )}
        </>
    );
}
