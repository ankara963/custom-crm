import { Head, Link, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { ArrowLeft, ArrowUpRight, Info, RotateCcw, SearchX } from 'lucide-react';
import ModuleToolbar from '@/Components/ModuleToolbar';
import { Pages } from '@/Components/SalesFilters';
import {
    formatValue,
    periodText,
    ReportHighlights,
    ReportTable,
    scopeNames,
    ScopeNotice,
} from '@/Components/ReportTable';
import { pretty } from '@/Components/Common';

const rangeNames = { month: 'This month', week: 'This week', today: 'Today', custom: 'Custom' };
const unitNames = {
    deal: 'Deals',
    receipt: 'Receipts',
    inquiry: 'Inquiries',
    entry: 'Stage entries',
    contact: 'Contacts',
};
const targetNames = {
    cash: 'Receipts',
    outstanding: 'Invoices',
    overdue: 'Invoices',
    booked: 'Deals',
    open: 'Deals',
    lost: 'Deals',
    deferred: 'Deals',
};

function Picker({ label, value, onChange, options, placeholder }) {
    return (
        <select
            className="field w-[calc(50%-0.25rem)] max-w-full sm:w-auto sm:max-w-52"
            aria-label={label}
            value={value ?? ''}
            onChange={(event) => onChange(event.target.value)}
        >
            {placeholder && <option value="">{placeholder}</option>}
            {Object.entries(options).map(([key, text]) => (
                <option key={key} value={key}>
                    {text}
                </option>
            ))}
        </select>
    );
}

function Controls({ views, report, issues }) {
    const {
        url,
        props: { services, brokers, today, timezone },
    } = usePage();
    const params = new URL(url, location.origin).searchParams;
    const [values, setValues] = useState(
        () =>
            report?.filters ?? {
                view: params.get('view') || 'broker',
                scope: params.get('scope') || 'all',
                range: params.get('range') || 'month',
                from: params.get('from'),
                to: params.get('to'),
                source: params.get('source'),
                service: params.get('service'),
            },
    );
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState('');
    const latest = useRef(0);
    const directory = (rows) =>
        Object.fromEntries(rows.map((row) => [row.id, row.name + (row.active ? '' : ' (inactive)')]));
    function load(href) {
        const id = ++latest.current;
        setBusy(true);
        setFailed('');
        const fail = () => {
            if (id === latest.current) setFailed(href);
            return false;
        };
        // Non-async Inertia visits cancel a superseded filter request.
        router.get(
            href,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onNetworkError: fail,
                onHttpException: fail,
                onFinish: () => {
                    if (id === latest.current) setBusy(false);
                },
            },
        );
    }
    function change(patch) {
        const next = { ...values, ...patch };
        if (next.range !== 'custom') {
            delete next.from;
            delete next.to;
        } else if (patch.range === 'custom') {
            next.from = report?.period.from ?? today;
            next.to = report?.period.to ?? today;
        }
        setValues(next);
        if (patch.range === 'custom') return;
        const query = new URLSearchParams(Object.entries(next).filter(([, value]) => value));
        load('/reports?' + query);
    }
    return (
        <>
            <ModuleToolbar
                title="Reports"
                busy={busy}
                primary={
                    <Link
                        href="/reports"
                        title="Reset to Sales by broker, all records, this month and all sources and services"
                        className="btn btn-ghost text-brand"
                    >
                        <RotateCcw size={14} />
                        Clear filters
                    </Link>
                }
                view={
                    <Picker
                        label="Report"
                        options={views}
                        value={values.view}
                        onChange={(view) => change({ view })}
                    />
                }
                search={
                    <Picker
                        label="Scope"
                        value={values.scope}
                        options={scopeNames}
                        onChange={(scope) => change({ scope })}
                    />
                }
            >
                <div className="flex w-full flex-wrap gap-2 [&>select:last-child]:max-sm:w-full">
                    <Picker
                        label="Service"
                        value={values.service}
                        placeholder="All services"
                        options={directory(services)}
                        onChange={(service) => change({ service })}
                    />
                    <Picker
                        label="Referral source"
                        value={values.source}
                        placeholder="All sources"
                        options={{ ...directory(brokers), direct: 'Direct', unknown: 'Unknown' }}
                        onChange={(source) => change({ source })}
                    />
                    <Picker
                        label="Date range"
                        options={rangeNames}
                        value={values.range}
                        onChange={(range) => change({ range })}
                    />
                </div>
            </ModuleToolbar>
            {values.range === 'custom' && (
                <form
                    className="mb-4 flex flex-wrap items-end gap-3"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        change({});
                    }}
                >
                    {['from', 'to'].map((key) => (
                        <label key={key} className="min-w-0 grow sm:grow-0">
                            <span className="label">{key === 'from' ? 'Start date' : 'End date'}</span>
                            <input
                                className="field"
                                type="date"
                                value={values[key] ?? ''}
                                max={today}
                                aria-invalid={!!issues[key]}
                                aria-describedby={issues[key] ? 'error-' + key : undefined}
                                onChange={(e) => setValues({ ...values, [key]: e.target.value })}
                            />
                        </label>
                    ))}
                    <button type="submit" className="btn btn-primary min-h-10" disabled={busy}>
                        Apply dates
                    </button>
                    <p className="pb-2 text-xs text-muted">
                        Through {pretty(today, timezone)} · {timezone}
                    </p>
                </form>
            )}
            {!!Object.keys(issues).length && (
                <div className="panel p-5" role="alert">
                    <h2 className="font-semibold">Check the report filters</h2>
                    {Object.entries(issues).map(([key, list]) => (
                        <p className="error" key={key} id={'error-' + key}>
                            {list[0]}
                        </p>
                    ))}
                    <button className="btn mt-3" onClick={() => change({})}>
                        Retry
                    </button>
                </div>
            )}
            {failed && (
                <div
                    className="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-950"
                    role="alert"
                >
                    Unable to refresh. The previous results are still shown.
                    <button className="btn" onClick={() => load(failed)}>
                        Retry
                    </button>
                </div>
            )}
        </>
    );
}

