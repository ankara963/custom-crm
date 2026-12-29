import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, CheckCircle2, CalendarDays } from 'lucide-react';
import InvoiceDownload from '@/Components/InvoiceDownload';
import { Back, pretty, Stage } from '@/Components/Common';
import { money } from '@/Components/QuoteVersions';
import { rowName } from '@/Pages/Quotes/terms';
import { AllocationWarning, BillingActions, PaymentStatus } from '@/Components/BillingActions';

function Schedule({ invoice }) {
    const { today, timezone } = usePage().props;
    return (
        <section className="panel min-w-0 overflow-hidden">
            <h2 className="px-5 py-4 text-base font-semibold">Payment schedule</h2>
            <table className="w-full table-fixed text-right text-[13px] tabular-nums">
                <thead className="table-heading">
                    <tr>
                        <th className="w-[36%] px-3 py-3 text-left font-medium sm:px-5">Due</th>
                        <th className="font-medium">Agreed</th>
                        <th className="font-medium">Paid</th>
                        <th className="w-[26%] pr-3 font-medium sm:pr-5">Open</th>
                    </tr>
                </thead>
                <tbody>
                    {invoice.dues.map((row, index) => (
                        <tr className="border-t" key={row.id}>
                            <th scope="row" className="p-3 text-left font-medium sm:px-5">
                                {pretty(row.due_date, timezone)}
                                <span className="mt-1 block text-xs font-normal text-muted">
                                    {rowName(row, index, invoice.dues)}
                                </span>
                            </th>
                            <td className="wrap-anywhere">{money(row.amount_cents)}</td>
                            <td className="wrap-anywhere text-muted">{money(row.paid_cents)}</td>
                            <td className="pr-3 font-semibold wrap-anywhere sm:pr-5">
                                {money(row.balance_cents)}
                                {row.balance_cents > 0 && row.due_date <= today && (
                                    <span className="mt-1 block text-xs font-medium text-red-800">
                                        {row.due_date === today ? 'Due today' : 'Overdue'}
                                    </span>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );
}

function Receipts({ receipts, dues }) {
    const labels = new Map(dues.map((row, index) => [row.position, rowName(row, index, dues)]));
    const { timezone } = usePage().props;
    return (
        <section id="payment-history" className="panel scroll-mt-20 divide-y">
            <h2 className="px-5 py-4 text-base font-semibold">Payment history</h2>
            {!receipts.length && <p className="p-5 text-muted">No payments recorded.</p>}
            {[...receipts].reverse().map((row) => (
                <article
                    id={'receipt-' + row.id}
                    className="scroll-mt-20 space-y-1.5 px-5 py-4 target:bg-emerald-50"
                    key={row.id}
                >
                    <div className="flex flex-wrap justify-between gap-2 font-medium">
                        <h3 className="min-w-0 wrap-anywhere">{row.reference}</h3>
                        <span className="font-semibold tabular-nums">{money(row.amount_cents)}</span>
                    </div>
                    <p className="text-[13px] text-muted">
                        Received {pretty(row.received_on, timezone)} · Recorded by {row.actor}
                    </p>
                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-[13px] text-brand">
                        {row.allocations.map((item) => (
                            <span key={item.position}>
                                {labels.get(item.position)} · {money(item.amount_cents)}
                            </span>
                        ))}
                    </div>
                </article>
            ))}
        </section>
    );
}

export default function Show({ invoice, billing, signature, job }) {
    const {
        url,
        props: { timezone, generation },
    } = usePage();
    const back = '?return_to=' + encodeURIComponent(url);
    const metrics = [
        ['Total', invoice.total_cents],
        ['Paid', invoice.paid_cents],
        ['Balance', invoice.balance_cents],
        ['Overdue', invoice.overdue_cents],
        ['Due today', invoice.today_cents],
    ];
    return (
        <>
            <Head title={'Invoice ' + invoice.number} />
            <Back fallback="/invoices" />
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="page-title">Invoice {invoice.number}</h1>
                        <PaymentStatus status={invoice.status} />
                    </div>
                    <p className="mt-1 text-muted">
                        Issued {pretty(invoice.issued_on, timezone)} · USD · Sample invoice
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <InvoiceDownload
                        href={'/invoices/' + invoice.id + '/pdf?generation=' + generation}
                        number={invoice.number}
                    />
                    <BillingActions billing={billing} link={false} />
                </div>
            </header>
            <AllocationWarning invoice={invoice} />
            <dl className="panel my-5 grid grid-cols-2 gap-4 px-5 py-5 sm:grid-cols-3 lg:grid-cols-5 lg:divide-x">
                {metrics.map(([name, cents]) => (
                    <div className="min-w-0" key={name}>
                        <dt className="text-[13px] text-muted">{name}</dt>
                        <dd
                            className={
                                'mt-1 text-xl font-semibold tracking-tight wrap-anywhere tabular-nums ' +
                                (name === 'Overdue' && cents
                                    ? 'text-red-800'
                                    : name === 'Balance'
                                      ? 'text-brand'
                                      : '')
                            }
                        >
                            {money(cents)}
                        </dd>
                    </div>
                ))}
            </dl>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1.75fr)_minmax(0,1fr)]">
                <div className="min-w-0 space-y-5">
                    <Schedule invoice={invoice} />
                    <Receipts receipts={invoice.receipts} dues={invoice.dues} />
                </div>
                <aside className="panel min-w-0 divide-y overflow-hidden">
                    <div className="flex items-start gap-3 bg-emerald-50/60 p-5 text-brand">
                        {invoice.next_due ? (
                            <>
                                <CalendarDays size={19} />
                                <div>
                                    <h2 className="font-semibold">
                                        {invoice.next_due.overdue ? 'Oldest unpaid amount' : 'Next payment'}
                                    </h2>
                                    <p className="mt-1">
                                        {money(invoice.next_due.balance_cents)} ·{' '}
                                        {pretty(invoice.next_due.due_date, timezone)}
                                    </p>
                                </div>
                            </>
                        ) : (
                            <>
                                <CheckCircle2 size={19} />
                                Paid in full
                            </>
                        )}
                    </div>
                    <div className="space-y-3 p-5 wrap-anywhere">
                        <div>
                            <h2 className="eyebrow mb-2">Customer</h2>
                            <Link
                                className="inline-flex gap-1 font-semibold text-brand hover:underline"
                                href={'/contacts/' + invoice.contact_id + back}
                            >
                                {invoice.customer_name}
                                <ArrowUpRight size={15} />
                            </Link>
                        </div>
                        <div>
                            <h2 className="eyebrow mb-2">Service at acceptance</h2>
                            {invoice.service_name}
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Link
                                href={'/deals/' + job.id + back}
                                className="font-medium text-brand hover:underline"
                            >
                                {billing.stage === 'Closed' ? 'View handoff' : 'Open deal'} ↗
                            </Link>
                            <Stage lead={billing} />
                        </div>
                        <Link
                            className="block text-[13px] font-medium text-brand hover:underline"
                            href={'/quotes/' + invoice.quote_id + back}
                        >
                            Accepted quote · Version {invoice.quote_version} ↗
                        </Link>
                    </div>
                    <div className="space-y-2 p-5 text-[13px] text-muted">
                        <p>
                            Closed by {billing.close_cause === 'signature' ? 'agreement' : 'payment'} ·{' '}
                            {pretty(billing.closed_at, timezone, true)}
                        </p>
                        {signature && (
                            <p className="wrap-anywhere">
                                Agreement · {signature.reference} ·{' '}
                                {pretty(signature.occurred_at, timezone, true)}
                            </p>
                        )}
                        {billing.completed_at && (
                            <p>Work completed · {pretty(billing.completed_at, timezone, true)}</p>
                        )}
                    </div>
                </aside>
            </div>
        </>
    );
}
