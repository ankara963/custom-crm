import { useBilling } from './BillingActions';
import { requestKey } from '@/Components/LeadForm';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRightLeft, CalendarPlus } from 'lucide-react';
import { useState } from 'react';
import { Dialog, FormErrors } from '@/Components/Common';

export function DealReview({ deal, onSchedule }) {
    if (!deal?.needs_review && !deal?.calls_stopped) return null;
    return (
        <div className="space-y-1 text-xs font-medium text-amber-900">
            {deal.needs_review && <p>Needs review · No next action</p>}
            {deal.calls_stopped && <p>Call attempts stopped</p>}
            {deal.needs_review && (
                <button type="button" className="btn text-brand" onClick={onSchedule}>
                    <CalendarPlus size={15} />
                    Schedule
                </button>
            )}
        </div>
    );
}

export default function MoveDeal({ deal, lead = deal.lead }) {
    const [open, setOpen] = useState(false);
    const { url } = usePage();
    if (!deal.actions.length) {
        const invoice = deal.billing?.invoice;
        return invoice ? (
            <Link className="btn" href={'/invoices/' + invoice.id + '?return_to=' + encodeURIComponent(url)}>
                View invoice
            </Link>
        ) : null;
    }
    return (
        <>
            <button className="btn" data-move={deal.id} onClick={() => setOpen(true)}>
                <ArrowRightLeft size={15} />
                Move<span className="sr-only"> {deal.name}</span>
            </button>
            {open && <MoveDialog deal={deal} lead={lead} onClose={() => setOpen(false)} />}
        </>
    );
}

export function MoveDialog({ deal, lead = deal.lead, target = '', onClose }) {
    const {
        url,
        props: { generation },
    } = usePage();
    const form = useForm({
        generation,
        request_key: requestKey(),
        stage: target,
        version: lead.version,
        return_to: url,
    });
    const open = useBilling();
    const selected = deal.actions.includes(form.data.stage) ? form.data.stage : null;
    const canQuote = selected === 'Pending';
    const canClose = selected === 'Closed';
    const canFinish = selected === 'Completed';
    function begin(kind) {
        onClose();
        open(deal.billing, kind, document.querySelector('[data-move="' + deal.id + '"]'));
    }
    function close() {
        if (form.processing) return;
        onClose();
        requestAnimationFrame(() =>
            document.querySelector('[data-move="' + deal.id + '"]')?.focus({ preventScroll: true }),
        );
    }
    function submit(e) {
        e.preventDefault();
        if (!canQuote || form.processing) return;
        sessionStorage.setItem(
            'leviosa.move.' + generation,
            JSON.stringify({ url, deal: deal.id, y: window.scrollY }),
        );
        form.post('/deals/' + deal.id + '/move', {
            preserveScroll: 'errors',
            onSuccess: onClose,
            onNetworkError: () => {
                form.setError('save', 'Connection lost. Please retry.');
                return false;
            },
        });
    }
    return (
        <Dialog title="Move deal" onClose={close}>
            <form onSubmit={submit}>
                <div className="dialog-body">
                    <p className="wrap-anywhere">
                        <strong>{deal.name}</strong> · {lead.stage}
                    </p>
                    <label className="block">
                        <span className="label">Move to</span>
                        <select
                            className="field"
                            data-focus
                            value={form.data.stage}
                            onChange={(e) => form.setData('stage', e.target.value)}
                        >
                            <option value="">Select a stage</option>
                            {deal.actions.map((stage) => (
                                <option key={stage} value={stage}>
                                    {stage}
                                </option>
                            ))}
                        </select>
                    </label>
                    <p className="rounded-lg bg-canvas p-3 text-[13px] text-muted" role="status">
                        {canQuote
                            ? 'This deal stays in New lead until you mark the quote given.'
                            : canClose
                              ? 'Record a signed agreement or an existing payment. You will review the quote before the deal closes.'
                              : canFinish
                                ? 'Confirm the work is finished. Any outstanding balance stays due.'
                                : 'Choose the next stage to review the requirements.'}
                    </p>
                    <FormErrors errors={form.errors} />
                </div>
                <footer className="dialog-footer">
                    <button type="button" className="btn" onClick={close} disabled={form.processing}>
                        Cancel
                    </button>
                    {canClose && (
                        <>
                            <button type="button" className="btn" onClick={() => begin('signature')}>
                                Record signed agreement
                            </button>
                            <button
                                type="button"
                                className="btn btn-primary"
                                onClick={() => begin('receipts')}
                            >
                                Record payment
                            </button>
                        </>
                    )}
                    {canFinish && (
                        <button type="button" className="btn btn-primary" onClick={() => begin('complete')}>
                            Complete work
                        </button>
                    )}
                    {canQuote && (
                        <button
                            className="btn btn-primary"
                            type="submit"
                            disabled={form.processing || !!(form.errors.version || form.errors.generation)}
                        >
                            Open quote
                        </button>
                    )}
                </footer>
            </form>
        </Dialog>
    );
}
