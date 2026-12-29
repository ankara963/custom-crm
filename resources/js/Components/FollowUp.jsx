import { Link, useForm, usePage } from '@inertiajs/react';
import { Ban, Clock3, Mail, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { Dialog, FormErrors, pretty } from './Common';
import { requestKey } from './LeadForm';

function FollowUpDialog({ action, title, deal, contact, owner, onClose }) {
    const { generation, staff, now, timezone } = usePage().props;
    const preference = ['restrict', 'allow'].includes(action);
    const postpone = action === 'postpone';
    const required = action === 'allow' || action === 'decline';
    const form = useForm({
        generation,
        request_key: requestKey(),
        action,
        version: preference ? contact.version : deal.version,
        ...(preference ? {} : { quote_id: deal.current_quote_id }),
        ...(action === 'resume' ? {} : { reason: '' }),
        ...(postpone
            ? {
                  due_at: '',
                  due_offset: '',
                  assignee_id: staff.find((person) => person.active && person.id === owner)?.id ?? '',
              }
            : {}),
    });
    const { data, errors, processing } = form;
    const offsets = errors.due_at?.match(/[+-]\d\d:\d\d/g);
    const stale = errors.generation || errors.version || errors.request_key;
    function close() {
        if (!processing) onClose();
    }
    function submit(event) {
        event.preventDefault();
        if (processing || stale) return;
        const path = preference
            ? '/contacts/' + contact.id + '/preference'
            : '/deals/' + deal.id + '/follow-up';
        form.post(path, {
            preserveScroll: true,
            onSuccess: onClose,
            onNetworkError: () => {
                form.setError('save', 'Connection lost. Retry to check whether this change was saved.');
                return false;
            },
        });
    }
    const description = {
        decline:
            'This deal leaves the active pipeline and counts as lost. Follow-ups stop and the quote stays in history.',
        postpone:
            'Choose who will follow up and when. This replaces open calls. The deal returns to active automatically at the selected time.',
        resume:
            deal?.follow_up_status === 'declined'
                ? 'Reopen the deal for follow-up. The declined quote stays in history. Give a revised quote before recording a sale.'
                : 'Return this deal to active follow-up now. No call or message will be sent.',
        restrict:
            'Stop outbound contact across all inquiries and jobs for this person. Incoming calls and emails can still be logged.',
        allow: 'Only restore contact if this person has given you permission. Record when and how they agreed.',
    };
    return (
        <Dialog title={title} onClose={close}>
            <form onSubmit={submit}>
                <div className="dialog-body">
                    <div>
                        <p className="font-semibold wrap-anywhere">{preference ? contact.name : deal.name}</p>
                        <p className="mt-1 text-[13px] text-muted">{description[action]}</p>
                    </div>
                    {postpone && (
                        <>
                            <label className="block">
                                <span className="label">Follow-up date and time · {timezone}</span>
                                <input
                                    data-focus
                                    className="field"
                                    type="datetime-local"
                                    min={now}
                                    required
                                    value={data.due_at}
                                    aria-invalid={!!errors.due_at}
                                    onChange={(event) =>
                                        form.setData({ ...data, due_at: event.target.value, due_offset: '' })
                                    }
                                />
                            </label>
                            {offsets && (
                                <label className="block">
                                    <span className="label">UTC offset</span>
                                    <select
                                        className="field"
                                        required
                                        value={data.due_offset}
                                        onChange={(event) => form.setData('due_offset', event.target.value)}
                                    >
                                        <option value="">Choose offset</option>
                                        {offsets.map((offset) => (
                                            <option key={offset}>{offset}</option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label className="block">
                                <span className="label">Assignee</span>
                                <select
                                    required
                                    className="field"
                                    value={data.assignee_id}
                                    onChange={(event) => form.setData('assignee_id', event.target.value)}
                                >
                                    <option value="">Choose a team member</option>
                                    {staff
                                        .filter((person) => person.active)
                                        .map((person) => (
                                            <option key={person.id} value={person.id}>
                                                {person.name}
                                            </option>
                                        ))}
                                </select>
                            </label>
                        </>
                    )}
                    {action !== 'resume' && (
                        <label className="block">
                            <span className="label">
                                {action === 'allow' ? 'Documented permission' : 'Reason'}
                                {!required && ' (optional)'}
                            </span>
                            <textarea
                                data-focus={!postpone || undefined}
                                required={required}
                                rows={3}
                                maxLength={500}
                                className="field"
                                value={data.reason}
                                aria-invalid={!!errors.reason}
                                onChange={(event) => form.setData('reason', event.target.value)}
                            />
                        </label>
                    )}
                    <FormErrors errors={errors} />
                </div>
                <footer className="dialog-footer">
                    <button type="button" className="btn" disabled={processing} onClick={close}>
                        Cancel
                    </button>
                    <button
                        type="submit"
                        className={
                            'btn ' +
                            (action === 'decline' || action === 'restrict' ? 'btn-danger' : 'btn-primary')
                        }
                        disabled={processing || !!stale || (required && !data.reason.trim())}
                    >
                        {title}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

export function FollowUpStatus({ deal }) {
    const { timezone } = usePage().props;
    if (deal?.follow_up_status === 'declined') {
        return <span className="pill bg-rose-50 text-rose-900">Declined</span>;
    }
    if (deal?.follow_up_status === 'postponed') {
        return (
            <span className="pill bg-amber-50 text-amber-900">
                Postponed · {pretty(deal.follow_up_at, timezone, true)}
            </span>
        );
    }
    return null;
}

export function ComposeLink({ outreach, href }) {
    const { auth } = usePage().props;
    if (!auth.canOutlook || !outreach.email) return null;
    const content = (
        <>
            <Mail size={15} />
            Compose in Outlook
        </>
    );
    return outreach.blocked ? (
        <button className="btn" disabled title="Outbound contact is paused.">
            {content}
        </button>
    ) : (
        <Link className="btn" href={href}>
            {content}
        </Link>
    );
}

export default function FollowUp({ lead, deal, contact, outreach }) {
    const [action, setAction] = useState(null);
    const person =
        contact ??
        (outreach.contact_id && {
            id: outreach.contact_id,
            version: outreach.contact_version,
            name: outreach.name,
        });
    const restricted = !!(person?.do_not_contact_at || outreach.do_not_contact);
    const declined = deal?.follow_up_status === 'declined';
    const postponed = deal?.follow_up_status === 'postponed';
    const open = deal && ['New lead', 'Pending'].includes(lead.stage) && !lead.parked_at;
    const needsRevision = !!deal?.current_quote?.declined_at;
    const canDecide = open && !declined && !postponed;
    const labels = {
        decline: 'Decline quote',
        postpone: 'Postpone',
        resume: declined ? 'Reopen deal' : 'Resume follow-up',
        restrict: 'Do not contact',
        allow: 'Restore contact permission',
    };
    if (!person && !open && !outreach.blocked) return null;
    return (
        <section
            aria-label="Follow-up"
            id="follow-up"
            className={
                'mt-4 flex scroll-mt-20 flex-wrap items-center gap-3 rounded-lg border p-3 text-[13px] ' +
                (restricted
                    ? 'border-red-200 bg-red-50 text-red-950'
                    : outreach.blocked
                      ? 'border-amber-200 bg-amber-50 text-amber-950'
                      : 'bg-white')
            }
        >
            <div className="min-w-0 flex-1 basis-52 wrap-anywhere">
                <div className="flex flex-wrap items-center gap-2">
                    <strong>
                        {restricted ? 'Do not contact' : contact ? 'Contact preference' : 'Follow-up'}
                    </strong>
                    <FollowUpStatus deal={deal ?? lead?.deal} />
                </div>
                {deal?.follow_up_reason && (postponed || declined) && (
                    <p className="mt-1">{deal.follow_up_reason}</p>
                )}
                {needsRevision && !outreach.blocked && (
                    <p className="mt-1">
                        The previous quote was declined. Give a revised quote before recording a sale.
                    </p>
                )}
                {outreach.blocked && (
                    <p className="mt-1">
                        {restricted
                            ? 'Outbound contact is blocked for all jobs and inquiries.'
                            : 'Outbound contact is paused for this deal.'}{' '}
                        You can still log incoming calls and emails.
                    </p>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {canDecide && (
                    <>
                        <button className="btn" onClick={() => setAction('postpone')} disabled={restricted}>
                            <Clock3 size={15} /> {labels.postpone}
                        </button>
                        {lead.stage === 'Pending' && deal.current_quote_id && !needsRevision && (
                            <button className="btn" onClick={() => setAction('decline')}>
                                {labels.decline}
                            </button>
                        )}
                    </>
                )}
                {(declined || postponed) && (
                    <button className="btn" disabled={restricted} onClick={() => setAction('resume')}>
                        <RotateCcw size={15} /> {labels.resume}
                    </button>
                )}
                {person && (
                    <button className="btn" onClick={() => setAction(restricted ? 'allow' : 'restrict')}>
                        <Ban size={15} />
                        {labels[restricted ? 'allow' : 'restrict']}
                    </button>
                )}
            </div>
            {action && (
                <FollowUpDialog
                    action={action}
                    title={labels[action]}
                    contact={person}
                    deal={deal}
                    owner={lead?.owner_id}
                    onClose={() => setAction(null)}
                />
            )}
        </section>
    );
}
