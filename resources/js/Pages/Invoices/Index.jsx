import { Head, Link, usePage } from '@inertiajs/react';
import { Search, ArrowRight, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import { Pages, useFilters } from '@/Components/SalesFilters';
import ModuleToolbar from '@/Components/ModuleToolbar';
import { pretty } from '@/Components/Common';
import { money } from '@/Components/QuoteVersions';
import { PaymentStatus } from '@/Components/BillingActions';

export default function Index({ invoices, customers, total, pages, filters }) {
    const {
        url,
        props: { timezone },
    } = usePage();
    const change = useFilters();
    const [query, setQuery] = useState(filters.q);
    const filtered = filters.q || filters.customer || filters.status || filters.overdue;
    return (
        <>
            <Head title="Invoices" />
            <ModuleToolbar
                title="Invoices"
                count={total}
                view={
                    <select
                        aria-label="Payment status"
                        className="field w-auto"
                        value={filters.status}
                        onChange={(e) => change({ status: e.target.value })}
                    >
                        <option value="">All payments</option>
                        {['Unpaid', 'Part paid', 'Paid'].map((label) => (
                            <option key={label}>{label}</option>
                        ))}
                    </select>
                }
                search={
                    <form
                        role="search"
                        className="flex min-w-40 flex-1 gap-1 sm:max-w-72"
                        onSubmit={(e) => {
                            e.preventDefault();
                            change({ q: query });
                        }}
                    >
                        <input
                            type="search"
                            className="field"
                            aria-label="Search invoices"
                            placeholder="Invoice number"
                            maxLength={120}
                            value={query}
                            onChange={(e) => {
                                setQuery(e.target.value);
                                if (!e.target.value && filters.q) change({ q: '' });
                            }}
                        />
                        <button className="btn" aria-label="Find invoice">
                            <Search size={16} />
                        </button>
                    </form>
                }
            >
                <select
                    aria-label="Customer"
                    className="field w-auto max-w-52"
                    value={filters.customer || ''}
                    onChange={(e) => change({ customer: e.target.value })}
                >
                    <option value="">All customers</option>
                    {customers.map((person) => (
                        <option key={person.contact_id} value={person.contact_id}>
                            {person.customer_name}
                        </option>
                    ))}
                </select>
                <label className="inline-flex cursor-pointer items-center gap-2 px-2 text-[13px]">
                    <input
                        type="checkbox"
                        className="size-4 accent-brand"
                        defaultChecked={filters.overdue}
                        key={String(filters.overdue)}
                        onChange={(e) => change({ overdue: e.target.checked ? '1' : '' })}
                    />
                    Overdue only
                </label>
                {filtered && (
                    <Link href="/invoices" className="btn btn-ghost text-brand">
                        Clear filters
                    </Link>
                )}
            </ModuleToolbar>
            <section className="panel overflow-hidden" aria-label="Invoice list">
                <div className="table-heading hidden grid-cols-[1.1fr_1.6fr_1fr_1fr_1fr_1.15fr_18px] items-center gap-3 px-5 py-3 md:grid">
                    <span>Invoice</span>
                    <span>Customer</span>
                    <span>Status</span>
                    <span className="text-right">Total</span>
                    <span className="text-right">Balance</span>
                    <span className="text-right">Next due</span>
                </div>
                {invoices.map((item) => (
                    <Link
                        key={item.id}
                        href={'/invoices/' + item.id + '?return_to=' + encodeURIComponent(url)}
                        className="grid grid-cols-2 items-center gap-3 border-t p-4 first:border-t-0 hover:bg-canvas md:grid-cols-[1.1fr_1.6fr_1fr_1fr_1fr_1.15fr_18px] md:px-5"
                    >
                        <div className="min-w-0">
                            <p className="font-semibold wrap-anywhere text-brand">{item.number}</p>
                            <p className="mt-1 text-xs text-muted">{pretty(item.issued_on, timezone)}</p>
                        </div>
                        <div className="col-span-2 min-w-0 wrap-anywhere md:col-span-1">
                            <p className="font-medium">{item.customer_name}</p>
                            <p className="mt-1 text-xs text-muted">{item.service_name}</p>
                        </div>
                        <div className="col-start-2 row-start-1 justify-self-end md:col-auto md:row-auto md:justify-self-start">
                            <PaymentStatus status={item.status} />
                            {item.allocation_review && (
                                <p className="mt-1 text-xs font-medium text-amber-900">
                                    Review payment splits
                                </p>
                            )}
                        </div>
                        <p className="wrap-anywhere tabular-nums md:text-right">
                            <span className="block text-xs text-muted md:hidden">Total</span>
                            {money(item.total_cents)}
                        </p>
                        <p className="text-right font-semibold wrap-anywhere tabular-nums">
                            <span className="block text-xs font-normal text-muted md:hidden">Balance</span>
                            {money(item.balance_cents)}
                        </p>
                        <div className="col-span-2 text-xs md:col-auto md:text-right">
                            {item.next_due ? (
                                <>
                                    <span className="md:hidden">Next due · </span>
                                    {pretty(item.next_due.due_date, timezone)}
                                    {item.overdue_cents > 0 && (
                                        <p className="mt-1 font-medium wrap-anywhere text-red-800">
                                            {money(item.overdue_cents)} overdue
                                        </p>
                                    )}
                                </>
                            ) : (
                                'Settled'
                            )}
                        </div>
                        <ArrowRight className="hidden text-muted md:block" size={15} />
                    </Link>
                ))}
                {!total && (
                    <div className="p-10 text-center text-muted">
                        <ReceiptText className="mx-auto mb-2" />
                        {filtered
                            ? 'No invoices match these filters.'
                            : 'Invoices appear when staff record a signed agreement or payment.'}
                    </div>
                )}
            </section>
            <Pages pages={pages} change={change} page={filters.page} />
        </>
    );
}
