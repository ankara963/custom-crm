export const decimal = (cents) => Math.floor(cents / 100) + '.' + String(cents % 100).padStart(2, '0');

export function cents(text) {
    const parts = /^([0-9]{1,9})(?:\.([0-9]{1,2}))?$/.exec(text);
    if (!parts) return null;
    const value = Number(parts[1]) * 100 + Number((parts[2] ?? '').padEnd(2, '0'));
    return value > 0 ? value : null;
}

export function inputRows(quote) {
    return quote.rows.map((row) => ({
        kind: row.kind,
        amount: decimal(row.amount_cents),
        due_date: row.due_date,
    }));
}

export function rowName(row, index, rows) {
    if (row.kind === 'deposit') return 'Deposit';
    if (row.kind === 'full') return 'Pay in full';
    return 'Installment ' + (index + (rows[0].kind === 'deposit' ? 0 : 1));
}

// Calendar dates are independent of the browser's time zone. Clamp month-end dates.
export function dateAfter(date, days, months = 0) {
    if (!date) return '';
    const result = new Date(date + 'T00:00:00Z');
    result.setUTCDate(result.getUTCDate() + days);
    const originalDay = result.getUTCDate();
    result.setUTCMonth(result.getUTCMonth() + months + 1, 0);
    result.setUTCDate(Math.min(originalDay, result.getUTCDate()));
    return Number.isFinite(result.getTime()) ? result.toISOString().slice(0, 10) : '';
}

export function splitRows(amount, rows, count, maxRows, fallbackDate) {
    const deposit = rows[0]?.kind === 'deposit' ? rows[0] : null;
    const paid = deposit ? cents(deposit.amount) : 0;
    const total = cents(amount);
    const maximum = maxRows - (deposit ? 1 : 0);
    if (!Number.isInteger(count) || count < 1 || count > maximum)
        return { error: 'Choose between 1 and ' + maximum + ' installments.' };
    if (!total) return { error: 'Enter a positive USD total with up to two decimal places.' };
    if (paid === null || paid >= total) return { error: 'Enter a positive deposit smaller than the total.' };
    const remaining = total - paid;
    if (remaining < count) return { error: 'Each installment must be at least one cent.' };

    const current = rows.filter((row) => row.kind === 'installment');
    const firstDate = current[0]?.due_date || fallbackDate;
    const share = Math.floor(remaining / count);
    const installments = Array.from({ length: count }, (_, index) => ({
        kind: 'installment',
        amount: decimal(share + (index === count - 1 ? remaining % count : 0)),
        due_date: current[index]?.due_date ?? dateAfter(firstDate, 0, index),
    }));
    return { rows: deposit ? [deposit, ...installments] : installments };
}
