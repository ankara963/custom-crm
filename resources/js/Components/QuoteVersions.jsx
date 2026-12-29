import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { pretty } from './Common';

const currency = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
export const money = (cents) => currency.format(cents / 100);

export const quoteLabels = {
    accepted: 'Accepted',
    given: 'Given / awaiting decision',
    declined: 'Declined',
    draft: 'Draft',
    superseded: 'Superseded / read-only',
};

export function QuoteBadge({ quote }) {
    const state = quote.display_state;
    const tone = {
        accepted: 'bg-emerald-50 text-emerald-800',
        given: 'bg-sky-50 text-sky-900',
        declined: 'bg-rose-50 text-rose-900',
        draft: 'bg-slate-100 text-slate-700',
        superseded: 'bg-stone-100 text-muted',
    };
    return <span className={'pill ' + tone[state]}>{quoteLabels[state]}</span>;
}

export function PreviewLink({ quote }) {
    return (
        <a
            className="inline-flex items-center gap-1 font-medium text-brand hover:underline"
            href={'/quotes/' + quote.id + '/preview'}
            target="_blank"
            rel="noopener noreferrer"
        >
            Preview <ArrowUpRight size={14} aria-hidden />
        </a>
    );
}

export default function QuoteVersions({ quotes }) {
    const {
        url,
        props: { timezone },
    } = usePage();
    if (!quotes.length) return <p className="px-5 py-7 text-sm text-muted">No quote versions yet.</p>;
    return (
        <ul className="divide-y">
            {quotes.map((quote) => (
                <li
                    key={quote.id}
                    className="grid grid-cols-2 items-center gap-x-4 gap-y-2 px-4 py-4 text-[13px] sm:px-5 lg:grid-cols-[minmax(9rem,1fr)_6rem_9rem_6rem_6rem]"
                >
                    <div className="col-span-2 min-w-0 lg:col-span-1">
                        <Link
                            className="block font-semibold wrap-anywhere hover:text-brand hover:underline"
                            href={'/quotes/' + quote.id + '?return_to=' + encodeURIComponent(url)}
                        >
                            {quote.deal.name} · Version {quote.version}
                        </Link>
                        {quote.deal.contact && (
                            <div className="mt-0.5 truncate text-muted">{quote.deal.contact.name}</div>
                        )}
                    </div>
                    <div className="font-medium tabular-nums">{money(quote.amount_cents)}</div>
                    <div className="justify-self-end lg:justify-self-start">
                        <QuoteBadge quote={quote} />
                    </div>
                    <div className="text-muted">{pretty(quote.given_at ?? quote.created_at, timezone)}</div>
                    <div className="flex flex-col items-end gap-1 justify-self-end">
                        {quote.invoice_id && (
                            <Link
                                aria-label={
                                    'View invoice for ' + quote.deal.name + ' · Version ' + quote.version
                                }
                                className="font-medium text-brand hover:underline"
                                href={
                                    '/invoices/' + quote.invoice_id + '?return_to=' + encodeURIComponent(url)
                                }
                            >
                                View invoice
                            </Link>
                        )}
                        <PreviewLink quote={quote} />
                    </div>
                </li>
            ))}
        </ul>
    );
}
