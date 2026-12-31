import { Head, Link, useForm, usePage, useRemember } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import {
    ArrowRight,
    Plus,
    Phone,
    Mail,
    CalendarPlus,
    FileText,
    CalendarCheck,
    History,
    ListTree,
    PauseCircle,
    Pencil,
    Play,
    UserRound,
    UserRoundCog,
} from 'lucide-react';
import { Avatar, Back, Dialog, FormErrors, Stage, pretty } from '@/Components/Common';
import { useLeadForm } from '@/Components/Layout';
import ReferralTable from '@/Components/ReferralTable';
import PrivateIntake from '@/Components/PrivateIntake';

import { BillingActions, InvoiceStrip } from '@/Components/BillingActions';
import SampleFiles from '@/Components/SampleFiles';
import Dialer from '@/Components/Dialer';
import CommunicationPreviews from '@/Components/CommunicationPreviews';
import ActivityPanel, { TaskActions } from '@/Components/ActivityPanel';
import Timeline, { CommunicationByline, withProviderEvents } from '@/Components/Timeline';
import Convert from '@/Components/Convert';
import MoveDeal, { DealReview } from '@/Components/MoveDeal';
import FollowUp from '@/Components/FollowUp';
import RecordEmailAction, { emailTarget } from '@/Components/RecordEmailAction';
import RecordEmails from '@/Components/RecordEmails';
import QuoteVersions, { money } from '@/Components/QuoteVersions';
import { requestKey } from '@/Components/LeadForm';

