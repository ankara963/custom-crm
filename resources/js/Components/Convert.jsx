import { requestKey } from '@/Components/LeadForm';
import { useForm, usePage } from '@inertiajs/react';
import { ArrowUpRight, Check, BriefcaseBusiness } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Dialog, FormErrors, pretty } from '@/Components/Common';
import DirectoryNotice from '@/Components/DirectoryNotice';

export default function Convert({ lead, onClose }) {
    const [preview, setPreview] = useState(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    useEffect(() => {
        const controller = new AbortController();
        setError('');
        fetch('/leads/' + lead.id + '/conversion', {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then(async (response) => {
                const data = await response.json();
                if (!response.ok) throw new Error(data.errors?.version ?? '');
                if (!controller.signal.aborted) setPreview(data);
            })
            .catch((error) => {
                if (!controller.signal.aborted)
                    setError(
                        error.message?.startsWith('This lead')
                            ? error.message
                            : 'Could not load conversion details. Please try again.',
                    );
            });
        return () => controller.abort();
    }, [lead.id, attempt]);

    if (preview) return <ConversionForm {...preview} onClose={onClose} />;
    return (
        <Dialog title="Convert lead" onClose={onClose}>
            <div className="dialog-body">
                {error ? (
                    <>
                        <p className="error" role="alert">
                            {error}
                        </p>
                        <button className="btn" onClick={() => setAttempt((n) => n + 1)}>
                            Retry
                        </button>
                        <button className="btn btn-ghost" onClick={() => location.reload()}>
                            Reload lead
                        </button>
                    </>
                ) : (
                    <p role="status">Loading contact matches…</p>
                )}
            </div>
        </Dialog>
    );
}

function phoneDigits(value) {
    return (value ?? '').replace(/\D/g, '').replace(/^1(?=\d{10}$)/, '');
}

function ConversionForm({ lead, contacts, review, tasks, recent, onClose }) {
    const { services, brokers, generation, timezone } = usePage().props;
    const candidates = services.filter((item) => item.active);
    const suggested = (service, person = lead) =>
        service ? (person.name + ' · ' + service.name).slice(0, 200) : '';
    const linked = contacts.find((item) => item.id === lead.contact_id);
    const initial = candidates.find((item) => item.id === lead.service?.id);
    const root = useRef(null);
    const form = useForm({
        generation,
        request_key: requestKey(),
        version: lead.version,
        review,
        choice: linked ? 'reuse' : '',
        contact_id: linked?.id ?? '',
        service_id: initial?.id ?? '',
        name: suggested(initial, linked),
        company: '',
    });
    const { data, errors, processing } = form;
    const match = contacts.find((item) => item.id === data.contact_id);
    const service = candidates.find((item) => item.id === Number(data.service_id));
    const stale = errors.generation || errors.version || errors.request_key;
    function choose(contact = null) {
        form.clearErrors('choice', 'contact_id');
        form.setData((values) => ({
            ...values,
            choice: contact ? 'reuse' : 'new',
            contact_id: contact?.id ?? '',
            name:
                values.name === suggested(service, match) ? suggested(service, contact ?? lead) : values.name,
        }));
    }
    function close() {
        if (!processing && (!form.isDirty || window.confirm('Discard these conversion details?'))) onClose();
    }
    function submit(event) {
        event.preventDefault();
        if (processing || stale || !data.choice || !service) return;
        form.transform((fields) => ({
            ...fields,
            company: fields.choice === 'reuse' ? null : fields.company,
        }));
        form.post('/leads/' + lead.id + '/convert', {
            preserveScroll: 'errors',
            onSuccess: onClose,
            onNetworkError: () => {
                form.setError('save', 'Connection lost. Retry to check the result.');
                return false;
            },
            onError: () =>
                requestAnimationFrame(() =>
                    root.current?.querySelector('[aria-invalid=true], #conversion-errors')?.focus(),
                ),
        });
    }

    return (
        <Dialog title="Convert lead" onClose={close}>
            <form ref={root} onSubmit={submit}>
                <div className="dialog-body">
                    <div className="rounded-lg bg-canvas p-3">
                        <p className="font-semibold wrap-anywhere">{lead.name}</p>
                        <p className="text-[13px] text-muted wrap-anywhere">
                            Original inquiry · {[lead.email, lead.phone].filter(Boolean).join(' · ')}
                        </p>
                        <dl className="mt-2 grid grid-cols-2 gap-x-2 gap-y-2 text-[13px]">
                            <div>
                                <dt className="text-muted">Lead source</dt>
                                <dd>
                                    {lead.source === 'broker'
                                        ? 'Broker referral'
                                        : lead.source === 'direct'
                                          ? 'Direct'
                                          : 'Unknown'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted">Referred by</dt>
                                <dd className="wrap-anywhere">
                                    {lead.broker?.name ?? '—'}
                                    {brokers.some((item) => item.id === lead.broker?.id && !item.active)
                                        ? ' (archived)'
                                        : ''}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted">Owner</dt>
                                <dd>{lead.owner.name}</dd>
                            </div>
                            <div>
                                <dt className="text-muted">Entered by</dt>
                                <dd>{lead.creator.name}</dd>
                            </div>
                        </dl>
                        <details className="mt-2 border-t pt-2 text-xs text-muted wrap-anywhere">
                            <summary>
                                {lead.open_tasks_count} open activities · {lead.interactions_count} logged
                                interactions
                            </summary>
                            {!tasks.length && !recent.length && (
                                <p className="mt-2">No activity to carry over yet.</p>
                            )}
                            {tasks.map((task) => (
                                <p key={task.id} className="mt-2">
                                    {task.subject} · {task.assignee.name} ·{' '}
                                    {pretty(task.due_at, timezone, true)}
                                </p>
                            ))}
                            {recent.length > 0 && <p className="mt-2 font-medium">Recent interactions</p>}
                            {recent.map((item) => (
                                <p className="mt-1" key={item.id}>
                                    {item.subject || item.outcome || item.kind} ·{' '}
                                    {pretty(item.occurred_at, timezone, true)}
                                </p>
                            ))}
                        </details>
                    </div>
                    <fieldset>
                        <legend className="label">Contact for this deal</legend>
                        {contacts.map((item, i) => (
                            <div
                                key={item.id}
                                className="mb-2 flex items-start gap-1 rounded-lg border p-2.5 has-checked:border-brand has-checked:bg-brand-wash"
                            >
                                <label className="flex min-w-0 flex-1 cursor-pointer items-start gap-2">
                                    <input
                                        name="contact"
                                        data-focus={i === 0 ? true : undefined}
                                        type="radio"
                                        className="mt-1 accent-brand"
                                        checked={item.id === data.contact_id}
                                        disabled={!!linked?.do_not_contact_at && item.id !== linked.id}
                                        onChange={() => choose(item)}
                                    />
                                    <span className="min-w-0 flex-1 wrap-anywhere">
                                        <strong>Reuse {item.name}</strong>
                                        {item.do_not_contact_at && (
                                            <strong className="ml-2 text-xs text-red-800">
                                                Do not contact
                                            </strong>
                                        )}
                                        {item.id === lead.contact_id && (
                                            <span className="ml-2 text-xs text-brand">Linked</span>
                                        )}
                                        <span className="mt-1 block text-xs text-muted">{item.company}</span>
                                        <span className="mt-1 grid grid-cols-2 gap-1 text-xs">
                                            <span>
                                                {item.email ?? 'No email'}
                                                {item.email?.toLowerCase() !== lead.email?.toLowerCase() && (
                                                    <span className="block text-amber-900">
                                                        Different email
                                                    </span>
                                                )}
                                            </span>
                                            <span>
                                                {item.phone ?? 'No phone'}
                                                {phoneDigits(item.phone) !== phoneDigits(lead.phone) && (
                                                    <span className="block text-amber-900">
                                                        Different phone
                                                    </span>
                                                )}
                                            </span>
                                        </span>
                                    </span>
                                </label>
                                <a
                                    href={'/contacts/' + item.id}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1 text-xs text-brand underline"
                                >
                                    View work
                                    <ArrowUpRight size={13} />
                                </a>
                            </div>
                        ))}
                        <label className="flex cursor-pointer items-start gap-2 rounded-lg border p-2.5 has-checked:border-brand has-checked:bg-brand-wash">
                            <input
                                name="contact"
                                data-focus={!contacts.length ? true : undefined}
                                type="radio"
                                className="mt-1 accent-brand"
                                disabled={!!linked?.do_not_contact_at}
                                checked={data.choice === 'new'}
                                onChange={() => choose()}
                            />
                            <span>
                                <strong>Create a new contact</strong>
                                <span className="mt-0.5 block text-xs text-muted">
                                    {linked?.do_not_contact_at
                                        ? 'Keep this inquiry linked to preserve the customer’s contact preference.'
                                        : 'Use the name, email and phone from this inquiry.'}
                                </span>
                            </span>
                        </label>
                        {match && (
                            <p className="mt-2 text-xs text-muted">
                                Existing details stay unchanged. Verify any differences in the contact
                                profile.
                            </p>
                        )}
                    </fieldset>
                    {data.choice === 'new' && (
                        <label className="block">
                            <span className="label">Company (optional)</span>
                            <input
                                className="field"
                                maxLength={150}
                                value={data.company}
                                onChange={(e) => form.setData('company', e.target.value)}
                            />
                        </label>
                    )}
                    {lead.service && !initial && (
                        <p className="text-[13px] text-muted wrap-anywhere">
                            Original interest · {lead.service.name} (archived)
                        </p>
                    )}
                    {!candidates.length ? (
                        <DirectoryNotice conversion />
                    ) : (
                        <label className="block">
                            <span className="label">Service</span>
                            <select
                                className="field"
                                value={data.service_id}
                                required
                                aria-invalid={!!errors.service_id}
                                aria-describedby={errors.service_id ? 'conversion-errors' : undefined}
                                onChange={(e) => {
                                    const value = e.target.value;
                                    const next = candidates.find((item) => item.id === Number(value));
                                    form.setData((prev) => ({
                                        ...prev,
                                        service_id: value,
                                        name:
                                            !prev.name || prev.name === suggested(service, match)
                                                ? suggested(next, match)
                                                : prev.name,
                                    }));
                                }}
                            >
                                <option value="">Select a service</option>
                                {candidates.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <label className="block">
                        <span className="label">Deal name</span>
                        <input
                            className="field"
                            maxLength={200}
                            value={data.name}
                            required
                            aria-invalid={!!errors.name}
                            aria-describedby={errors.name ? 'conversion-errors' : undefined}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                    </label>
                    {service && data.choice && (
                        <p className="flex gap-2 text-[13px] text-brand">
                            <BriefcaseBusiness size={16} className="mt-0.5 shrink-0" />
                            <span className="wrap-anywhere">
                                {match ? 'Reuse ' + match.name : 'Create ' + lead.name} and create one{' '}
                                {service.name} deal for {lead.owner.name}.{' '}
                                {lead.broker
                                    ? 'Referred by ' + lead.broker.name
                                    : lead.source === 'direct'
                                      ? 'Direct inquiry'
                                      : 'Source unknown'}
                                . Activities stay linked. The stage remains New lead.
                            </span>
                        </p>
                    )}
                    {Object.keys(errors).length > 0 && (
                        <div id="conversion-errors" tabIndex={-1}>
                            <FormErrors errors={errors} />
                        </div>
                    )}
                </div>
                <footer className="dialog-footer">
                    <button type="button" className="btn btn-ghost" onClick={close} disabled={processing}>
                        Cancel
                    </button>
                    <button
                        className="btn btn-primary"
                        type="submit"
                        disabled={!data.choice || !service || !data.name.trim() || processing || !!stale}
                    >
                        <Check size={16} />
                        Convert lead
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}
