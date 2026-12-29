import { Head, Link } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, Inbox, LoaderCircle, Plug, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import OutlookCalendar from '@/Components/OutlookCalendar';
import OutlookMail from '@/Components/OutlookMail';
import { pretty } from '@/Components/Common';
import { outlook } from '@/Components/outlook';

function Connection({ issue, retry }) {
    return (
        <section className="panel max-w-3xl">
            <header className="flex items-center gap-3 border-b px-5 py-4">
                <Plug size={19} className="text-brand" />
                <h2 className="text-base font-semibold">
                    {issue ? 'Mailbox unavailable' : 'Mailbox disconnected'}
                </h2>
            </header>
            <div className="space-y-5 p-5 leading-6">
                {issue ? (
                    <p role="alert">{issue}</p>
                ) : (
                    <p>
                        Mail and calendar are unavailable. You can still log past activity or run a simulation
                        on a CRM record.
                    </p>
                )}
                <div className="flex flex-wrap items-center gap-3">
                    <button type="button" className="btn btn-primary" onClick={retry}>
                        <RefreshCw size={15} />
                        Test connection
                    </button>
                    <Link className="btn" href="/setup#outlook">
                        Mailbox setup
                    </Link>
                    <p className="text-[13px] text-muted">This check only reads the mailbox.</p>
                </div>
            </div>
        </section>
    );
}

export default function Outlook({ recipient, outreach, reply, tab, timezone, today }) {
    const calendarDate = new Date().toLocaleDateString('en-US', {
        timeZone: timezone,
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
    const [attempt, setAttempt] = useState(0);
    const [state, setState] = useState(null);
    useEffect(() => {
        const controller = new AbortController();
        setState(null);
        outlook('check', {}, { signal: controller.signal })
            .then(({ data }) => {
                if (!controller.signal.aborted) setState(data);
            })
            .catch((error) => {
                if (!controller.signal.aborted) setState({ issue: error.message });
            });
        return () => controller.abort();
    }, [attempt]);

    return (
        <>
            <Head title="Outlook" />
            <header className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="page-title">Outlook</h1>
                        {state?.connected && (
                            <span className="pill bg-emerald-50 text-brand">
                                <CheckCircle2 size={13} />
                                Connected
                            </span>
                        )}
                    </div>
                    <p className="mt-1.5 text-[13px] text-muted">
                        {state?.connected
                            ? 'Messages and calendar changes go to the shared Outlook account.'
                            : 'Shared mail and calendar · Admin access'}
                    </p>
                    <p className="mt-1 text-xs text-muted">
                        Real calendar · {calendarDate} · CRM date · {pretty(today, timezone)}
                    </p>
                </div>
                {state?.connected && (
                    <nav aria-label="Outlook" className="flex rounded-lg border bg-white p-1">
                        {[
                            ['mail', 'Mail', Inbox],
                            ['calendar', 'Calendar', CalendarDays],
                        ].map(([key, label, Icon]) => (
                            <Link
                                key={key}
                                href={'/outlook?tab=' + key}
                                aria-current={tab === key ? 'page' : undefined}
                                className={
                                    'flex items-center gap-2 rounded-md px-4 py-2 text-[13px] font-medium ' +
                                    (tab === key ? 'bg-brand text-white' : 'text-muted hover:bg-canvas')
                                }
                            >
                                <Icon size={16} />
                                {label}
                            </Link>
                        ))}
                    </nav>
                )}
            </header>
            {outreach && !recipient && (
                <p role="alert" className="mb-4 rounded-md bg-amber-50 p-3 text-amber-900">
                    {outreach.blocked
                        ? 'Outreach is restricted for this record. The mailbox is still available for other work.'
                        : 'No current email. Review the contact details before opening a message for this customer.'}
                </p>
            )}
            {!state ? (
                <div role="status" className="flex items-center gap-2 text-muted">
                    <LoaderCircle size={16} className="motion-safe:animate-spin" />
                    Checking Outlook connection…
                </div>
            ) : !state.connected ? (
                <Connection issue={state.issue} retry={() => setAttempt((n) => n + 1)} />
            ) : tab === 'calendar' ? (
                <OutlookCalendar timezone={timezone} />
            ) : (
                <OutlookMail
                    key={reply || outreach?.version || 'mail'}
                    recipient={recipient}
                    outreach={outreach}
                    reply={reply}
                />
            )}
        </>
    );
}
