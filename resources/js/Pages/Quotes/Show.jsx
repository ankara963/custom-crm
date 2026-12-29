import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Check, LockKeyhole, Pencil } from 'lucide-react';
import { useState } from 'react';
import { Back, Dialog, FormErrors, pretty } from '@/Components/Common';
import { BillingActions } from '@/Components/BillingActions';
import { requestKey } from '@/Components/LeadForm';
import { PreviewLink, QuoteBadge, quoteLabels } from '@/Components/QuoteVersions';
import Schedule, { stored } from './Schedule';

const channels = { phone: 'Phone', in_person: 'In person', email: 'Email', other: 'Other' };

function Give({ quote, onClose }) {
    const { generation, now, timezone } = usePage().props;
    const [reviewed] = useState(quote);
    const form = useForm({
        generation,
        request_key: requestKey(),
        deal_version: quote.deal.version,
        revision: quote.revision,
        current_quote_id: quote.deal.current_quote_id,
        channel: '',
        occurred_at: now,
        offset: '',
    });
    const { errors, processing, data } = form;
    const stale =
        errors.revision || errors.current_quote_id || errors.request_key || errors.generation || errors.stage;
    const offsets = errors.occurred_at?.match(/[+-]\d\d:\d\d/g) ?? [];
    function close() {
        if (!processing && (!form.isDirty || stale || confirm('Discard the quote record details?')))
            onClose();
    }
    function submit(e) {
        e.preventDefault();
        if (stale || processing) return;
        form.post('/quotes/' + quote.id + '/give', {
            onError: () =>
                requestAnimationFrame(() =>
                    document.querySelector('dialog [aria-invalid=true], dialog [data-reload]')?.focus(),
                ),
        });
    }
    return (
        <Dialog title="Mark quote given" onClose={close}>
            <form onSubmit={submit}>
                <div className="dialog-body">
                    <div>
                        <p className="mb-2 font-medium wrap-anywhere">
                            Version {reviewed.version} · {reviewed.deal.service.name}
                        </p>
                        <Schedule terms={stored(reviewed)} customer={reviewed.deal.contact} />
                    </div>
                    {stale && (
                        <div className="rounded-lg border border-amber-500 p-3">
                            <h3 className="mb-2 font-semibold">
                                Latest saved terms · {quoteLabels[quote.display_state]}
                            </h3>
                            <Schedule terms={stored(quote)} previous={reviewed} />
                        </div>
                    )}
                    <div className="grid gap-3 sm:grid-cols-[.8fr_1fr]">
                        <label>
                            <span className="label">Channel</span>
                            <select
                                data-focus
                                className="field"
                                value={data.channel}
                                required
                                aria-label="Channel"
                                aria-invalid={!!errors.channel}
                                aria-describedby={errors.channel ? 'channel-error' : undefined}
                                onChange={(event) => form.setData('channel', event.target.value)}
                            >
                                <option value="">Choose channel</option>
                                {Object.entries(channels).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            {errors.channel && (
                                <span className="error" id="channel-error">
                                    {errors.channel}
                                </span>
                            )}
                        </label>
                        <label>
                            <span className="label">Given at · {timezone}</span>
                            <input
                                className="field"
                                type="datetime-local"
                                required
                                value={data.occurred_at}
                                max={now}
                                aria-invalid={!!errors.occurred_at}
                                aria-describedby={errors.occurred_at ? 'given-at-error' : undefined}
                                onChange={(event) =>
                                    form.setData({ ...data, occurred_at: event.target.value, offset: '' })
                                }
                            />
                            {errors.occurred_at && (
                                <span className="error" id="given-at-error">
                                    {errors.occurred_at}
                                </span>
                            )}
                        </label>
                    </div>
                    {offsets.length > 0 && (
                        <label>
                            <span className="label">UTC offset</span>
                            <select
                                className="field"
                                value={data.offset}
                                required
                                onChange={(event) => form.setData('offset', event.target.value)}
                            >
                                <option value="">Choose offset</option>
                                {offsets.map((offset) => (
                                    <option key={offset}>{offset}</option>
                                ))}
                            </select>
                        </label>
                    )}
                    <p className="rounded-lg bg-canvas p-3 text-[13px] leading-5 text-muted">
                        Record a quote you already gave the customer. This locks the terms and{' '}
                        {reviewed.deal.current_quote_id
                            ? 'replaces the current quoted amount.'
                            : 'moves the deal to Pending.'}{' '}
                        No message or payment will be sent.
                    </p>
                    <FormErrors
                        errors={Object.fromEntries(
                            Object.entries(errors).filter(
                                ([key]) => !['channel', 'occurred_at'].includes(key),
                            ),
                        )}
                    />
                    {stale && (
                        <button className="btn" type="button" data-reload onClick={() => location.reload()}>
                            Reload latest version
                        </button>
                    )}
                </div>
                <div className="dialog-footer">
                    <button type="button" className="btn" disabled={processing} onClick={close}>
                        Cancel
                    </button>
                    <button className="btn btn-primary" disabled={processing || !!stale}>
                        {processing ? 'Recording…' : 'Record quote given'}
                    </button>
                </div>
            </form>
        </Dialog>
    );
}

export default function Show({ quote, previous, billing }) {
    const [giving, setGiving] = useState(false);
    const { timezone } = usePage().props;
    const { deal } = quote;
    const restricted = billing?.do_not_contact || deal.contact.do_not_contact_at;
    const paused = ['declined', 'postponed'].includes(deal.follow_up_status);
    const editable = !restricted && !paused && ['draft', 'given'].includes(quote.display_state);
    const draft = quote.status === 'draft';
    const current = deal.current_quote_id === quote.id;

    return (
        <>
            <Head title={'Quote · Version ' + quote.version} />
            <Back fallback={'/deals/' + deal.id} />
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <h1 className="page-title">Quote · Version {quote.version}</h1>
                <QuoteBadge quote={quote} />
                <div className="ml-auto flex flex-wrap items-center gap-3">
                    <PreviewLink quote={quote} />
                    {current && billing && !paused && !quote.declined_at && (
                        <BillingActions billing={billing} />
                    )}
                    {editable && (draft || current) && (
                        <Link href={'/deals/' + deal.id + '/quote'} className="btn">
                            <Pencil size={14} />
                            {draft ? 'Edit draft' : 'Revise'}
                        </Link>
                    )}
                    {editable && draft && (
                        <button className="btn btn-primary" onClick={() => setGiving(true)}>
                            <Check size={15} />
                            Mark quote given
                        </button>
                    )}
                </div>
            </div>
            {(restricted || paused || quote.declined_at) && (
                <p className="mb-4 rounded-lg bg-amber-50 p-3 text-[13px] text-amber-950">
                    {restricted
                        ? 'Do not contact this customer. Outbound contact is blocked across their records.'
                        : quote.declined_at
                          ? 'The customer declined this version. It cannot be accepted.'
                          : 'Follow-up is paused for this deal.'}{' '}
                    <Link className="font-medium underline" href={'/deals/' + deal.id}>
                        Review deal
                    </Link>
                </p>
            )}
            <div className="grid items-start gap-5 lg:grid-cols-[1.4fr_1fr]">
                <section className="panel min-w-0 p-5">
                    <h2 className="mb-2 text-lg font-semibold wrap-anywhere">{deal.service.name}</h2>
                    <Schedule terms={stored(quote)} customer={deal.contact} previous={previous} />
                </section>
                <aside className="panel min-w-0 divide-y">
                    <div className="space-y-2 p-5">
                        <h2 className="font-semibold">Deal</h2>
                        <Link
                            className="block font-medium wrap-anywhere text-brand hover:underline"
                            href={'/deals/' + deal.id}
                        >
                            {deal.name}
                            {deal.lead.stage === 'Closed' && (
                                <span className="block text-[13px]">View handoff ↗</span>
                            )}
                        </Link>
                        <p className="text-muted">{deal.lead.stage}</p>
                        <p className="text-[13px]">
                            Created by {quote.creator.name} · {pretty(quote.created_at, timezone, true)}
                        </p>
                        {draft ? (
                            <p className="text-[13px] text-muted">
                                {editable
                                    ? 'The quoted value stays unchanged until this version is marked given.'
                                    : 'This draft is read-only. Its terms were never given to the customer.'}
                            </p>
                        ) : (
                            <p className="text-[13px]">
                                Given by {quote.giver?.name} · {channels[quote.channel]} ·{' '}
                                {pretty(quote.given_at, timezone, true)}
                            </p>
                        )}
                        {previous && (
                            <Link
                                href={'/quotes/' + previous.id}
                                className="inline-block text-[13px] font-medium text-brand hover:underline"
                            >
                                View version {previous.version}
                            </Link>
                        )}
                        {!current && deal.current_quote_id && !editable && (
                            <Link
                                href={'/quotes/' + deal.current_quote_id}
                                className="block text-[13px] font-medium text-brand hover:underline"
                            >
                                View current quote
                            </Link>
                        )}
                    </div>
                    {quote.private_notes && (
                        <div className="p-5">
                            <h2 className="mb-2 flex items-center gap-2 font-semibold">
                                <LockKeyhole size={14} />
                                Private notes
                            </h2>
                            <p className="whitespace-pre-wrap wrap-anywhere text-muted">
                                {quote.private_notes}
                            </p>
                        </div>
                    )}
                </aside>
            </div>
            {giving && <Give quote={quote} onClose={() => setGiving(false)} />}
        </>
    );
}
