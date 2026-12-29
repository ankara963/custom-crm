import { pretty } from '@/Components/Common';
import { money } from '@/Components/QuoteVersions';
import { cents, decimal, inputRows, rowName } from './terms';

export function stored(quote) {
    return { amount: decimal(quote.amount_cents), rows: inputRows(quote), payment_type: quote.payment_type };
}

export default function Schedule({ terms, previous, customer }) {
    const total = cents(terms.amount);
    return (
        <div className="min-w-0 text-sm">
            {customer && (
                <div className="mb-4 wrap-anywhere">
                    <h3 className="font-semibold">{customer.name}</h3>
                    <div className="text-muted">{customer.email || customer.phone}</div>
                </div>
            )}
            <div className="flex flex-wrap items-center justify-between gap-2 border-y py-3">
                <span className="text-muted">
                    {terms.payment_type === 'full' ? 'Pay in full' : 'Installments'}
                </span>
                <strong className="text-lg tabular-nums">{total ? money(total) : '—'}</strong>
            </div>
            {previous && (
                <p className="mt-2 text-xs text-muted">
                    Previously {money(previous.amount_cents)} · Version {previous.version}
                </p>
            )}
            <ol className="divide-y">
                {terms.rows.map((row, index) => {
                    const before = previous?.rows[index];
                    const amount = cents(row.amount);
                    return (
                        <li key={index} className="flex flex-wrap items-start justify-between gap-2 py-3">
                            <div>
                                {rowName(row, index, terms.rows)}
                                <p className="text-[13px] text-muted">{pretty(row.due_date)}</p>
                                {before && before.due_date !== row.due_date && (
                                    <p className="text-xs text-amber-800">Was {pretty(before.due_date)}</p>
                                )}
                            </div>
                            <div className="text-right font-medium tabular-nums">
                                {amount ? money(amount) : '—'}
                                {before && before.amount_cents !== amount && (
                                    <p className="text-xs font-normal text-muted">
                                        Was {money(before.amount_cents)}
                                    </p>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>
            {previous?.rows.slice(terms.rows.length).map((row) => (
                <div key={row.position} className="border-t py-2 text-xs text-muted">
                    Removed · {pretty(row.due_date)} · {money(row.amount_cents)}
                </div>
            ))}
        </div>
    );
}