const finished = (lead) => ['Closed', 'Completed'].includes(lead.stage);
const actions = { owner: 'Change owner', park: 'Park lead', restore: 'Restore lead' };
function ActionDialog({ lead, action, onClose }) {
    const {
        url,
        props: { staff, generation, today, timezone },
    } = usePage();
    const [review, setReview] = useState(false);
    const paused = lead.tasks.filter((task) => task.state === 'paused');
    const inputs = {
        owner: { owner_id: '' },
        park: { park_reason: '', confirmed: true },
        restore: { next_action: '', next_action_date: '', resume: [] },
    };
    const form = useForm({
        generation,
        version: lead.version,
        request_key: requestKey(),
        record_deal_id: url.startsWith('/deals/') ? lead.deal?.id : null,
        return_to: new URL(url, location.origin).searchParams.get('return_to'),
        ...inputs[action],
    });
    const cancellations = paused.length - (form.data.resume?.length ?? 0);
    function submit(e) {
        e.preventDefault();
        if (action === 'restore' && !review) {
            setReview(true);
            return;
        }
        form.submit(action === 'owner' ? 'patch' : 'post', '/leads/' + lead.id + '/' + action, {
            preserveScroll: true,
            onSuccess: onClose,
            onError: () => setReview(false),
        });
    }
    return (
        <Dialog title={actions[action]} onClose={onClose}>
            <form onSubmit={submit}>
                <div className="dialog-body">
                    {action === 'owner' && (
                        <>
                            <p className="wrap-anywhere">
                                {lead.owner.name} currently owns <strong>{lead.name}</strong>. Reassigning
                                keeps the original referral and creator.
                            </p>
                            <label className="block">
                                <span className="label">New owner</span>
                                <select
                                    data-focus
                                    required
                                    className="field"
                                    value={form.data.owner_id}
                                    onChange={(e) => form.setData('owner_id', e.target.value)}
                                >
                                    <option value="">Choose a team member</option>
                                    {staff
                                        .filter((user) => user.active && user.id !== lead.owner_id)
                                        .map((user) => (
                                            <option key={user.id} value={user.id}>
                                                {user.name}
                                            </option>
                                        ))}
                                </select>
                            </label>
                        </>
                    )}
                    {action === 'park' && (
                        <>
                            <p>
                                This removes the lead from open views. Its stage stays the same. You can
                                restore it from Parked.
                            </p>
                            {lead.next_action && (
                                <div className="rounded-lg bg-amber-50 p-3 wrap-anywhere text-amber-900">
                                    All open activities will pause, including
                                    <br />
                                    <strong>{lead.next_action}</strong>
                                    {lead.next_action_date && ' · ' + pretty(lead.next_action_date, timezone)}
                                </div>
                            )}
                            <label className="block">
                                <span className="label">Reason for parking</span>
                                <textarea
                                    data-focus
                                    required
                                    rows="3"
                                    maxLength={500}
                                    className="field"
                                    value={form.data.park_reason}
                                    onChange={(e) => form.setData('park_reason', e.target.value)}
                                />
                            </label>
                        </>
                    )}
                    {action === 'restore' && (
                        <>
                            <p>
                                {review
                                    ? 'Review these changes before restoring the lead.'
                                    : 'Choose a new task and select any calls to resume. Canceled activities stay in history.'}
                            </p>
                            <p role="status" className="rounded-md bg-amber-50 p-3 text-amber-900">
                                {cancellations} {cancellations === 1 ? 'activity' : 'activities'} will be
                                canceled. {form.data.resume.length} will resume.
                            </p>
                            {paused.map((t) => {
                                const index = form.data.resume.findIndex((item) => item.id === t.id);
                                const choice = form.data.resume[index];
                                const offsets =
                                    form.errors['resume.' + index + '.due_at']?.match(/[+-]\d\d:\d\d/g);
                                const patch = (changes) =>
                                    form.setData(
                                        'resume',
                                        form.data.resume.map((row) =>
                                            row.id === t.id ? { ...row, ...changes } : row,
                                        ),
                                    );
                                return (
                                    <div key={t.id} className="min-w-0 rounded-lg border p-3 wrap-anywhere">
                                        <p className="font-semibold">
                                            {t.kind === 'call' ? 'Call' : 'Task'} · {t.subject}
                                        </p>
                                        <p className="my-1 text-[13px] text-muted">
                                            {t.assignee.name} · Due {pretty(t.due_at, timezone, true)}
                                        </p>
                                        <p className={choice ? 'text-brand' : 'text-red-800'}>
                                            {choice
                                                ? 'Resume' +
                                                  (choice.due_at
                                                      ? ' · ' +
                                                        pretty(choice.due_at + 'Z', 'UTC', true) +
                                                        ' ' +
                                                        (choice.offset
                                                            ? 'UTC' + choice.offset
                                                            : timezone.split('/').at(-1).replaceAll('_', ' '))
                                                      : ' at a new time')
                                                : 'Will be canceled'}
                                        </p>
                                        {!review &&
                                            t.kind === 'call' &&
                                            (t.assignee.active &&
                                            lead.outreach.phone &&
                                            !lead.outreach.blocked ? (
                                                <label className="mt-2 flex items-center gap-2">
                                                    <input
                                                        type="checkbox"
                                                        checked={!!choice}
                                                        onChange={(e) =>
                                                            form.setData(
                                                                'resume',
                                                                e.target.checked
                                                                    ? [
                                                                          ...form.data.resume,
                                                                          { id: t.id, due_at: '' },
                                                                      ]
                                                                    : form.data.resume.filter(
                                                                          (item) => item.id !== t.id,
                                                                      ),
                                                            )
                                                        }
                                                    />
                                                    Resume {t.subject}
                                                </label>
                                            ) : (
                                                <p className="text-[13px] text-muted">
                                                    {lead.outreach.blocked
                                                        ? 'Outbound contact is paused.'
                                                        : !t.assignee.active
                                                          ? 'Inactive assignee'
                                                          : 'No current phone. Review the contact before resuming.'}
                                                </p>
                                            ))}
                                        {!review && choice && (
                                            <label className="label mt-2">
                                                New call date and time
                                                <input
                                                    required
                                                    className="field mt-1"
                                                    type="datetime-local"
                                                    value={choice.due_at}
                                                    onChange={(e) =>
                                                        patch({ due_at: e.target.value, offset: '' })
                                                    }
                                                />
                                            </label>
                                        )}
                                        {!review && choice && offsets && (
                                            <select
                                                className="field"
                                                aria-label="UTC offset"
                                                value={choice.offset || ''}
                                                onChange={(e) => patch({ offset: e.target.value })}
                                            >
                                                <option value="">Choose UTC offset</option>
                                                {offsets.map((value) => (
                                                    <option key={value}>{value}</option>
                                                ))}
                                            </select>
                                        )}
                                    </div>
                                );
                            })}
                            {review ? (
                                <div className="rounded-md bg-canvas p-3 wrap-anywhere">
                                    <p className="font-semibold">New task · {form.data.next_action}</p>
                                    <p className="text-[13px] text-muted">
                                        {lead.owner.name} ·{' '}
                                        {pretty(form.data.next_action_date || today, timezone)}
                                    </p>
                                </div>
                            ) : (
                                <>
                                    <label className="block">
                                        <span className="label">Next action</span>
                                        <input
                                            data-focus
                                            required
                                            maxLength={200}
                                            className="field"
                                            value={form.data.next_action}
                                            onChange={(e) => form.setData('next_action', e.target.value)}
                                        />
                                    </label>
                                    <label className="block">
                                        <span className="label">Due date (defaults to today at 5 PM)</span>
                                        <input
                                            type="date"
                                            min={today}
                                            className="field"
                                            value={form.data.next_action_date}
                                            onChange={(e) => form.setData('next_action_date', e.target.value)}
                                        />
                                    </label>
                                </>
                            )}
                        </>
                    )}
                    <FormErrors errors={form.errors} />
                </div>
                <footer className="dialog-footer">
                    <button className="btn" type="button" onClick={onClose}>
                        Cancel
                    </button>
                    {review && (
                        <button
                            className="btn"
                            type="button"
                            disabled={form.processing}
                            onClick={() => setReview(false)}
                        >
                            Back
                        </button>
                    )}
                    <button
                        className="btn btn-primary"
                        disabled={form.processing || !!form.errors.version || !!form.errors.generation}
                    >
                        {action === 'park'
                            ? 'Confirm and park'
                            : action === 'restore' && !review
                              ? 'Review restore'
                              : actions[action]}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

function Field({ label, children }) {
    return (
        <div className="min-w-0">
            <dt className="mb-1 text-[13px] text-muted">{label}</dt>
            <dd className="whitespace-pre-wrap wrap-anywhere">{children || '—'}</dd>
        </div>
    );
}

function LeadInfo({ lead, onAssign }) {
    const {
        url,
        props: { timezone, generation, hasPrivateIntake },
    } = usePage();
    const back = '?return_to=' + encodeURIComponent(url);
    return (
        <div className="grid items-start gap-5 xl:grid-cols-[1.6fr_1fr]">
            <div className="space-y-5">
                <section className="panel">
                    <header className="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4">
                        <h2 className="text-base font-semibold">Inquiry details</h2>
                        {hasPrivateIntake && (
                            <PrivateIntake
                                key={generation + '/' + lead.id}
                                lead={lead}
                                generation={generation}
                            />
                        )}
                    </header>
                    <dl className="grid gap-6 p-5 sm:grid-cols-2">
                        <Field label={lead.contact_id ? 'Original inquiry email' : 'Email'}>
                            {lead.email}
                        </Field>
                        <Field label={lead.contact_id ? 'Original inquiry phone' : 'Phone'}>
                            {lead.phone}
                        </Field>
                        <Field label="Original interest">
                            {lead.service && lead.service.name + (lead.service.active ? '' : ' (archived)')}
                        </Field>
                        <Field label="Linked contact">
                            {lead.contact ? (
                                <Link
                                    href={'/contacts/' + lead.contact.id + back}
                                    className="font-medium text-brand hover:underline"
                                >
                                    {lead.contact.name}
                                </Link>
                            ) : (
                                'No contact linked'
                            )}
                        </Field>
                    </dl>
                </section>
                <nav
                    className="flex flex-wrap gap-5 px-1 text-[13px] font-medium text-brand"
                    aria-label="Activity sections"
                >
                    <a className="hover:underline" href="#open">
                        Open Activities
                    </a>
                    <a className="hover:underline" href="#closed">
                        Closed Activities
                    </a>
                    <a className="hover:underline" href="#notes">
                        Notes
                    </a>
                </nav>
            </div>
            <section className="panel">
                <h2 className="border-b px-5 py-4 text-base font-semibold">Ownership and referral</h2>
                <dl className="space-y-5 p-5">
                    <Field label="Owner">
                        <div className="flex flex-wrap items-center gap-2">
                            <Avatar name={lead.owner.name} />
                            <strong className="font-medium">{lead.owner.name}</strong>
                            {!finished(lead) && (
                                <button className="btn btn-ghost ml-auto px-2 text-brand" onClick={onAssign}>
                                    <UserRoundCog size={16} />
                                    Change owner
                                </button>
                            )}
                        </div>
                    </Field>
                    <Field label="Referred by">
                        {lead.broker ? (
                            <Link
                                className="font-medium text-brand hover:underline"
                                href={'/brokers/' + lead.broker.id + back}
                            >
                                {lead.broker.name}
                                {!lead.broker.active && ' (archived)'}
                            </Link>
                        ) : lead.source === 'direct' ? (
                            'Direct'
                        ) : (
                            'Unknown'
                        )}
                    </Field>
                    <Field label="Entered by">{lead.creator.name}</Field>
                    <Field label="Entered on">{pretty(lead.entered_at, timezone, true)}</Field>
                    <Field label="Stage">{lead.stage}</Field>
                </dl>
            </section>
        </div>
    );
}

const origin = (item) =>
    ({
        manual: 'Manual',
        simulated: 'Simulated',
        dialer: 'Dialer',
        outlook: 'Outlook',
        unknown: 'Origin unknown',
    })[item.origin] || 'Origin unknown';

function Activities({ lead, highlight, communicationEvents }) {
    const { timezone } = usePage().props;
    const open = lead.tasks.filter((t) => ['open', 'paused'].includes(t.state));
    const closed = lead.tasks.filter((t) => !open.includes(t));
    const notes = lead.interactions.filter((item) => item.kind === 'note');
    const logged = lead.interactions.filter((item) => item.kind !== 'note');
    const cls = 'scroll-mt-20 px-5 py-4 wrap-anywhere target:bg-brand-wash';
    return (
        <>
            {[
                ['open', lead.parked_at ? 'Paused Activities' : 'Open Activities', open],
                ['closed', 'Closed Activities', closed],
            ].map(([key, title, items]) => (
                <section id={key} key={key} tabIndex={-1} className="panel scroll-mt-20 divide-y">
                    <h2 className="px-5 py-4 text-base font-semibold">
                        {title} <span className="ml-1 text-sm font-normal text-muted">{items.length}</span>
                    </h2>
                    {!items.length && <p className="p-5 text-muted">No {title.toLowerCase()}.</p>}
                    {items.map((t) => (
                        <article
                            id={'task-' + t.id}
                            key={t.id}
                            className={
                                cls +
                                ' flex flex-wrap items-center justify-between gap-3 ' +
                                (highlight === t.id ? 'bg-brand-wash' : '')
                            }
                        >
                            <div className="min-w-0 flex-1 basis-48">
                                <h3 className="font-medium">
                                    {t.kind === 'call' ? 'Call' : 'Task'} · {t.subject}
                                </h3>
                                <div className="mt-1 text-[13px] text-muted">
                                    {t.assignee.name} · {pretty(t.due_at, timezone, true)} · {t.state}
                                </div>
                                {t.previous_task?.interaction && (
                                    <div className="mt-1 text-[13px] text-muted">
                                        Previous call · {origin(t.previous_task.interaction)} ·{' '}
                                        {t.previous_task.interaction.outcome}
                                    </div>
                                )}
                                {t.disposition && <p className="mt-1 text-[13px]">{t.disposition}</p>}
                                {t.replacement && (
                                    <a
                                        className="text-[13px] text-brand hover:underline"
                                        href={'#task-' + t.replacement.id}
                                    >
                                        Replacement · {pretty(t.replacement.due_at, timezone, true)}
                                    </a>
                                )}
                            </div>
                            <TaskActions lead={lead} task={t} />
                        </article>
                    ))}
                </section>
            ))}
            {[
                ['interactions', 'Calls and emails', logged],
                ['notes', 'Notes', notes],
            ].map(([key, title, items]) => (
                <section id={key} key={key} tabIndex={-1} className="panel scroll-mt-20 divide-y">
                    <h2 className="px-5 py-4 text-base font-semibold">{title}</h2>
                    {key === 'notes' && lead.note && (
                        <p className={cls + ' whitespace-pre-wrap'}>Intake · {lead.note}</p>
                    )}
                    {!items.length && !(key === 'notes' && lead.note) && (
                        <p className="p-5 text-muted">No {title.toLowerCase()} yet.</p>
                    )}
                    {items.map((item) => (
                        <article key={item.id} id={'interaction-' + item.id} className={cls}>
                            {item.outcome && (
                                <h3 className="mb-1 font-medium">
                                    {item.direction} {item.kind} · {item.outcome}
                                </h3>
                            )}
                            {item.kind !== 'note' && (
                                <CommunicationByline
                                    event={communicationEvents.get(item.id)}
                                    item={item}
                                    customer={lead.name}
                                />
                            )}
                            {item.subject && <p className="mt-2 font-medium">{item.subject}</p>}
                            <p className="whitespace-pre-wrap">{item.summary}</p>
                            {item.call?.ended_at && <Dialer records={[lead]} followUp={item.call} />}
                            {item.kind === 'note' && (
                                <p className="mt-2 text-xs text-muted">
                                    {item.participant && 'Performed by ' + item.participant.name + ' · '}
                                    Recorded by {item.recorder.name} ·{' '}
                                    {pretty(item.occurred_at, timezone, true)} · {origin(item)}
                                </p>
                            )}
                        </article>
                    ))}
                </section>
            ))}
        </>
    );
}

function RelatedWork({ lead, deal, related, quotes, back, showActivities }) {
    const jobs = related.filter((item) => item.deal);
    const inquiries = related.filter((item) => !item.deal);
    const job = deal ?? lead.deal;
    const invoice = deal?.billing?.invoice ?? lead.deal?.invoice;
    const link =
        'flex min-w-0 items-center justify-between gap-2 px-5 py-4 font-medium wrap-anywhere text-brand hover:bg-canvas';
    return (
        <div className="space-y-5">
            <section className="panel divide-y" aria-label="Linked records">
                {lead.contact ? (
                    <Link href={'/contacts/' + lead.contact.id + back} className={link}>
                        Contact · {lead.contact.name} <ArrowRight size={16} />
                    </Link>
                ) : (
                    <p className="px-5 py-4 text-muted">No contact linked</p>
                )}
                {deal ? (
                    <Link href={'/leads/' + lead.id + back} className={link}>
                        Source inquiry #{lead.id} · {lead.name} <ArrowRight size={16} />
                    </Link>
                ) : (
                    lead.deal && (
                        <Link href={'/deals/' + lead.deal.id + back} className={link}>
                            Deal · {lead.deal.name} <ArrowRight size={16} />
                        </Link>
                    )
                )}
                {invoice ? (
                    <Link href={'/invoices/' + invoice.id + back} className={link}>
                        Invoice · {invoice.number} <ArrowRight size={16} />
                    </Link>
                ) : (
                    job && (
                        <p className="px-5 py-4 text-muted">
                            {deal?.billing?.gap ? 'Invoice needs review' : 'No invoice issued'}
                        </p>
                    )
                )}
                <button type="button" onClick={showActivities} className={link + ' w-full text-left'}>
                    Activities · Calls and tasks ({lead.tasks.length}) · Logged interactions (
                    {lead.interactions.length}) <ArrowRight size={16} />
                </button>
            </section>
            {job && (
                <section className="panel">
                    <h2 className="border-b px-5 py-4 text-base font-semibold">
                        Quote versions <span className="text-sm font-normal text-muted">{quotes.length}</span>
                    </h2>
                    <QuoteVersions quotes={quotes} />
                </section>
            )}
            {lead.contact && <SampleFiles contactId={lead.contact.id} dealId={job?.id ?? null} />}
            {lead.contact && (
                <section className="panel divide-y">
                    <h2 className="px-5 py-4 text-base font-semibold">
                        Other jobs <span className="text-sm font-normal text-muted">{jobs.length}</span>
                    </h2>
                    {jobs.map((job) => (
                        <Link className={link} key={job.id} href={'/deals/' + job.deal.id + back}>
                            {job.deal.name} <Stage lead={job} />
                        </Link>
                    ))}
                    {!!inquiries.length && (
                        <>
                            <h2 className="px-5 py-4 text-base font-semibold">
                                Other inquiries{' '}
                                <span className="text-sm font-normal text-muted">{inquiries.length}</span>
                            </h2>
                            <ReferralTable records={inquiries} />
                        </>
                    )}
                </section>
            )}
        </div>
    );
}

export default function Show({ lead: inquiry, deal, related, quotes, emailContext, providerEvents = [] }) {
    const lead = {
        ...inquiry,
        events: withProviderEvents(inquiry.events, providerEvents),
        interactions: withProviderEvents(
            inquiry.interactions,
            providerEvents.map((event) => ({
                id: event.id,
                kind: event.type,
                origin: event.changes.Origin.toLowerCase(),
                outcome: event.changes.Outcome,
                direction: event.changes.Direction,
                summary: event.changes.Note,
                occurred_at: event.occurred_at,
                participant: event.actor,
                recorder: event.actor,
                call: event.call,
            })),
        ),
    };
    const {
        url,
        props: { timezone, auth, generation },
    } = usePage();
    const search = new URL(url, location.origin).searchParams;
    const selected = lead.tasks.find((t) => t.id === Number(search.get('task')));
    const next = lead.next_task;
    const last = lead.interactions.find((item) => item.kind !== 'note');
    const communicationEvents = new Map(
        lead.events
            .filter((event) => ['call', 'email'].includes(event.type))
            .map((event) => [event.source_type === 'interaction' ? event.source_id : event.id, event]),
    );
    const { openLead } = useLeadForm();
    const [action, setAction] = useState(null);
    const [tab, setTab] = useRemember(
        'Info',
        ['record-tab', generation, auth.user.id, lead.id, deal?.id].join('/'),
    );
    const active = !lead.parked_at;
    const { blocked } = lead.outreach;
    const paused = ['declined', 'postponed'].includes(deal?.follow_up_status);
    const declined = !!deal?.current_quote?.declined_at;
    const handoff = deal && active && lead.stage === 'Closed';
    const needsReview = deal?.needs_review && !blocked;
    const inlineSchedule = handoff || needsReview;
    function showInfo(id) {
        setTab('Info');
        requestAnimationFrame(() => document.getElementById(id)?.focus());
    }
    const name = deal?.name || lead.name;
    const back = '?return_to=' + encodeURIComponent(url);
    const close = () => setAction(null);
    const tabs = [
        ['Info', UserRound],
        ['Timeline', History],
        ['Emails', Mail],
        ['Related', ListTree],
    ];
    const openCalls = lead.tasks.filter((t) => !blocked && t.kind === 'call' && t.state === 'open');
    const callTask =
        openCalls.find((t) => t.id === selected?.id) ?? (openCalls.length === 1 ? openCalls[0] : null);
    const buttons = [
        ['note', 'Add note', Plus],
        ['call', 'Log call', Phone],
        ['schedule', 'Schedule', CalendarPlus],
    ];
    useEffect(() => {
        const target = search.get('interaction')
            ? 'interaction-' + search.get('interaction')
            : selected
              ? 'task-' + selected.id
              : null;
        if (target) document.getElementById(target)?.scrollIntoView({ block: 'center' });
    }, [url]);
    return (
        <>
            <Head title={name} />
            <Back fallback={deal ? '/deals' : '/leads'} />
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex min-w-0 flex-1 basis-72 items-center gap-3">
                    <Avatar name={lead.name} large />
                    <div className="min-w-0">
                        <h1 className="page-title wrap-anywhere">{name}</h1>
                        <div className="mt-1.5 flex flex-wrap items-center gap-2 text-[13px] text-muted">
                            <Stage lead={lead} />
                            Owner · {lead.owner.name}
                            <span className="min-w-0 wrap-anywhere">
                                ·{' '}
                                {lead.outreach.name &&
                                    lead.outreach.name !== name &&
                                    lead.outreach.name + ' · '}
                                {lead.outreach.email || 'No current email'} ·{' '}
                                {lead.outreach.phone || 'No current phone'}
                            </span>
                            {(lead.outreach.email_conflict || lead.outreach.phone_conflict) && (
                                <p className="basis-full text-amber-800">
                                    Contact details differ from the original inquiry. Review the current
                                    profile before reaching out.
                                </p>
                            )}
                        </div>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    {!lead.converted_at && (
                        <button className="btn" onClick={() => setAction(active ? 'park' : 'restore')}>
                            {active ? <PauseCircle size={16} /> : <Play size={15} />}
                            {active ? 'Park lead' : 'Restore lead'}
                        </button>
                    )}
                    {deal && (!blocked || finished(lead)) && !declined && (
                        <MoveDeal deal={deal} lead={lead} />
                    )}
                    {deal && !paused && !declined && <BillingActions billing={deal.billing} link={false} />}
                    {!finished(lead) && (
                        <button className="btn" onClick={() => openLead({ lead, full: true })}>
                            <Pencil size={15} />
                            Edit lead
                        </button>
                    )}
                    {active && !lead.converted_at && (
                        <button className="btn btn-primary" onClick={() => setAction('convert')}>
                            <ArrowRight size={16} />
                            Convert
                        </button>
                    )}
                    {!deal && lead.deal && (
                        <Link href={'/deals/' + lead.deal.id + back} className="btn btn-primary">
                            Open deal
                            <ArrowRight size={16} />
                        </Link>
                    )}
                    {deal && active && !finished(lead) && !blocked && (
                        <Link href={'/deals/' + deal.id + '/quote'} className="btn btn-primary">
                            <FileText size={15} />
                            {deal.draft
                                ? 'Edit draft'
                                : deal.current_quote_id
                                  ? 'Revise quote'
                                  : 'Create quote'}
                        </Link>
                    )}
                </div>
            </header>
            <FollowUp lead={lead} deal={deal} outreach={lead.outreach} />
            {lead.parked_at && (
                <div className="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 wrap-anywhere text-amber-950">
                    <strong>Reason for parking</strong>
                    <p className="mt-1">{lead.park_reason}</p>
                </div>
            )}
            <section className="panel mt-5 divide-y">
                <div
                    className={
                        'grid gap-4 p-4 sm:divide-x sm:p-5 ' + (deal ? 'sm:grid-cols-3' : 'sm:grid-cols-2')
                    }
                >
                    <div className="min-w-0 pr-3">
                        <div className="eyebrow mb-1.5">Last interaction</div>
                        <p className="font-medium wrap-anywhere">
                            {!last
                                ? 'No calls or emails yet'
                                : last.kind === 'email'
                                  ? 'Email · ' + last.outcome
                                  : last.outcome + ' · ' + origin(last) + ' ' + last.kind}
                        </p>
                        {last?.kind === 'email' && (
                            <CommunicationByline
                                event={communicationEvents.get(last.id)}
                                item={last}
                                customer={lead.name}
                            />
                        )}
                        {last?.kind === 'call' && (
                            <p className="mt-1 text-[13px] text-muted">
                                {pretty(last.occurred_at, timezone, true)} ·{' '}
                                {last.participant && 'Performed by ' + last.participant.name + ' · '}
                                Recorded by {last.recorder.name}
                            </p>
                        )}
                    </div>
                    <section className="min-w-0 pr-3 wrap-anywhere" aria-labelledby="next-action">
                        <h2 className="eyebrow mb-1.5" id="next-action">
                            {handoff ? 'Work handoff' : active ? 'Next action' : 'Paused action'}
                        </h2>
                        {handoff && <p className="mb-1">Job owner · {lead.owner.name}</p>}
                        {!blocked && <DealReview deal={deal} onSchedule={() => setAction('schedule')} />}
                        {!needsReview && (
                            <p className="font-medium wrap-anywhere">
                                {handoff && next && 'Next activity · '}
                                {active ? next?.subject || 'No action scheduled' : lead.next_action || 'None'}
                            </p>
                        )}
                        {next && (
                            <p className="mt-1 text-[13px] text-muted">
                                {pretty(next.due_at, timezone, true)} · {next.assignee.name}
                            </p>
                        )}
                        {handoff && (
                            <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] font-medium text-brand">
                                <button type="button" className="btn" onClick={() => setAction('schedule')}>
                                    <CalendarPlus size={15} />
                                    Schedule
                                </button>
                                <button
                                    type="button"
                                    className="hover:underline"
                                    onClick={() => showInfo('open')}
                                >
                                    View activities
                                </button>
                                <button
                                    type="button"
                                    className="hover:underline"
                                    onClick={() => showInfo('files')}
                                >
                                    Customer files
                                </button>
                            </div>
                        )}
                    </section>
                    {deal && (
                        <div>
                            <div className="eyebrow mb-1.5">
                                {declined ? 'Declined quote' : 'Quoted value'}
                            </div>
                            <p className="text-xl font-semibold">
                                {deal.current_quote ? money(deal.current_quote.amount_cents) : '—'}
                            </p>
                            {deal.draft && (
                                <p className="mt-1 text-xs text-muted">
                                    Draft · {money(deal.draft.amount_cents)}
                                </p>
                            )}
                        </div>
                    )}
                </div>
                <div className="flex flex-wrap items-center gap-1 px-2 py-2 sm:px-3">
                    {buttons
                        .filter(
                            ([key]) => key === 'note' || (active && !(key === 'schedule' && inlineSchedule)),
                        )
                        .map(([key, label, Icon]) => (
                            <button
                                key={key}
                                className="btn btn-ghost text-brand"
                                onClick={() => setAction(key)}
                            >
                                <Icon size={15} />
                                {label}
                            </button>
                        ))}
                    {tab !== 'Emails' && active && (
                        <RecordEmailAction outreach={emailTarget({ ...lead, deal: deal || lead.deal })} />
                    )}
                    <Dialer records={[lead]} events={providerEvents} task={callTask} />
                    {active && <CommunicationPreviews lead={lead} task={callTask} />}
                    {deal && (
                        <Link className="btn btn-ghost ml-auto text-brand" href={'/leads/' + lead.id + back}>
                            Original lead <ArrowRight size={14} />
                        </Link>
                    )}
                </div>
            </section>
            <nav aria-label="Record details" className="my-5 flex flex-wrap gap-4 border-b sm:gap-7">
                {tabs.map(([key, Icon]) => (
                    <button
                        key={key}
                        aria-pressed={tab === key}
                        onClick={() => setTab(key)}
                        className="flex items-center gap-1.5 border-b-2 border-transparent py-3 font-medium text-muted hover:text-brand aria-pressed:border-brand aria-pressed:text-brand"
                    >
                        <Icon className="hidden sm:block" size={16} />
                        {key}
                    </button>
                ))}
            </nav>
            {tab === 'Info' && (
                <div className="space-y-5">
                    {deal?.billing?.gap && (
                        <p className="rounded-lg bg-amber-50 p-4 text-amber-950" role="status">
                            Billing history needs review. {deal.billing.gap}
                        </p>
                    )}
                    {deal?.billing?.invoice && (
                        <InvoiceStrip invoice={deal.billing.invoice} billing={deal.billing} />
                    )}
                    {deal && (
                        <section className="panel">
                            <header className="flex flex-wrap justify-between gap-2 border-b px-5 py-4">
                                <h2 className="min-w-0 text-base font-semibold wrap-anywhere">
                                    Quotes{' '}
                                    <span className="font-normal text-muted">
                                        · {deal.service?.name ?? 'Service unavailable'}
                                    </span>
                                </h2>
                                <Link
                                    href={'/contacts/' + deal.contact_id + back}
                                    className="text-brand hover:underline"
                                >
                                    {deal.contact.name} · View contact
                                </Link>
                            </header>
                            <QuoteVersions quotes={quotes} />
                        </section>
                    )}
                    <LeadInfo lead={lead} onAssign={() => setAction('owner')} />
                    {deal && (
                        <SampleFiles
                            key={deal.billing?.invoice?.id ?? 0}
                            contactId={deal.contact_id}
                            dealId={deal.id}
                        />
                    )}
                    <Activities
                        lead={lead}
                        highlight={selected?.id}
                        communicationEvents={communicationEvents}
                    />
                </div>
            )}
            {tab === 'Timeline' && (
                <Timeline events={lead.events} customer={lead.name} blocked={blocked || !active} />
            )}
            {tab === 'Emails' && (
                <RecordEmails
                    current={lead}
                    records={[{ ...lead, deal: deal || lead.deal }, ...related]}
                    contact={emailContext?.contact}
                    events={withProviderEvents(lead.events, emailContext?.otherEvents ?? [])}
                />
            )}
            {tab === 'Related' && (
                <RelatedWork
                    lead={lead}
                    deal={deal}
                    related={related}
                    quotes={quotes}
                    back={back}
                    showActivities={() => showInfo('open')}
                />
            )}
            {actions[action] && <ActionDialog lead={lead} action={action} onClose={close} />}
            {action === 'convert' && <Convert lead={lead} onClose={close} />}
            {buttons.some(([key]) => key === action) && (
                <ActivityPanel
                    lead={lead}
                    task={action === 'call' ? callTask : null}
                    callChoices={action === 'call' ? openCalls : []}
                    action={action}
                    cold={
                        !blocked &&
                        !inlineSchedule &&
                        search.get('cold') === '1' &&
                        ['call', 'schedule'].includes(action) &&
                        !lead.interactions.some((i) => i.kind === 'call') &&
                        !lead.tasks.some((t) => t.kind === 'call' && t.state === 'open')
                    }
                    onClose={close}
                />
            )}
        </>
    );
}
