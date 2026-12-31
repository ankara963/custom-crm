import { useForm, usePage } from '@inertiajs/react';
import { ArrowUpRight, Check, ChevronDown, ChevronUp, LoaderCircle, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import DirectoryNotice from '@/Components/DirectoryNotice';
import LeadIntakeFields, { emptyIntake, uploadErrors } from '@/Components/LeadIntakeFields';

const sources = { broker: 'Broker referral', direct: 'Direct', unknown: 'Unknown' };
const active = (item) => item.active;

export function requestKey() {
    if (crypto.randomUUID) return crypto.randomUUID();
    // Plain HTTP on a local network does not expose randomUUID.
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

function useMatches(email, phone, lead) {
    const [result, setResult] = useState(null);
    const [attempt, retry] = useState(0);
    const changed = !lead || email !== (lead.email ?? '') || phone !== (lead.phone ?? '');
    const shouldCheck = changed && (email.includes('@') || phone.replace(/\D/g, '').length >= 7);
    useEffect(() => {
        setResult(null);
        if (!shouldCheck) return;
        const controller = new AbortController();
        const timeout = setTimeout(async () => {
            const params = new URLSearchParams({ email, phone });
            if (lead) params.set('exclude_id', lead.id);
            try {
                const response = await fetch('/leads/matches?' + params, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (!controller.signal.aborted) setResult(data);
            } catch {
                if (!controller.signal.aborted) setResult({ error: true });
            }
        }, 280);
        return () => {
            clearTimeout(timeout);
            controller.abort();
        };
    }, [email, phone, lead?.id, shouldCheck, attempt]);
    return { result, retry: () => retry((n) => n + 1), pending: shouldCheck && !result };
}

function PossibleMatches({ form, lead, matches }) {
    const { data } = form;
    const { result, retry, pending } = matches;
    const error = form.errors.contact_id;
    const choose = (id) => {
        form.setData((current) => ({ ...current, contact_id: id, separate: !id }));
        form.clearErrors('contact_id');
    };
    if (!error && !pending && !result?.error && !result?.contacts?.length && !result?.leads?.length)
        return null;
    return (
        <section aria-live="polite" className="rounded-lg border border-line bg-canvas px-3.5 py-2.5 text-sm">
            {pending && <p className="muted">Checking for matching records…</p>}
            {result?.error && (
                <p>
                    Couldn’t check for matches. Your entries are still here.{' '}
                    <button className="font-medium text-brand underline" type="button" onClick={retry}>
                        Try again
                    </button>
                </p>
            )}
            {error && (
                <p role="alert" className="error">
                    {error}
                </p>
            )}
            {!pending && !result?.error && (
                <>
                    <div className="mb-2 font-semibold">Possible matches</div>
                    {!lead &&
                        result?.contacts?.map((contact) => (
                            <label key={contact.id} className="flex cursor-pointer items-start gap-2 py-1">
                                <input
                                    className="mt-1 accent-brand"
                                    type="radio"
                                    name="match"
                                    checked={data.contact_id === contact.id}
                                    onChange={() => choose(contact.id)}
                                />
                                <span className="min-w-0 flex-1">
                                    Link to <strong>{contact.name}</strong>
                                    {contact.do_not_contact_at && (
                                        <strong className="text-red-900"> · Do not contact</strong>
                                    )}
                                    <span className="block text-xs break-words text-muted">
                                        {[contact.email, contact.phone].filter(Boolean).join(' · ')}
                                    </span>
                                </span>
                                <a
                                    className="inline-flex items-center gap-1 text-xs text-brand hover:underline"
                                    href={`/contacts/${contact.id}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Contact <ArrowUpRight size={14} />
                                </a>
                            </label>
                        ))}
                    {lead &&
                        result?.contacts?.map((contact) => (
                            <a
                                className="mb-1 block break-words text-sm text-brand hover:underline"
                                href={`/contacts/${contact.id}`}
                                key={contact.id}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                {contact.name} · {contact.email || contact.phone} ↗
                            </a>
                        ))}
                    <label className="flex cursor-pointer items-center gap-2 py-1">
                        <input
                            type="radio"
                            name="match"
                            className="accent-brand"
                            checked={data.separate}
                            onChange={() => choose(null)}
                        />
                        {lead
                            ? 'Update only this lead and keep its current links'
                            : 'Create a separate lead without linking a contact'}
                    </label>
                    {result?.leads?.length > 0 && (
                        <div className="mt-2 space-y-1 border-t border-line pt-2">
                            <p className="text-xs font-semibold text-muted">Existing inquiries</p>
                            {result.leads.map((item) => (
                                <a
                                    key={item.id}
                                    href={`/leads/${item.id}`}
                                    className="flex items-center justify-between gap-2 text-sm text-brand hover:underline"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <span className="min-w-0 break-words">
                                        {item.name} · {item.referrer} · {item.stage} · {item.owner}
                                    </span>
                                    <ArrowUpRight size={14} className="shrink-0" />
                                </a>
                            ))}
                        </div>
                    )}
                </>
            )}
        </section>
    );
}

export default function LeadForm({ lead, full, contact, onClose }) {
    const [sequence, setSequence] = useState(0);
    const [includeIntake, setIncludeIntake] = useState(!lead && !!full);
    return (
        <LeadDialog
            key={sequence}
            lead={lead}
            full={includeIntake}
            setFull={setIncludeIntake}
            contact={sequence ? null : contact}
            saved={sequence > 0}
            onClose={onClose}
            onNew={() => setSequence((n) => n + 1)}
        />
    );
}

function LeadDialog({ lead, full, setFull, contact, saved, onClose, onNew }) {
    const { props, url } = usePage();
    const { staff, brokers, services, auth, generation } = props;
    const [expanded, setExpanded] = useState(!!lead || full);
    const dialog = useRef(null);
    const nameRef = useRef(null);
    const [initial] = useState(() => ({
        generation,
        version: lead?.version,
        request_key: requestKey(),
        record_deal_id: lead && url.startsWith('/deals/') ? lead.deal?.id : null,
        name: lead?.name ?? contact?.name ?? '',
        email: lead?.email ?? contact?.email ?? '',
        phone: lead?.phone ?? contact?.phone ?? '',
        ...(!lead && { intake: emptyIntake(), id_document: null, proof_of_address: null }),
        service_id: lead?.service_id ?? '',
        source: lead?.source ?? '',
        broker_id: lead?.broker_id ?? '',
        owner_id: lead?.owner_id ?? auth.user.id,
        contact_id: contact?.id ?? null,
        separate: false,
        note: lead?.note ?? '',
        next_action: lead?.next_action ?? '',
        next_action_type: 'task',
        assignee_id: auth.user.id,
        due_at: '',
        due_offset: '',
        next_action_date: lead?.next_action_date?.slice(0, 10) ?? '',
        ...(contact?.from_mail ? { from_mail: true } : {}),
        return_to: lead ? new URL(url, window.location.origin).searchParams.get('return_to') : url,
    }));
    const form = useForm(initial);
    const { data, errors, processing, isDirty } = form;
    const matches = useMatches(data.email, data.phone, lead);
    const linked =
        contact?.id === data.contact_id
            ? contact
            : matches.result?.contacts?.find((person) => person.id === data.contact_id);
    const blocked = lead?.outreach?.blocked || !!linked?.do_not_contact_at;
    const stale = errors.version || errors.generation || errors.request_key;
    const referral = !lead && data.source === 'broker';
    const activeBrokers = brokers.filter(active);
    const sizeErrors = full ? uploadErrors(data, props.leadUploadLimits) : {};
    const saveDisabled =
        processing ||
        Object.keys(sizeErrors).length > 0 ||
        (contact?.from_mail && (matches.pending || !!matches.result?.error)) ||
        !!stale ||
        (referral && !activeBrokers.length) ||
        (blocked && data.next_action_type === 'call');

    useEffect(() => {
        const node = dialog.current;
        node.showModal();
        nameRef.current.focus();
        return () => node.close();
    }, []);
    useEffect(() => {
        if (!isDirty || processing) return;
        const warn = (event) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [isDirty, processing]);

    function close() {
        if (!processing && (!isDirty || window.confirm('Discard the unsaved changes to this lead?')))
            onClose();
    }

    function toggleIntake() {
        if (full) {
            const hasPrivateData =
                data.id_document ||
                data.proof_of_address ||
                Object.values(data.intake).some((value) =>
                    typeof value === 'string' ? value : value.username || value.password,
                );
            if (
                hasPrivateData &&
                !window.confirm('Switch to quick create and discard private details, logins and files?')
            )
                return;
            form.reset('intake', 'id_document', 'proof_of_address');
            form.clearErrors(
                'intake',
                'id_document',
                'proof_of_address',
                'attachments',
                ...Object.keys(errors).filter((key) => key.startsWith('intake.')),
            );
        } else {
            setExpanded(true);
        }
        form.clearErrors('email', 'phone');
        setFull(!full);
    }

    function change(event) {
        const { name, value } = event.target;
        if (name.startsWith('intake.')) {
            form.clearErrors(name, 'intake', 'save');
            form.setData(name, value);
            return;
        }
        const reset = {};
        if (name === 'next_action_type') {
            reset.next_action_date = '';
            reset.due_at = '';
            reset.due_offset = '';
            reset.assignee_id = data.owner_id;
        }
        if (name === 'due_at') reset.due_offset = '';
        if (name === 'source') reset.broker_id = '';
        if (name === 'email' || name === 'phone') {
            reset.contact_id = null;
            reset.separate = false;
        }
        form.clearErrors(name, ...Object.keys(reset), 'save');
        form.setData((current) => ({ ...current, ...reset, [name]: value }));
    }

    function submit(event, again = false) {
        event.preventDefault();
        if (saveDisabled) return;
        form.transform(({ intake, id_document, proof_of_address, ...values }) => ({
            ...values,
            ...(full && { intake, id_document, proof_of_address }),
            save_and_new: again,
        }));
        form.submit(lead ? 'patch' : 'post', lead ? `/leads/${lead.id}` : '/leads', {
            preserveScroll: again || !!lead,
            preserveState: true,
            onSuccess: () => (again ? onNew() : onClose(true)),
            onHttpException: (response) => {
                if (full && response.status === 413) {
                    form.setError('attachments', 'The server rejected the upload size. Choose smaller files.');
                    dialog.current?.querySelector('#intake-limits')?.scrollIntoView({ block: 'center' });
                    return false;
                }
            },
            onNetworkError: () => {
                form.setError('save', 'Connection lost. Try saving again when you’re back online.');
                dialog.current?.querySelector('.dialog-body')?.scrollTo(0, 0);
                return false;
            },
            onError: (next) => {
                if (
                    next.note ||
                    next.next_action ||
                    next.next_action_date ||
                    next.assignee_id ||
                    next.due_at ||
                    next.next_action_type
                )
                    setExpanded(true);
                requestAnimationFrame(() => {
                    const field = dialog.current?.querySelector('[aria-invalid=true], [role=alert]');
                    field?.focus({ preventScroll: true });
                    field?.scrollIntoView({ block: 'center' });
                });
            },
        });
    }

    function field(name, label, options = {}) {
        const { items, placeholder, as = 'input', ...attrs } = options;
        const Tag = items ? 'select' : as;
        return (
            <div className="min-w-0">
                <label className="label" htmlFor={'intake-' + name}>
                    {label}
                </label>
                <Tag
                    id={'intake-' + name}
                    name={name}
                    value={name.split('.').reduce((value, key) => value[key], data)}
                    onChange={change}
                    className="field"
                    autoComplete={name.startsWith('intake.') ? 'off' : undefined}
                    aria-invalid={!!errors[name]}
                    aria-describedby={errors[name] ? 'error-' + name : undefined}
                    placeholder={items ? undefined : placeholder}
                    {...attrs}
                >
                    {items ? (
                        <>
                            <option value="">{placeholder}</option>
                            {items.map((item) => (
                                <option key={item.id} value={item.id} disabled={!item.active}>
                                    {item.name}
                                    {item.active ? '' : ' (archived)'}
                                </option>
                            ))}
                        </>
                    ) : undefined}
                </Tag>
                {errors[name] && (
                    <p id={'error-' + name} className="error">
                        {errors[name]}
                    </p>
                )}
            </div>
        );
    }

    const historical = brokers.find((item) => item.id === lead?.broker_id);
    const call = !lead && data.next_action_type === 'call';
    const offsets = errors.due_at?.match(/[+-]\d\d:\d\d/g);
    const title = lead
        ? 'Edit lead'
        : contact
          ? 'New inquiry for ' + contact.name
          : full
            ? 'Create lead'
            : 'Quick create lead';
    const phone = field('phone', lead ? 'Phone' : full ? 'Mobile *' : 'Mobile', {
        type: 'tel',
        maxLength: 40,
        required: full,
        autoComplete: 'off',
        placeholder: '(202) 555-0100',
    });
    const email = field('email', full ? 'Email *' : 'Email', {
        type: 'email',
        maxLength: 254,
        required: full,
        autoComplete: 'off',
        placeholder: 'name@example.test',
    });
    return (
        <dialog
            ref={dialog}
            aria-labelledby="intake-title"
            className="dialog max-w-[calc(100vw-1.5rem)]"
            style={{ width: full || expanded ? '42rem' : '35rem' }}
            onCancel={(event) => {
                event.preventDefault();
                close();
            }}
        >
            <form noValidate onSubmit={submit} className="flex max-h-[90dvh] flex-col">
                <header className="dialog-header">
                    <h2 id="intake-title" className="text-lg font-semibold">
                        {title}
                    </h2>
                    <button
                        type="button"
                        className="icon-btn"
                        onClick={close}
                        disabled={processing}
                        aria-label="Close lead form"
                    >
                        <X size={18} />
                    </button>
                </header>
                <div className="dialog-body min-h-0 overflow-y-auto">
                    {saved && !isDirty && (
                        <p role="status" className="text-sm text-brand">
                            Lead saved. Ready for the next inquiry.
                        </p>
                    )}
                    <FormNotice error={errors.save || errors.outreach} stale={stale} />
                    {field('name', 'Full name *', {
                        ref: nameRef,
                        required: true,
                        autoComplete: 'off',
                        maxLength: 150,
                        placeholder: 'First and last name',
                    })}
                    <div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {lead ? email : phone}
                            {lead ? phone : email}
                        </div>
                        {!full && (
                            <p className="mt-1.5 text-xs text-muted">
                                Enter an email or phone number. Use fictional details only.
                            </p>
                        )}
                    </div>
                    <PossibleMatches form={form} lead={lead} matches={matches} />
                    {!lead && (
                        <button
                            type="button"
                            aria-expanded={full}
                            className="inline-flex items-center gap-1.5 text-left text-sm font-medium text-brand hover:underline"
                            disabled={processing}
                            onClick={toggleIntake}
                        >
                            {full ? <ChevronUp size={16} /> : <ChevronDown size={16} />}
                            {full
                                ? 'Switch to quick create'
                                : 'Full lead form · Add identity details, logins and files'}
                        </button>
                    )}
                    {full && <LeadIntakeFields field={field} form={form} sizeErrors={sizeErrors} />}
                    {lead ? (
                        <div className="grid grid-cols-2 gap-3 rounded-lg bg-canvas p-3 text-sm">
                            <div>
                                <p className="label">Referred by</p>
                                {historical?.name ?? sources[lead.source]}
                                {historical && !historical.active ? ' (archived)' : ''}
                            </div>
                            <div>
                                <p className="label">Owner</p>
                                {staff.find((owner) => owner.id === lead.owner_id)?.name ?? lead.owner?.name}
                            </div>
                        </div>
                    ) : (
                        <>
                            <fieldset>
                                <legend className="label">Lead source *</legend>
                                <div className="flex flex-wrap gap-2">
                                    {Object.entries(sources).map(([value, label]) => (
                                        <label
                                            key={value}
                                            className={`flex min-h-10 flex-auto cursor-pointer items-center justify-center gap-2 rounded-md border px-2 text-sm font-medium focus-within:ring-2 focus-within:ring-brand/50 ${data.source === value ? 'border-brand bg-brand/5 text-brand' : 'border-line'}`}
                                        >
                                            <input
                                                type="radio"
                                                name="source"
                                                className="accent-brand"
                                                value={value}
                                                checked={data.source === value}
                                                onChange={change}
                                            />
                                            {label}
                                        </label>
                                    ))}
                                </div>
                                {errors.source && (
                                    <p className="error" role="alert">
                                        {errors.source}
                                    </p>
                                )}
                            </fieldset>
                            <div
                                className={
                                    referral && activeBrokers.length ? 'grid gap-3 sm:grid-cols-2' : ''
                                }
                            >
                                {referral &&
                                    activeBrokers.length > 0 &&
                                    field('broker_id', 'Referred by *', {
                                        items: activeBrokers,
                                        placeholder: 'Choose a broker',
                                    })}
                                {field('owner_id', 'Owner *', {
                                    items: staff.filter(active),
                                    placeholder: 'Choose an owner',
                                })}
                            </div>
                        </>
                    )}
                    {!lead?.converted_at && <DirectoryNotice referral={referral} />}
                    {(lead?.service_id || services.some(active)) &&
                        field('service_id', 'Service interest', {
                            disabled: !!lead?.converted_at,
                            items: services.filter((item) => active(item) || item.id === lead?.service_id),
                            placeholder: 'No service selected',
                        })}
                    {!lead && !contact?.from_mail && (
                        <button
                            type="button"
                            aria-expanded={expanded}
                            className="inline-flex items-center gap-1.5 text-sm font-medium text-brand hover:underline"
                            onClick={() => setExpanded(!expanded)}
                        >
                            {expanded ? <ChevronUp size={16} /> : <ChevronDown size={16} />}
                            {expanded ? 'Hide note and next action' : 'Add a note or next action'}
                        </button>
                    )}
                    {expanded && (
                        <div className="space-y-4">
                            {field('note', 'Note', {
                                as: 'textarea',
                                rows: 3,
                                maxLength: 4000,
                                placeholder: 'What did the customer ask about?',
                            })}
                            {lead?.next_task?.sales_follow_up && blocked ? (
                                <p className="muted">
                                    Resume follow-up on the deal before changing this reminder.
                                </p>
                            ) : lead?.next_task?.kind === 'call' ? (
                                <p className="muted">Manage the scheduled call in Open Activities.</p>
                            ) : lead?.parked_at ? (
                                <p className="muted">
                                    The next action is paused until this lead is restored.
                                </p>
                            ) : (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {blocked && (
                                        <p className="text-[13px] text-amber-900 sm:col-span-2">
                                            Outbound contact is paused. Only internal tasks can be scheduled.
                                        </p>
                                    )}
                                    {!lead && (
                                        <fieldset className="flex flex-wrap gap-4 sm:col-span-2">
                                            <legend className="label">Activity type</legend>
                                            {['task', 'call'].map((kind) => (
                                                <label key={kind} className="flex items-center gap-2">
                                                    <input
                                                        className="accent-brand"
                                                        name="next_action_type"
                                                        type="radio"
                                                        value={kind}
                                                        checked={data.next_action_type === kind}
                                                        disabled={blocked && kind === 'call'}
                                                        onChange={change}
                                                    />
                                                    {kind === 'call' ? 'Call' : 'Task'}
                                                </label>
                                            ))}
                                        </fieldset>
                                    )}
                                    {call && (
                                        <p className="text-xs text-muted sm:col-span-2">
                                            Calls → Follow-ups · {props.timezone.replaceAll('_', ' ')}. A
                                            current phone number is required.
                                        </p>
                                    )}
                                    {field('next_action', 'Next action', {
                                        maxLength: 200,
                                        placeholder: call ? 'Confirm details by phone' : 'Review inquiry',
                                    })}
                                    {call ? (
                                        <>
                                            {field('assignee_id', 'Assignee', {
                                                items: staff.filter(active),
                                                placeholder: 'Choose assignee',
                                            })}
                                            {field('due_at', 'Due date and time', { type: 'datetime-local' })}
                                            {offsets &&
                                                field('due_offset', 'UTC offset', {
                                                    items: offsets.map((id) => ({
                                                        id,
                                                        active: true,
                                                        name: 'UTC' + id,
                                                    })),
                                                    placeholder: 'Choose offset',
                                                })}
                                        </>
                                    ) : (
                                        <>
                                            {field('next_action_date', 'Due date', { type: 'date' })}
                                            <p className="text-xs text-muted sm:col-span-2">
                                                My tasks · New tasks are due at 5 PM on the selected day, or
                                                today if left blank. After 5 PM, today's tasks are due in one
                                                hour.
                                            </p>
                                        </>
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                    <p className="text-xs text-muted">
                        Entered by{' '}
                        <strong className="font-medium text-ink">
                            {lead
                                ? (lead.creator?.name ??
                                  staff.find((person) => person.id === lead.creator_id)?.name)
                                : auth.user.name}
                        </strong>
                    </p>
                </div>
                <footer className="dialog-footer flex-wrap">
                    <button type="button" className="btn btn-ghost" onClick={close} disabled={processing}>
                        Cancel
                    </button>
                    {!lead && !contact?.from_mail && (
                        <button
                            type="button"
                            onClick={(event) => submit(event, true)}
                            className="btn"
                            disabled={saveDisabled}
                        >
                            Save and new
                        </button>
                    )}
                    <button type="submit" className="btn btn-primary" disabled={saveDisabled}>
                        {processing ? (
                            <LoaderCircle size={15} className="animate-spin" />
                        ) : (
                            <Check size={15} />
                        )}
                        {lead ? 'Save changes' : 'Save'}
                    </button>
                </footer>
            </form>
        </dialog>
    );
}

function FormNotice({ error, stale }) {
    if (!error && !stale) return null;
    return (
        <div role="alert" tabIndex={-1} className="rounded-md bg-red-50 p-3 text-sm text-red-800">
            {stale || error}
            {stale && (
                <button
                    type="button"
                    onClick={() => window.location.reload()}
                    className="ml-2 font-semibold underline"
                >
                    Reload
                </button>
            )}
        </div>
    );
}
