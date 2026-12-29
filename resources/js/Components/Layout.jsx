import { Link, router, usePage } from '@inertiajs/react';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import {
    BriefcaseBusiness,
    Phone,
    ReceiptText,
    UsersRound,
    CalendarDays,
    ChartNoAxesCombined,
    PanelLeft,
    X,
    Menu,
    Plus,
    LogOut,
    Settings2,
    ChevronDown,
    CheckCircle2,
    Mail,
} from 'lucide-react';
import { BillingProvider } from './BillingActions';
import GlobalSearch from './GlobalSearch';
import LeadForm from './LeadForm';
import { Avatar, DemoTag, Logo, pretty } from './Common';

const FormContext = createContext(null);
export const useLeadForm = () => useContext(FormContext);
const modules = [
    ['Leads', '/leads', UsersRound],
    ['Deals', '/deals', BriefcaseBusiness],
    ['Calls', '/calls', Phone],
    ['Invoices', '/invoices', ReceiptText],
    ['Reports', '/reports', ChartNoAxesCombined],
    ['Outlook', '/outlook', Mail],
];
const parentSections = {
    '/contacts': '/leads',
    '/brokers': '/leads',
    '/tasks': '/calls',
    '/quotes': '/deals',
};

export default function Layout({ children }) {
    const {
        url,
        props: {
            auth: { user, canReport, canOutlook },
            generation,
            flash,
            today,
            errors,
            timezone,
        },
    } = usePage();
    const [form, setForm] = useState(null);
    const [mobile, setMobile] = useState(false);
    const [small, setSmall] = useState(localStorage.getItem('leviosa.nav') === 'small');
    const [account, setAccount] = useState(false);
    const [notice, setNotice] = useState('');
    const accountRoot = useRef();
    const mobileDialog = useRef();
    const path = new URL(url, location.origin).pathname;
    const section = '/' + path.split('/')[1];
    const activeSection = parentSections[section] ?? section;
    const compact = small && !mobile;
    const rowKey = 'leviosa.return.' + user.id + '.' + generation;
    useEffect(() => {
        setMobile(false);
        setAccount(false);
        setForm(null);
    }, [path]);
    useEffect(() => {
        if (mobile) mobileDialog.current.showModal();
        else mobileDialog.current.close();
    }, [mobile]);
    useEffect(() => {
        if (!account) return;
        const dismiss = (e) => {
            if (!accountRoot.current?.contains(e.target)) setAccount(false);
        };
        const esc = (e) => {
            if (e.key === 'Escape') setAccount(false);
        };
        document.addEventListener('pointerdown', dismiss);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('pointerdown', dismiss);
            document.removeEventListener('keydown', esc);
        };
    }, [account]);
    useEffect(() => {
        if (flash?.success) setNotice(flash.success);
    }, [flash]);
    useEffect(() => {
        if (!notice || flash?.invoice_id) return;
        const t = setTimeout(() => setNotice(''), 4600);
        return () => clearTimeout(t);
    }, [notice, flash?.invoice_id]);
    useEffect(() => {
        function remember(e) {
            const row = e.target.closest?.('[data-lead-id]');
            if (row)
                sessionStorage.setItem(rowKey, JSON.stringify({ url, id: row.dataset.leadId, y: scrollY }));
        }
        const prev = JSON.parse(sessionStorage.getItem(rowKey) ?? 'null');
        if (prev?.url === url) {
            sessionStorage.removeItem(rowKey);
            requestAnimationFrame(() => {
                const row = Array.from(document.querySelectorAll('[data-lead-id]')).find(
                    (el) => el.dataset.leadId === prev.id && el.getClientRects().length,
                );
                if (row) {
                    window.scrollTo(0, prev.y);
                    row.focus({ preventScroll: true });
                    row.classList.add('returned');
                    row.addEventListener('blur', () => row.classList.remove('returned'), { once: true });
                } else
                    setNotice('That lead no longer matches this page or view. Find it using global search.');
            });
        }
        document.addEventListener('click', remember, true);
        return () => document.removeEventListener('click', remember, true);
    }, [url, rowKey]);
    useEffect(
        () =>
            router.on('networkError', (e) => {
                e.preventDefault();
                setNotice('Connection lost. Your page is still open. Try again.');
            }),
        [],
    );
    const navigation = (
        <>
            <div
                className={
                    'flex h-[76px] items-center ' + (compact ? 'justify-center' : 'justify-between px-5')
                }
            >
                <Link
                    href="/"
                    aria-label="Leviosa Boost CRM Home"
                    title="Home"
                    aria-current={path === '/' ? 'page' : undefined}
                    onClick={() => setMobile(false)}
                >
                    <Logo compact={compact} />
                </Link>
                {mobile && (
                    <button
                        aria-label="Close navigation"
                        className="icon-btn"
                        onClick={() => setMobile(false)}
                    >
                        <X size={18} />
                    </button>
                )}
            </div>
            <nav aria-label="Workspace" className="flex-1 space-y-1 overflow-y-auto px-3 py-3">
                {!compact && <div className="eyebrow mb-3 ml-3">Workspace</div>}
                {modules
                    .filter(
                        ([name]) => (name !== 'Reports' || canReport) && (name !== 'Outlook' || canOutlook),
                    )
                    .map(([name, href, Icon]) => (
                        <Link
                            key={name}
                            aria-current={href === activeSection ? 'page' : undefined}
                            className={'nav-link ' + (compact ? 'justify-center' : '')}
                            onClick={() => setMobile(false)}
                            href={href}
                            title={name}
                            aria-label={name}
                        >
                            <Icon size={18} />
                            {!compact && name}
                        </Link>
                    ))}
            </nav>
            <div className="mx-4 flex items-center gap-3 border-t px-2 py-5 text-muted" title={timezone}>
                <CalendarDays size={18} />
                {!compact && (
                    <div>
                        <div className="text-[13px] font-medium text-ink">
                            {path === '/outlook' ? 'Calendar time zone' : pretty(today)}
                        </div>
                        <div className="mt-0.5 text-xs">
                            {path !== '/outlook' && 'Demo date · '}
                            {timezone.split('/').at(-1).replaceAll('_', ' ')}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
    return (
        <FormContext.Provider
            value={{
                openLead: (options = {}) =>
                    setForm({ full: !!options.full, lead: options.lead, contact: options.contact }),
            }}
        >
            <aside
                className={
                    'fixed inset-y-0 left-0 z-20 hidden flex-col border-r bg-white lg:flex ' +
                    (small ? 'w-[72px]' : 'w-[228px]')
                }
            >
                {navigation}
            </aside>
            <dialog
                className="fixed inset-y-0 left-0 m-0 h-dvh max-h-dvh w-[270px] bg-white text-ink open:flex open:flex-col"
                ref={mobileDialog}
                onCancel={() => setMobile(false)}
            >
                {mobile && navigation}
            </dialog>
            <div className={small ? 'lg:pl-[72px]' : 'lg:pl-[228px]'}>
                <header className="sticky top-0 z-30 flex h-[58px] items-center gap-2 border-b bg-white px-3 sm:gap-4 sm:px-6">
                    <button
                        className="icon-btn -ml-1 hidden lg:inline-flex"
                        aria-label="Toggle sidebar"
                        onClick={() => {
                            localStorage.setItem('leviosa.nav', small ? 'full' : 'small');
                            setSmall(!small);
                        }}
                    >
                        <PanelLeft size={18} />
                    </button>
                    <button
                        className="icon-btn -ml-2 lg:hidden"
                        aria-label="Open navigation"
                        onClick={() => setMobile(true)}
                    >
                        <Menu size={20} />
                    </button>
                    <GlobalSearch />
                    <div className="ml-auto flex items-center gap-2 sm:gap-4">
                        {path !== '/outlook' && <DemoTag />}
                        <button
                            className="btn btn-primary gap-1.5 px-2 sm:px-3"
                            aria-label="Create lead"
                            onClick={() => setForm({})}
                        >
                            <Plus size={17} />
                            <span className="hidden sm:inline">Create lead</span>
                        </button>
                        <div className="relative sm:border-l sm:pl-4" ref={accountRoot}>
                            <button
                                className="flex items-center gap-2 rounded-md text-[13px] font-medium"
                                aria-expanded={account}
                                aria-label="Account menu"
                                onClick={() => setAccount(!account)}
                            >
                                <Avatar name={user.name} />
                                <span className="hidden sm:inline">{user.name}</span>
                                <ChevronDown size={14} className="hidden text-muted sm:block" />
                            </button>
                            {account && (
                                <div className="popover top-11 right-0 w-56">
                                    <div className="mb-1 border-b px-3 py-2">
                                        <div className="font-medium">
                                            {user.name} · {user.role === 'admin' ? 'Admin' : 'Employee'}
                                        </div>
                                        <div className="mt-1 text-xs text-muted">{user.email}</div>
                                    </div>
                                    {user.role === 'admin' && (
                                        <Link
                                            href="/setup"
                                            onClick={() => setAccount(false)}
                                            className="nav-link"
                                        >
                                            <Settings2 size={16} />
                                            Setup
                                        </Link>
                                    )}
                                    <button
                                        className="nav-link w-full"
                                        onClick={() => {
                                            router.clearHistory();
                                            router.post('/logout');
                                        }}
                                    >
                                        <LogOut size={16} />
                                        Sign out
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </header>
                <main className="mx-auto max-w-[1560px] p-4 sm:p-6 xl:px-9 xl:py-7">
                    {errors.generation && (
                        <div role="alert" className="mb-4 rounded-lg bg-amber-100 p-3 text-amber-950">
                            {errors.generation}{' '}
                            <button className="font-semibold underline" onClick={() => location.reload()}>
                                Reload
                            </button>
                        </div>
                    )}
                    <BillingProvider key={user.id + generation}>{children}</BillingProvider>
                </main>
            </div>
            {form && <LeadForm {...form} onClose={() => setForm(null)} />}
            {notice && (
                <div
                    role="status"
                    className="fixed right-4 bottom-5 z-50 flex max-w-[calc(100vw-2rem)] items-center gap-3 rounded-xl bg-ink py-3 pr-2 pl-4 text-sm text-white shadow-lg"
                >
                    <CheckCircle2 size={18} className="shrink-0 text-emerald-200" />
                    {notice}
                    {flash?.invoice_id && (
                        <Link
                            className="shrink-0 font-semibold underline"
                            onClick={() => setNotice('')}
                            href={'/invoices/' + flash.invoice_id}
                        >
                            View invoice
                        </Link>
                    )}
                    <button className="p-1" aria-label="Dismiss message" onClick={() => setNotice('')}>
                        <X size={16} />
                    </button>
                </div>
            )}
        </FormContext.Provider>
    );
}
