import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Calculator, LockKeyhole } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { FormErrors } from '@/Components/Common';
import { requestKey } from '@/Components/LeadForm';
import { money } from '@/Components/QuoteVersions';
import Schedule, { stored } from './Schedule';
import { cents, dateAfter, rowName, splitRows } from './terms';

function Amount({ label, value, onChange, readOnly = false, error, id }) {
    return (
        <label className="block min-w-0">
            <span className="label">{label}</span>
            <span className="relative block">
                <span className="absolute inset-y-0 left-3 flex items-center text-muted" aria-hidden>
                    $
                </span>
                <input
                    id={id}
                    inputMode="decimal"
                    aria-label={label}
                    className="field pl-7 tabular-nums"
                    placeholder="0.00"
                    required
                    value={value}
                    readOnly={readOnly}
                    maxLength={12}
                    onChange={(event) => onChange?.(event.target.value)}
                    aria-invalid={!!error}
                    aria-describedby={error ? id + '-error' : undefined}
                />
            </span>
            {error && (
                <span id={id + '-error'} className="error block">
                    {error}
                </span>
            )}
        </label>
    );
}

export default function Edit({ deal, maxRows }) {
    const {
        props: { today, generation },
        url,
    } = usePage();
    const original = deal.draft ?? deal.current_quote;
    const defaultDate = dateAfter(today, 7);
    const initial = original
        ? stored(original)
        : { amount: '', payment_type: 'full', rows: [{ kind: 'full', amount: '', due_date: defaultDate }] };
    const form = useForm({
        ...initial,
        private_notes: original?.private_notes ?? '',
        ...(deal.draft ? { revision: deal.draft.revision } : {}),
        deal_version: deal.version,
        current_quote_id: deal.current_quote_id,
        generation,
        request_key: requestKey(),
    });
    const { data, errors, processing } = form;
    const full = data.payment_type === 'full';
    const deposit = data.rows[0].kind === 'deposit';
    const [count, setCount] = useState(() =>
        String(initial.payment_type === 'installments' ? initial.rows.length - Number(deposit) : 3),
    );
    const [calcError, setCalcError] = useState('');
    const stale =
        errors.revision || errors.current_quote_id || errors.generation || errors.request_key || errors.stage;
    const requested = new URL(url, location.origin).searchParams.get('return_to');
    const cancelTarget = /^\/deals(?:\?[^#]*)?$/.test(requested || '') ? requested : '/deals/' + deal.id;
    const title = deal.draft ? 'Edit draft' : deal.current_quote ? 'Revise quote' : 'Create quote';
    const version = deal.draft?.version ?? (deal.current_quote?.version ?? 0) + 1;
    const total = cents(data.amount);
    const scheduled = data.rows.reduce((sum, row) => sum + (cents(row.amount) ?? 0), 0);
    const difference = total - scheduled;
    const pendingCount = !full && Number(count) !== data.rows.length - Number(deposit);
    const depositAmount = deposit ? cents(data.rows[0].amount) : null;
    const invalidDeposit = deposit && !!total && depositAmount >= total;
    const invalidDates = data.rows.some(
        (row, i) => !row.due_date || (i > 0 && row.due_date <= data.rows[i - 1].due_date),
    );
    const invalid =
        !total ||
        data.rows.some((row) => !cents(row.amount)) ||
        difference !== 0 ||
        invalidDates ||
        pendingCount ||
        invalidDeposit;
    const amountRef = useRef(null);

    useEffect(() => {
        amountRef.current.querySelector('input').focus();
    }, []);
    useEffect(() => {
        if (!form.isDirty || processing || stale) return;
        const stop = router.on('before', (event) => {
            if (event.detail.visit.method === 'get' && !window.confirm('Discard your unsaved quote changes?'))
                event.preventDefault();
        });
        const leave = (event) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', leave);
        return () => {
            stop();
            window.removeEventListener('beforeunload', leave);
        };
    }, [form.isDirty, processing, stale]);

    function edit(changes) {
        setCalcError('');
        if (!stale) form.clearErrors();
        form.setData((current) => ({ ...current, ...changes }));
    }

    function changeRow(index, key, value) {
        edit({ rows: data.rows.map((row, i) => (i === index ? { ...row, [key]: value } : row)) });
    }

    function changeType(type) {
        if (data.payment_type === type) return;
        if (type === 'full') {
            if (!confirm('Switch to pay in full and discard the installment schedule?')) return;
            edit({
                payment_type: type,
                rows: [{ kind: 'full', amount: data.amount, due_date: data.rows[0].due_date }],
            });
            return;
        }
        const date = data.rows[0].due_date || defaultDate;
        const split = splitRows(data.amount, [], 3, maxRows, date);
        setCount('3');
        edit({
            payment_type: type,
            rows:
                split.rows ??
                [0, 1, 2].map((i) => ({ kind: 'installment', amount: '', due_date: dateAfter(date, 0, i) })),
        });
    }

    function toggleDeposit() {
        if (deposit && !confirm('Remove the deposit and keep the remaining rows?')) return;
        edit({
            rows: deposit
                ? data.rows.slice(1)
                : [{ kind: 'deposit', amount: '', due_date: today }, ...data.rows],
        });
    }

    function calculate() {
        const split = splitRows(data.amount, data.rows, Number(count), maxRows, defaultDate);
        if (split.error) return setCalcError(split.error);
        if (
            data.rows.some((row) => row.kind === 'installment' && row.amount) &&
            !confirm('Recalculate installment amounts? Existing dates stay in place for the rows you keep.')
        )
            return;
        edit({ rows: split.rows });
    }

    function save(event) {
        event.preventDefault();
        if (invalid || processing || stale) return;
        const options = {
            onError: () =>
                requestAnimationFrame(() =>
                    document.querySelector('[aria-invalid=true], [role=alert]')?.focus(),
                ),
        };
        if (deal.draft) form.patch('/quotes/' + deal.draft.id, options);
        else form.post('/deals/' + deal.id + '/quotes', options);
    }

    return (
        <>
            <Head title={title} />
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <button
                    className="icon-btn border bg-white"
                    aria-label="Back"
                    onClick={() => router.get(cancelTarget)}
                >
                    <ArrowLeft size={16} />
                </button>
                <div className="min-w-0 flex-1">
                    <h1 className="page-title">{title}</h1>
                    <p className="mt-1 text-sm wrap-anywhere text-muted">
                        {deal.contact.name} · {deal.service.name}
                    </p>
                </div>
                <span className="pill">Version {version}</span>
            </div>
            <form
                onSubmit={save}
                className="grid items-start gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(19rem,1fr)]"
            >
                <div className="min-w-0 space-y-4">
                    <section className="panel p-4 sm:p-5">
                        <div className="mb-4 grid gap-4 sm:grid-cols-2">
                            <div ref={amountRef}>
                                <Amount
                                    id="quote-amount"
                                    label="Quote amount (USD)"
                                    value={data.amount}
                                    error={
                                        errors.amount ||
                                        (data.amount &&
                                            !total &&
                                            'Use a positive amount with up to two decimals.')
                                    }
                                    onChange={(amount) =>
                                        edit({
                                            amount,
                                            ...(full ? { rows: [{ ...data.rows[0], amount }] } : {}),
                                        })
                                    }
                                />
                            </div>
                            <label>
                                <span className="label">Payment type</span>
                                <select
                                    className="field"
                                    value={data.payment_type}
                                    onChange={(event) => changeType(event.target.value)}
                                >
                                    <option value="full">Pay in full</option>
                                    <option value="installments">Installments</option>
                                </select>
                            </label>
                        </div>
                        {!full && (
                            <div className="mb-4 flex flex-wrap items-end gap-3 rounded-lg bg-canvas p-3">
                                <label className="flex min-h-10 grow items-center gap-2 text-[13px] font-medium">
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-brand"
                                        checked={deposit}
                                        disabled={!deposit && data.rows.length >= maxRows}
                                        onChange={toggleDeposit}
                                    />
                                    Include deposit
                                </label>
                                <label className="w-28">
                                    <span className="label">Installments</span>
                                    <input
                                        type="number"
                                        aria-label="Number of installments"
                                        min="1"
                                        max={maxRows - Number(deposit)}
                                        value={count}
                                        className="field"
                                        onChange={(e) => {
                                            setCount(e.target.value);
                                            setCalcError('');
                                        }}
                                    />
                                </label>
                                <button type="button" className="btn h-10" onClick={calculate}>
                                    <Calculator size={15} />
                                    Split equally
                                </button>
                            </div>
                        )}
                        {calcError && (
                            <p role="alert" className="error mb-3">
                                {calcError}
                            </p>
                        )}
                        {pendingCount && (
                            <p className="mb-3 text-sm text-amber-800">
                                Choose Split equally to apply the new installment count.
                            </p>
                        )}
                        <h2 className="font-semibold">Payment schedule</h2>
                        <div className="divide-y">
                            {data.rows.map((row, i) => {
                                const label = rowName(row, i, data.rows);
                                const dateError =
                                    errors['rows.' + i + '.due_date'] ||
                                    (i > 0 &&
                                        row.due_date &&
                                        row.due_date <= data.rows[i - 1].due_date &&
                                        'Choose a later date.');
                                const amountError =
                                    errors['rows.' + i + '.amount'] ||
                                    (row.amount && !cents(row.amount) && 'Enter a valid amount.') ||
                                    (i === 0 && invalidDeposit && 'Leave a positive balance.');
                                return (
                                    <div
                                        key={row.kind + i}
                                        className="grid gap-3 py-3 sm:grid-cols-[minmax(0,.9fr)_minmax(0,1fr)]"
                                    >
                                        <Amount
                                            id={'row-amount-' + i}
                                            label={label + ' amount'}
                                            value={row.amount}
                                            readOnly={full}
                                            error={amountError}
                                            onChange={(value) => changeRow(i, 'amount', value)}
                                        />
                                        <label className="min-w-0">
                                            <span className="label">{label} due date</span>
                                            <input
                                                className="field"
                                                aria-label={label + ' due date'}
                                                type="date"
                                                value={row.due_date}
                                                required
                                                aria-invalid={!!dateError}
                                                aria-describedby={dateError ? 'date-error-' + i : undefined}
                                                onChange={(event) =>
                                                    changeRow(i, 'due_date', event.target.value)
                                                }
                                            />
                                            {dateError && (
                                                <span id={'date-error-' + i} className="error">
                                                    {dateError}
                                                </span>
                                            )}
                                        </label>
                                        {i === 0 && !!depositAmount && total > depositAmount && difference !== 0 && (
                                            <div className="flex flex-wrap items-center gap-2 text-[13px] sm:col-span-2">
                                                <button type="button" className="btn" onClick={calculate}>
                                                    Split the remaining {money(total - depositAmount)}
                                                </button>
                                                <span className="text-muted">
                                                    Divide equally across installments and keep their dates.
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                        <div
                            role="status"
                            aria-live="polite"
                            className={
                                'mt-1 flex flex-wrap justify-between gap-2 rounded-md px-3 py-2.5 text-[13px] font-medium tabular-nums ' +
                                (invalid ? 'bg-canvas' : 'bg-emerald-50 text-brand')
                            }
                        >
                            <span>Scheduled {money(scheduled)}</span>
                            <span className={difference && total ? 'text-amber-800' : ''}>
                                {!total
                                    ? 'Enter the quote amount'
                                    : difference > 0
                                      ? 'Remaining ' + money(difference)
                                      : difference < 0
                                        ? 'Over by ' + money(-difference)
                                        : invalid
                                          ? 'Check the schedule'
                                          : 'Fully scheduled'}
                            </span>
                        </div>
                    </section>
                    <label className="panel block p-4 sm:p-5">
                        <span className="label flex items-center gap-2">
                            <LockKeyhole size={14} />
                            Private notes
                        </span>
                        <textarea
                            className="field"
                            rows={3}
                            maxLength={4000}
                            value={data.private_notes}
                            placeholder="Visible only to staff"
                            onChange={(event) => edit({ private_notes: event.target.value })}
                        />
                    </label>
                    <FormErrors errors={errors} />
                    {stale && (
                        <button type="button" className="btn" onClick={() => location.reload()}>
                            Reload saved terms
                        </button>
                    )}
                    <div className="flex justify-end gap-2">
                        <button
                            className="btn"
                            type="button"
                            disabled={processing}
                            onClick={() => router.get(cancelTarget)}
                        >
                            Cancel
                        </button>
                        <button className="btn btn-primary" disabled={processing || invalid || !!stale}>
                            {processing ? 'Saving…' : 'Save draft'}
                        </button>
                    </div>
                </div>
                <div className="min-w-0 space-y-4">
                    {stale && original && (
                        <section className="panel border-amber-500 p-5">
                            <h2 className="mb-4 font-semibold">Latest saved terms</h2>
                            <Schedule terms={stored(original)} />
                        </section>
                    )}
                    <section className="panel p-5">
                        <h2 className="mb-4 font-semibold">Customer preview</h2>
                        <p className="mb-1 text-sm wrap-anywhere text-muted">{deal.service.name}</p>
                        <Schedule terms={data} customer={deal.contact} />
                        <p className="mt-3 text-xs text-muted">
                            Sample only. Saving a draft leaves the deal stage and quoted value unchanged.
                        </p>
                    </section>
                    {deal.current_quote && (
                        <section className="panel p-5">
                            <h2 className="mb-4 font-semibold">Compare with current quote</h2>
                            <Schedule terms={data} previous={deal.current_quote} />
                        </section>
                    )}
                </div>
            </form>
        </>
    );
}
