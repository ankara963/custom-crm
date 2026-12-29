import { Link, useForm, usePage } from '@inertiajs/react';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import { Banknote, CheckCheck, FileSignature, ArrowUpRight } from 'lucide-react';
import { Dialog, pretty } from './Common';
import { requestKey } from './LeadForm';
import { money } from './QuoteVersions';
import { cents, dateAfter, rowName } from '@/Pages/Quotes/terms';

const Context = createContext(null);
export const useBilling = () => useContext(Context);
const actions = {
    signature: ['Record signed agreement', FileSignature],
    receipts: ['Record payment', Banknote],
    complete: ['Complete work', CheckCheck],
};
const storageKey = 'leviosa.pendingBilling';

function initial(billing, kind, { generation, now, today, auth }) {
    const base = { quote_id: billing.quote.id, request_key: requestKey(), generation };
    if (kind === 'complete') {
        // Receipts settle the oldest dues first. A past-due row can precede another unpaid installment.
        const oldest = billing.invoice?.next_due?.due_date;
        const upcoming = billing.quote.rows.find(
            (row) => oldest && row.due_date >= oldest && row.due_date + 'T10:00' > now,
        );
        return {
            ...base,
            note: '',
            confirmed: false,
            callback: false,
            assignee_id: auth.user.id,
            due_at: (upcoming?.due_date ?? dateAfter(today, 1)) + 'T10:00',
        };
    }
    return {
        ...base,
        reference: '',
        ...(kind === 'signature' ? { occurred_at: now } : { amount: '', received_on: today }),
    };
}

// Keep only an unacknowledged submission. A lost response must retry the same command.
function recover({ auth, generation }) {
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        if (
            saved?.user === auth.user.id &&
            saved.data?.generation === generation &&
            Object.hasOwn(actions, saved.kind)
        ) {
            return { ...saved, recovering: true };
        }
    } catch {
        /* A damaged browser entry cannot be replayed. */
    }
    sessionStorage.removeItem(storageKey);
    return null;
}

export function BillingProvider({ children }) {
    const { props } = usePage();
    const [command, setCommand] = useState(() => recover(props));
    const trigger = useRef();
    function open(billing, kind, from = document.activeElement) {
        if (!billing || billing.blocked || !billing.quote) return;
        trigger.current = from;
        setCommand({ billing, kind, user: props.auth.user.id, data: initial(billing, kind, props) });
    }
    function close() {
        sessionStorage.removeItem(storageKey);
        setCommand(null);
        requestAnimationFrame(
            () => trigger.current?.isConnected && trigger.current.focus({ preventScroll: true }),
        );
    }
    return (
        <Context.Provider value={open}>
            {children}
            {command && <BillingDialog command={command} close={close} />}
        </Context.Provider>
    );
}

export function BillingActions({ billing, link = true }) {
    const open = useBilling();
    if (!billing || billing.blocked) return null;
    const { invoice, stage, signed } = billing;
    const kinds = [];
    if (!signed) kinds.push('signature');
    if (!invoice || (invoice.balance_cents > 0 && !invoice.allocation_review)) kinds.push('receipts');
    if (stage === 'Closed') kinds.push('complete');
    return (
        <>
            {invoice && link && (
                <Link className="btn" href={'/invoices/' + invoice.id}>
                    View invoice <ArrowUpRight size={15} />
                </Link>
            )}
            {kinds.map((key) => {
                const [title, Icon] = actions[key];
                return (
                    <button
                        type="button"
                        className={'btn ' + (key === 'receipts' ? 'btn-primary' : '')}
                        key={key}
                        onClick={() => open(billing, key)}
                    >
                        <Icon size={15} />
                        {title}
                    </button>
                );
            })}
        </>
    );
}

export function PaymentStatus({ status }) {
    const tone = {
        'Part paid': 'bg-amber-50 text-amber-900',
        Paid: 'bg-emerald-50 text-emerald-800',
        Unpaid: 'bg-stone-100 text-ink',
    };
    return <span className={'pill whitespace-nowrap ' + tone[status]}>{status}</span>;
}

export function AllocationWarning({ invoice }) {
    if (!invoice.allocation_review) return null;
    return (
        <p role="alert" className="rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-950">
            The schedule uses receipt dates. Earlier payment splits differ. Ask an admin to review them before
            collecting or recording another payment.
        </p>
    );
}

