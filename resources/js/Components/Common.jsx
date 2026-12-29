import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, FlaskConical, X } from 'lucide-react';
import { useEffect, useRef } from 'react';

export function Logo({ compact }) {
    return (
        <div className="flex items-center gap-2.5" aria-label="Leviosa Boost CRM">
            <img src="/leviosa.svg" width="34" height="34" alt="" />
            {!compact && (
                <div>
                    <div className="text-xl font-bold leading-5 tracking-[-.045em]">Leviosa</div>
                    <div className="mt-1 text-[9px] font-bold tracking-[.19em] text-brand">BOOST CRM</div>
                </div>
            )}
        </div>
    );
}

export function DemoTag() {
    return (
        <span className="inline-flex shrink-0 items-center gap-1.5 rounded-md border border-[#eddfb5] bg-[#fff8e5] px-2 py-1 text-xs font-medium text-[#805d14]">
            <FlaskConical size={14} />
            Demo<span className="-ml-0.5 hidden sm:inline"> data</span>
        </span>
    );
}

export function Avatar({ name, large = false }) {
    const colors = ['#e0e8fb', '#fae4dc', '#d8ede5', '#ebe5fb', '#faecca', '#d9edf2'];
    const shades = ['#3c5999', '#954c30', '#16634f', '#64489b', '#815b17', '#286474'];
    const index = (name.charCodeAt(0) + name.length) % colors.length;
    return (
        <span
            aria-hidden="true"
            className={`avatar ${large ? 'size-12 text-base' : ''}`}
            style={{ background: colors[index], color: shades[index] }}
        >
            {name
                .split(/\s+/)
                .slice(0, 2)
                .map((word) => word[0])
                .join('')
                .toUpperCase()}
        </span>
    );
}

export function Stage({ lead }) {
    const colors = {
        'New lead': 'bg-[#e8f2ff] text-[#245ea6]',
        Pending: 'bg-amber-50 text-amber-800',
        Closed: 'bg-violet-50 text-violet-800',
        Completed: 'bg-emerald-50 text-emerald-800',
    };
    return (
        <span
            className={`pill whitespace-nowrap ${lead.parked_at ? 'bg-stone-100 text-stone-600' : colors[lead.stage]}`}
        >
            <span className="size-1.5 rounded-full bg-current" />
            {lead.parked_at ? 'Parked' : lead.stage}
        </span>
    );
}

export function pretty(date, zone, time = false) {
    if (!date) return '—';
    const dayOnly = date.length === 10;
    const stamp = dayOnly ? date + 'T00:00:00Z' : date.includes('T') ? date : date.replace(' ', 'T') + 'Z';
    return new Date(stamp).toLocaleString('en-US', {
        timeZone: dayOnly ? 'UTC' : zone,
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        ...(time && { hour: 'numeric', minute: '2-digit' }),
    });
}

export function Back({ fallback = '/leads' }) {
    const { returnTo } = usePage().props;
    const href = returnTo || fallback;
    const base = href.split(/[/?#]/)[1];
    const label =
        {
            leads: 'Leads',
            brokers: 'Brokers',
            contacts: 'Contacts',
            setup: 'Setup',
            tasks: 'Tasks',
            calls: 'Calls',
            deals: 'Deals',
            quotes: 'Quotes',
            invoices: 'Invoices',
            reports: 'Reports',
            outlook: 'Outlook',
        }[base] || 'Home';
    return (
        <Link href={href} className="back">
            <ArrowLeft size={15} />
            Back to {label}
        </Link>
    );
}

export function Dialog({ title, children, onClose }) {
    const ref = useRef(null);
    useEffect(() => {
        const el = ref.current;
        el.showModal();
        el.querySelector('[data-focus]')?.focus();
        return () => el.close();
    }, []);
    return (
        <dialog
            ref={ref}
            aria-label={title}
            className="dialog"
            onCancel={(e) => {
                e.preventDefault();
                onClose();
            }}
        >
            <div className="dialog-header">
                <h2>{title}</h2>
                <button type="button" className="icon-btn" aria-label="Close" onClick={onClose}>
                    <X size={18} />
                </button>
            </div>
            {children}
        </dialog>
    );
}

export function FormErrors({ errors }) {
    if (!Object.keys(errors).length) return null;
    return (
        <div className="error" role="alert">
            {Object.values(errors).map((error, i) => (
                <p key={i}>{error}</p>
            ))}
            {(errors.version || errors.generation) && (
                <button className="btn mt-2" type="button" onClick={() => location.reload()}>
                    Reload latest record
                </button>
            )}
        </div>
    );
}