function Details({ report }) {
    const { url } = usePage();
    const { period, detail, columns } = report;
    const { metric, records, value } = detail;
    const column = columns[metric];
    const money = column.unit === 'cents';
    const ledger = ['cash', 'receipts', 'outstanding', 'overdue'].includes(metric);
    const recordType = targetNames[metric] ?? unitNames[column.unit];
    const snapshot = ['outstanding', 'overdue'].includes(metric) ||
        (report.filters.view === 'pipeline' && metric !== 'do_not_contact');
    function target(row) {
        const [path, id] = row.url.split('#');
        return path + '?return_to=' + encodeURIComponent(url) + (id ? '#' + id : '');
    }
    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-3 px-4 pb-4 sm:px-5">
                <div className="min-w-0">
                    <h3 className="text-base font-semibold wrap-anywhere">
                        {column.label} · {detail.group}
                    </h3>
                    <p className="mt-1 text-[13px] text-muted">
                        {recordType} · {column.definition}
                    </p>
                    {ledger && (
                        <p className="mt-1 text-xs text-muted">
                            Figures through {pretty(period.to, period.timezone)}. Invoice links open the
                            current ledger.
                        </p>
                    )}
                </div>
                <strong className="text-xl font-semibold tracking-tight tabular-nums">
                    {formatValue(value, column)}
                </strong>
            </div>
            {!!records.length && (
                <div
                    className="overflow-x-auto focus-visible:-outline-offset-2"
                    tabIndex={0}
                    role="region"
                    aria-label="Source records"
                >
                    <table className="w-full min-w-[800px] text-[13px]">
                        <caption className="sr-only">
                            {recordType} for {detail.group} · {column.label}
                        </caption>
                        <thead className="table-heading">
                            <tr>
                                {[
                                    'Customer',
                                    'Source record',
                                    ['pipeline', 'entries'].includes(report.filters.view)
                                        ? 'Current service'
                                        : 'Service at close',
                                    'Referral',
                                    snapshot ? 'As of' : 'Date',
                                ].map((text, i) => (
                                    <th
                                        scope="col"
                                        key={text}
                                        className={
                                            'px-4 py-3 font-medium ' +
                                            (i === 0 ? 'sticky left-0 min-w-32 bg-[#fafbfa]' : '')
                                        }
                                    >
                                        {text}
                                    </th>
                                ))}
                                {money && (
                                    <th scope="col" className="px-5 py-3 text-right font-medium">
                                        Amount
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y border-t">
                            {records.map((row) => (
                                <tr key={row.event_id ?? row.id} className="group hover:bg-canvas">
                                    <th
                                        scope="row"
                                        className="sticky left-0 max-w-48 bg-white px-4 py-4 text-left font-semibold wrap-anywhere group-hover:bg-canvas"
                                    >
                                        <Link className="text-brand hover:underline" href={target(row)}>
                                            {row.name} <ArrowUpRight className="inline" size={13} />
                                        </Link>
                                    </th>
                                    <td className="min-w-32 max-w-60 px-4 py-4 wrap-anywhere">
                                        <span className="block text-xs text-muted">
                                            {{ Inquiries: 'Inquiry', 'Stage entries': 'Inquiry' }[
                                                recordType
                                            ] ?? recordType.slice(0, -1)}{' '}
                                            #{row.id}{' '}
                                            {row.number && row.number !== row.reference
                                                ? ' · ' + row.number
                                                : ''}
                                        </span>
                                        {row.reference}
                                    </td>
                                    <td className="min-w-32 max-w-60 px-4 py-4 wrap-anywhere">
                                        {row.service}
                                    </td>
                                    <td className="max-w-40 px-4 py-4 wrap-anywhere">{row.broker}</td>
                                    <td className="px-4 py-4 whitespace-nowrap text-muted">
                                        {pretty(row.date, period.timezone, true)}
                                    </td>
                                    {money && (
                                        <td className="px-5 py-4 text-right font-medium tabular-nums">
                                            {formatValue(row.value, column)}
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </>
    );
}

function Definitions({ report }) {
    return (
        <details className="panel mt-4">
            <summary className="cursor-pointer px-5 py-4 text-[13px] font-medium">
                <Info size={15} className="mr-1 inline align-text-bottom text-brand" />
                How these figures are calculated
            </summary>
            <dl className="grid gap-x-8 gap-y-4 px-5 pb-5 text-[13px] sm:grid-cols-2 lg:grid-cols-3">
                {Object.values(report.columns).map((col) => (
                    <div key={col.label}>
                        <dt className="font-semibold">{col.label}</dt>
                        <dd className="mt-1 leading-5 text-muted">{col.definition}</dd>
                    </div>
                ))}
            </dl>
        </details>
    );
}

export default function Reports({ report, views, issues }) {
    const { url } = usePage();
    const type =
        (report &&
            { pipeline: 'Inquiries and quotes', entries: 'Stage transitions', collections: 'Receipts and invoices' }[
                report.filters.view
            ]) ||
        'Deals, receipts and invoices';
    const pageTo = ({ page }) => {
        const parsed = new URL(url, location.origin);
        parsed.searchParams.set('page', page);
        router.get(parsed.pathname + parsed.search);
    };
    return (
        <>
            <Head title="Reports" />
            <Controls key={url} views={views} report={report} issues={issues} />
            {report && (
                <>
                    {report.detail && (
                        <Link className="back" href={report.detail.back}>
                            <ArrowLeft size={15} />
                            Back to summary
                        </Link>
                    )}
                    <section className="panel overflow-hidden">
                        <header className="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5">
                            <div>
                                <h2 className="text-lg font-semibold tracking-tight">{report.title}</h2>
                                <p className="mt-1 text-[13px] leading-5 text-muted">
                                    {scopeNames[report.filters.scope]} · {periodText(report)} ·{' '}
                                    {report.period.timezone}
                                </p>
                                <p className="text-[13px] leading-5 text-muted">
                                    {type} · {report.grouping}
                                    {['pipeline', 'entries'].includes(report.filters.view) && (
                                        <span className="block">
                                            Grouped by the current deal service, or original interest before
                                            conversion.
                                        </span>
                                    )}
                                    {report.filters.view === 'pipeline' && (
                                        <span className="block">
                                            The date range only applies to historical reports. Open pipeline
                                            excludes declined, postponed and restricted work.
                                        </span>
                                    )}
                                </p>
                                <ScopeNotice report={report} />
                            </div>
                            {!report.detail && !!report.count && (
                                <span className="text-xs text-muted">
                                    Select a figure to see its records
                                    <span className="lg:hidden">. Scroll the table for more columns.</span>
                                </span>
                            )}
                        </header>
                        {!report.detail && report.filters.view === 'pipeline' && (
                            <ReportHighlights
                                report={report}
                                metrics={['open_deals', 'open', 'lost', 'deferred', 'do_not_contact']}
                            />
                        )}
                        {report.missing && (
                            <p
                                className="mx-4 mb-4 rounded-lg bg-amber-50 p-3 text-[13px] text-amber-950"
                                role="status"
                            >
                                Some historical deals lack billing evidence. Affected totals are unavailable
                                until reviewed.
                            </p>
                        )}
                        {report.detail ? (
                            <Details report={report} />
                        ) : (
                            report.count > 0 && <ReportTable report={report} />
                        )}
                        {!report.count && (
                            <div className="border-t px-5 py-10 text-center">
                                <SearchX size={24} className="mx-auto mb-3 text-muted" />
                                <h3 className="font-semibold">No matching records</h3>
                                <p className="mt-1 text-[13px] text-muted">
                                    {report.filters.scope === 'walkthrough'
                                        ? 'Try another date range or switch to All records.'
                                        : 'Try a different date range or clear the filters.'}
                                </p>
                                <Link href="/reports" className="btn mt-4">
                                    Reset report
                                </Link>
                            </div>
                        )}
                    </section>
                    <Pages page={report.page} pages={report.pages} change={pageTo} />
                    <Definitions report={report} />
                </>
            )}
        </>
    );
}