export function InvoiceStrip({ invoice, billing }) {
    const {
        url,
        props: { timezone },
    } = usePage();
    return (
        <section className="panel">
            <div className="flex flex-wrap items-center gap-3 p-5">
                <div className="min-w-0 flex-1 basis-48">
                    <Link
                        href={'/invoices/' + invoice.id + '?return_to=' + encodeURIComponent(url)}
                        className="inline-flex items-center gap-1 font-semibold text-brand hover:underline"
                    >
                        Invoice {invoice.number} <ArrowUpRight size={15} />
                    </Link>
                    <p className="mt-1 text-[13px] wrap-anywhere text-muted">
                        {invoice.service_name} · {pretty(invoice.issued_on, timezone)}
                    </p>
                </div>
                <PaymentStatus status={invoice.status} />
                <dl className="grid w-full grid-cols-3 gap-3 tabular-nums sm:w-auto sm:gap-6">
                    {[
                        ['Paid', invoice.paid_cents],
                        ['Balance', invoice.balance_cents],
                        ['Overdue', invoice.overdue_cents],
                    ].map(([label, amount]) => (
                        <div key={label}>
                            <dt className="text-xs text-muted">{label}</dt>
                            <dd
                                className={
                                    'mt-1 font-semibold wrap-anywhere ' +
                                    (amount && label === 'Overdue' ? 'text-red-800' : '')
                                }
                            >
                                {money(amount)}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>
            <AllocationWarning invoice={invoice} />
            {billing && (
                <div className="flex flex-wrap gap-x-5 gap-y-1 border-t px-5 py-3 text-[13px] text-muted">
                    <span>Closed {pretty(billing.closed_at, timezone, true)}</span>
                    <span>{billing.signed ? 'Agreement recorded' : 'Awaiting signature'}</span>
                    {billing.completed_at && (
                        <span>Completed {pretty(billing.completed_at, timezone, true)}</span>
                    )}
                    {billing.completion_note && (
                        <span className="w-full whitespace-pre-wrap wrap-anywhere">
                            Completion note · {billing.completion_note}
                        </span>
                    )}
                </div>
            )}
        </section>
    );
}

function ReviewTerms({ billing }) {
    const { timezone } = usePage().props;
    const { quote } = billing;
    return (
        <div className="min-w-0 space-y-1 rounded-lg border bg-canvas p-3 text-[13px] wrap-anywhere">
            <h3 className="font-semibold">{billing.customer}</h3>
            <p className="text-muted">{billing.service}</p>
            {quote && (
                <>
                    <p className="flex flex-wrap justify-between gap-1 font-semibold">
                        <span>Quote · Version {quote.version}</span>
                        {money(quote.amount_cents)}
                    </p>
                    <ol className="mt-2 max-h-36 divide-y overflow-y-auto border-t tabular-nums">
                        {quote.rows.map((row, index) => (
                            <li
                                key={row.position}
                                className="flex flex-wrap items-center justify-between gap-1 py-1.5"
                            >
                                <span>
                                    {rowName(row, index, quote.rows)} · {pretty(row.due_date, timezone)}
                                </span>
                                {money(row.amount_cents)}
                            </li>
                        ))}
                    </ol>
                </>
            )}
        </div>
    );
}

function BillingDialog({ command, close }) {
    const { billing, kind, data, recovering } = command;
    const {
        props: { today, now, staff, timezone },
    } = usePage();
    const [latest, setLatest] = useState(null);
    const [waiting, setWaiting] = useState(!!recovering);
    const complete = kind === 'complete';
    const receipt = kind === 'receipts';
    const title = actions[kind][0];
    const form = useForm(data);
    const { processing } = form;
    const { invoice, quote } = billing;
    const balance = invoice?.balance_cents ?? quote.amount_cents;
    const overpayment = receipt && !waiting && cents(form.data.amount.trim()) > balance;
    const errors = overpayment
        ? { ...form.errors, amount: 'The maximum payment is ' + money(balance) + '.' }
        : form.errors;
    const node = useRef(null);
    const [focusError, setFocusError] = useState(false);
    // Wait for React to render the field errors and re-enable the form before moving focus.
    useEffect(() => {
        if (!focusError || processing || waiting) return;
        const target = node.current?.querySelector('[aria-invalid=true]:enabled, [role=alert]');
        if (target) {
            target.focus();
            setFocusError(false);
        }
    }, [focusError, processing, waiting, errors]);
    const stale =
        errors.generation ||
        errors.quote_id ||
        errors.current_quote_id ||
        errors.request_key ||
        errors.stage ||
        errors.outreach;
    const cancel = () => {
        if (processing) return;
        if (waiting && !window.confirm('Stop recovery? Check the invoice before recording another payment.'))
            return;
        close();
    };
    const change = (key, value) => {
        const offset = key === 'due_at' ? 'due_offset' : key === 'occurred_at' ? 'offset' : null;
        form.setData((prev) => ({ ...prev, [key]: value, ...(offset ? { [offset]: '' } : {}) }));
        form.clearErrors(key, 'save');
    };
    function submit(e) {
        e.preventDefault();
        if (processing || stale || overpayment) return;
        const payload = { ...form.data };
        if (complete && !payload.callback) {
            delete payload.due_at;
            delete payload.due_offset;
            delete payload.assignee_id;
        }
        sessionStorage.setItem(storageKey, JSON.stringify({ ...command, data: payload }));
        form.transform(() => payload);
        form.post('/deals/' + billing.id + '/' + kind, {
            preserveScroll: true,
            onSuccess: close,
            onError: (messages) => {
                sessionStorage.removeItem(storageKey);
                setWaiting(false);
                if (messages.quote_id || messages.current_quote_id) {
                    fetch('/deals/' + billing.id + '/billing', {
                        headers: { Accept: 'application/json' },
                        cache: 'no-store',
                    })
                        .then((response) => (response.ok ? response.json() : null))
                        .then(setLatest)
                        .catch(() => setLatest(null));
                }
                setFocusError(true);
            },
            onNetworkError: () => {
                setWaiting(true);
                return false;
            },
        });
    }
    function field(key, label, props = {}) {
        const Tag = key === 'note' ? 'textarea' : key === 'assignee_id' ? 'select' : 'input';
        const offset = key === 'due_at' ? 'due_offset' : 'offset';
        const choices = errors[key]?.match(/[+-]\d\d:\d\d/g);
        return (
            <div>
                <label className="label" htmlFor={'billing-' + key}>
                    {label}
                </label>
                <Tag
                    className="field"
                    id={'billing-' + key}
                    name={key}
                    value={form.data[key] ?? ''}
                    onChange={(event) => change(key, event.target.value)}
                    aria-invalid={!!errors[key]}
                    aria-describedby={errors[key] ? key + '-error' : undefined}
                    {...props}
                >
                    {Tag === 'select'
                        ? staff
                              .filter((member) => member.active)
                              .map((member) => (
                                  <option key={member.id} value={member.id}>
                                      {member.name}
                                  </option>
                              ))
                        : undefined}
                </Tag>
                {errors[key] && (
                    <p className="error" id={key + '-error'} role="alert">
                        {errors[key]}
                    </p>
                )}
                {choices && (
                    <select
                        className="field mt-1"
                        aria-label="UTC offset"
                        value={form.data[offset] || ''}
                        onChange={(e) => change(offset, e.target.value)}
                    >
                        <option value="">Select UTC offset</option>
                        {choices.map((v) => (
                            <option key={v}>{v}</option>
                        ))}
                    </select>
                )}
            </div>
        );
    }
    function checkbox(key, text) {
        return (
            <div>
                <label className="flex items-start gap-2">
                    <input
                        type="checkbox"
                        className="mt-0.5 size-4 shrink-0 accent-brand"
                        checked={!!form.data[key]}
                        onChange={(e) => change(key, e.target.checked)}
                        aria-invalid={!!errors[key]}
                        aria-describedby={errors[key] ? key + '-error' : undefined}
                    />
                    {text}
                </label>
                {errors[key] && (
                    <p className="error" id={key + '-error'}>
                        {errors[key]}
                    </p>
                )}
            </div>
        );
    }
    if (errors.duplicate_receipt) {
        return (
            <Dialog title="Payment already recorded" onClose={close}>
                <div ref={node} className="dialog-body">
                    <p role="alert" tabIndex={-1} className="wrap-anywhere">
                        {errors.duplicate_receipt}
                    </p>
                    <p className="text-muted">
                        No additional payment was saved. Check the original entry before continuing.
                    </p>
                </div>
                <footer className="dialog-footer">
                    <button type="button" className="btn" onClick={close}>
                        Close review
                    </button>
                    <a
                        className="btn btn-primary"
                        onClick={close}
                        href={
                            invoice ? '/invoices/' + invoice.id + '#payment-history' : '/deals/' + billing.id
                        }
                    >
                        {invoice ? 'Review payment history' : 'Review current deal'}
                    </a>
                </footer>
            </Dialog>
        );
    }
    const general = Object.entries(errors).filter(
        ([key]) =>
            ![
                'note',
                'confirmed',
                'amount',
                'reference',
                'received_on',
                'occurred_at',
                'assignee_id',
                'callback',
                'due_at',
            ].includes(key),
    );
    return (
        <Dialog title={title} onClose={cancel}>
            <form ref={node} noValidate onSubmit={submit}>
                <div className="dialog-body">
                    {general.length > 0 && (
                        <div role="alert" tabIndex={-1} className="error">
                            {general.map(([k, v]) => (
                                <p key={k}>{v}</p>
                            ))}
                            {stale && (
                                <a className="font-medium underline" href={'/deals/' + billing.id}>
                                    Review latest deal before starting again
                                </a>
                            )}
                        </div>
                    )}
                    {waiting && (
                        <p role="alert" className="rounded-lg bg-amber-50 p-3 text-amber-950">
                            The last save was interrupted. Retry these same details to recover the original
                            result.
                        </p>
                    )}
                    {latest ? (
                        <div className="grid gap-2 sm:grid-cols-2">
                            <div>
                                Selected
                                <ReviewTerms billing={billing} />
                            </div>
                            <div>
                                Current
                                <ReviewTerms billing={latest} />
                            </div>
                        </div>
                    ) : (
                        <ReviewTerms billing={billing} />
                    )}
                    <p className="text-[13px]">
                        {complete ? (
                            <>
                                Outstanding balance <strong>{money(balance)}</strong>. Completing this work
                                leaves the invoice and follow-ups open.
                            </>
                        ) : (
                            <>
                                {receipt
                                    ? 'Record fictional funds already received. No money will be collected.'
                                    : 'Confirm an agreement signed elsewhere. No signature image is collected.'}{' '}
                                {invoice
                                    ? 'The job stays ' + billing.stage + '.'
                                    : 'This closes the deal and creates one sample invoice.'}
                            </>
                        )}
                    </p>
                    <fieldset disabled={processing || waiting || !!stale} className="space-y-4">
                        {complete ? (
                            <>
                                {field('note', 'Internal note (optional)', {
                                    rows: 2,
                                    'data-focus': true,
                                    maxLength: 2000,
                                })}
                                {invoice?.next_due && (
                                    <p className="text-[13px]">
                                        {invoice.next_due.overdue ? 'Oldest unpaid amount' : 'Next payment'} ·{' '}
                                        <strong>{money(invoice.next_due.balance_cents)}</strong> due{' '}
                                        {pretty(invoice.next_due.due_date, timezone)}
                                    </p>
                                )}
                                {billing.do_not_contact ? (
                                    <p className="text-[13px] text-amber-900">
                                        Do not contact. Collections callbacks are unavailable.
                                    </p>
                                ) : (
                                    checkbox('callback', 'Schedule a collections callback')
                                )}
                                {!billing.do_not_contact && form.data.callback && (
                                    <>
                                        {field('assignee_id', 'Assignee')}
                                        {field('due_at', 'Callback date and time', {
                                            type: 'datetime-local',
                                        })}
                                    </>
                                )}
                                {checkbox('confirmed', 'I confirm the work is complete.')}
                            </>
                        ) : (
                            <>
                                {receipt ? (
                                    <>
                                        {field('amount', 'Amount received (USD)', {
                                            inputMode: 'decimal',
                                            placeholder: '0.00',
                                            'data-focus': true,
                                        })}
                                        <p className="text-xs text-muted">
                                            Maximum {money(balance)}. Payments apply to the oldest open
                                            amounts first.
                                        </p>
                                        {field('received_on', 'Received on', { type: 'date', max: today })}
                                    </>
                                ) : (
                                    field('occurred_at', 'Signed at', {
                                        type: 'datetime-local',
                                        max: now,
                                        'data-focus': true,
                                    })
                                )}
                                <p className="text-xs text-muted">
                                    From{' '}
                                    {receipt && invoice
                                        ? 'issue on ' + pretty(invoice.issued_on, timezone)
                                        : 'quote given ' + pretty(quote.given_at, timezone, !receipt)}{' '}
                                    through today · {timezone}
                                </p>
                                {field('reference', receipt ? 'Payment reference' : 'Agreement reference', {
                                    maxLength: 160,
                                })}
                            </>
                        )}
                    </fieldset>
                </div>
                <footer className="dialog-footer">
                    <button type="button" className="btn" disabled={processing} onClick={cancel}>
                        Cancel
                    </button>
                    <button className="btn btn-primary" disabled={processing || !!stale || overpayment}>
                        {processing
                            ? 'Saving…'
                            : waiting
                              ? 'Retry same submission'
                              : complete
                                ? 'Confirm completion'
                                : receipt
                                  ? 'Save payment'
                                  : 'Confirm agreement'}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}
