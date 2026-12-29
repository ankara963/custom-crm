import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChartNoAxesCombined } from 'lucide-react';
import { pretty } from './Common';
import { money } from './QuoteVersions';

export const scopeNames = { all: 'All records', walkthrough: 'Walkthrough', exclude_qa: 'Exclude QA sale' };

export function ScopeNotice({ report, home = false }) {
    const { url } = usePage();
    const query = new URL(url, location.origin).searchParams;
    const scope = report.filters.scope;
    query.set('scope', scope === 'all' ? 'exclude_qa' : 'all');
    query.delete('page');
    query.delete('summary_page');
    const href = (home ? '/?' : '/reports?') + query;
    return (
        <>
            {scope === 'walkthrough' && (
                <p className="mt-1 text-sm font-medium text-amber-900">
                    Four sample customers only ·{' '}
                    <Link className="text-brand underline" href={href}>
                        Show everyone
                    </Link>
                </p>
            )}
            {(report.has_qa_sale || scope === 'exclude_qa') && (
                <p className="mt-1 text-sm font-medium text-amber-900">
                    {report.has_qa_sale
                        ? (scope === 'all' ? 'Scope includes' : 'Scope excludes') + ' QA Riley Demo · SAMPLE-0001.'
                        : 'No matching QA sale found.'}{' '}
                    <Link className="text-brand underline" href={href}>
                        {scope === 'all' ? 'Exclude QA sale' : 'Show all records'}
                    </Link>
                </p>
            )}
            {report.allocation_review && (
                <p role="status" className="mt-2 text-sm text-amber-900">
                    Historical payment splits need review before collections.
                </p>
            )}
        </>
    );
}

export function formatValue(value, column) {
    return value === null ? 'Unavailable' : column.unit === 'cents' ? money(value) : value.toLocaleString();
}

export function periodText({ filters, period }) {
    const date = (day) => pretty(day, period.timezone);
    if (filters.view === 'pipeline') return 'Current on ' + date(period.today);
    return period.from === period.to ? date(period.to) : date(period.from) + ' – ' + date(period.to);
}

function Value({ report, metric, row, className = '' }) {
    const column = report.columns[metric];
    const amount = (row ? row.values : report.totals)[metric];
    const text = formatValue(amount, column);
    if (!amount) return <span className={className + ' text-muted'}>{text}</span>;
    const query = new URLSearchParams({ ...report.filters, metric });
    if (row) query.set('group', row.key);
    if (report.page > 1) query.set('summary_page', report.page);
    return (
        <Link
            href={'/reports?' + query}
            className={
                className +
                ' inline-block font-semibold text-brand decoration-[#8cb4a6] underline-offset-4 hover:underline focus-visible:underline'
            }
            aria-label={column.label + ' · ' + (row?.name ?? 'All groups') + ' · ' + text}
        >
            {text}
        </Link>
    );
}

export function ReportTable({ report, compact = false }) {
    const columns = Object.entries(report.columns).filter(
        ([key]) => !compact || ['booked', 'cash'].includes(key),
    );
    const rows = report.rows;
    return (
        <div
            className="overflow-x-auto focus-visible:-outline-offset-2"
            role="region"
            tabIndex={0}
            aria-label={report.title + ' results'}
        >
            <table className="w-full text-right text-[13px] tabular-nums">
                <caption className="sr-only">
                    {report.title} · {periodText(report)}
                </caption>
                <thead className="table-heading">
                    <tr>
                        <th
                            scope="col"
                            className="sticky left-0 z-[1] w-[22%] min-w-28 bg-[#fafbfa] sm:min-w-32 px-4 py-3 font-medium sm:px-5"
                        >
                            {compact ? 'Broker' : report.grouping}
                        </th>
                        {columns.map(([key, col]) => (
                            <th
                                key={key}
                                scope="col"
                                title={col.definition}
                                className="px-2 py-3 text-right font-medium whitespace-nowrap last:pr-4 sm:px-4 sm:last:pr-5"
                            >
                                {compact && key === 'cash' ? 'Cash' : col.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y border-y">
                    {rows.map((row) => (
                        <tr key={row.key} className="group hover:bg-canvas">
                            <th
                                scope="row"
                                className="sticky left-0 max-w-64 bg-white px-4 py-2.5 text-left font-medium wrap-anywhere group-hover:bg-canvas sm:px-5"
                            >
                                {row.name}
                            </th>
                            {columns.map(([key]) => (
                                <td
                                    className="px-2 py-2 whitespace-nowrap last:pr-4 sm:px-4 sm:last:pr-5"
                                    key={key}
                                >
                                    <Value report={report} metric={key} row={row} className="py-1" />
                                </td>
                            ))}
                        </tr>
                    ))}
                    {!rows.length && (
                        <tr>
                            <td colSpan={columns.length + 1} className="px-4 py-6 text-left text-muted">
                                No sales or receipts in this period.
                            </td>
                        </tr>
                    )}
                </tbody>
                {!compact && (
                    <tfoot className="bg-[#edf6f1] font-semibold">
                        <tr>
                            <th
                                scope="row"
                                className="sticky left-0 bg-[#edf6f1] px-4 py-4 text-left sm:px-5"
                            >
                                Grand total
                            </th>
                            {columns.map(([key]) => (
                                <td key={key} className="px-4 py-3 whitespace-nowrap last:pr-5">
                                    <Value report={report} metric={key} className="py-1" />
                                </td>
                            ))}
                        </tr>
                    </tfoot>
                )}
            </table>
        </div>
    );
}

export function ReportHighlights({ report, metrics }) {
    return (
        <dl
            aria-label={report.title + ' highlights'}
            className={
                'grid grid-cols-2 gap-5 p-4 sm:p-5 ' + (metrics.length > 4 ? 'md:grid-cols-5' : 'md:grid-cols-4')
            }
        >
            {metrics.map((key) => (
                <div key={key} title={report.columns[key].definition}>
                    <dt className="text-[13px] font-medium text-muted">{report.columns[key].label}</dt>
                    <dd className="mt-1 text-[clamp(18px,2vw,26px)] font-semibold tracking-tight wrap-anywhere tabular-nums">
                        <Value report={report} metric={key} />
                    </dd>
                </div>
            ))}
        </dl>
    );
}

export function Management({ report }) {
    if (!report) return null;
    return (
        <section aria-label="Management" className="panel mt-5 min-w-0 overflow-hidden">
            <header className="flex flex-wrap items-center justify-between gap-3 px-4 pt-5 sm:px-5">
                <div>
                    <h2 className="flex items-center gap-2 text-base font-semibold tracking-tight">
                        <ChartNoAxesCombined size={18} className="text-brand" />
                        Sales this month
                    </h2>
                    <p className="mt-1 text-[13px] text-muted">
                        {scopeNames[report.filters.scope]} · {periodText(report)} · {report.period.timezone}
                    </p>
                    <ScopeNotice report={report} home />
                </div>
                <Link href={'/reports?' + new URLSearchParams(report.filters)} className="btn text-brand">
                    View reports <ArrowRight size={15} />
                </Link>
            </header>
            <ReportHighlights report={report} metrics={['booked', 'cash', 'outstanding', 'completed']} />
            {report.missing && (
                <p className="px-5 pb-4 text-sm text-amber-900">
                    Review incomplete billing history in Reports.
                </p>
            )}
            <ReportTable report={report} compact />
        </section>
    );
}
