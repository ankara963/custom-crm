import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarClock, Columns3, List, GripVertical } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Avatar, Stage, pretty } from '@/Components/Common';
import { SalesFilters, Pages, useFilters } from '@/Components/SalesFilters';
import MoveDeal, { MoveDialog, DealReview } from '@/Components/MoveDeal';
import { FollowUpStatus } from '@/Components/FollowUp';
import ActivityPanel from '@/Components/ActivityPanel';

const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
const usd = (cents) => (cents == null ? '—' : money.format(cents / 100));

function NextAction({ deal }) {
    const { lead } = deal;
    const { timezone } = usePage().props;
    const [scheduling, setScheduling] = useState(false);
    return (
        <div className="space-y-1">
            {deal.billing.do_not_contact && (
                <strong className="block text-xs text-red-800">Do not contact</strong>
            )}
            <FollowUpStatus deal={deal} />
            <DealReview deal={deal} onSchedule={() => setScheduling(true)} />
            {scheduling && deal.needs_review && (
                <ActivityPanel lead={lead} action="schedule" onClose={() => setScheduling(false)} />
            )}
            {lead.next_task && !lead.parked_at ? (
                <div className="flex items-start gap-1.5 text-xs text-muted">
                    <CalendarClock size={14} className="mt-0.5 shrink-0" />
                    <span className="min-w-0 wrap-anywhere">
                        {lead.next_task.subject}
                        <span className="mt-0.5 block">
                            {lead.next_task.assignee.name} · {pretty(lead.next_task.due_at, timezone, true)}
                        </span>
                    </span>
                </div>
            ) : (
                !deal.needs_review &&
                !deal.billing.do_not_contact &&
                deal.follow_up_status === 'active' && (
                    <span className="text-xs text-muted">
                        {lead.parked_at ? 'Activities paused' : 'No next action'}
                    </span>
                )
            )}
        </div>
    );
}

function Name({ deal }) {
    const { url } = usePage();
    return (
        <div className="min-w-0 wrap-anywhere">
            <Link
                className="font-semibold hover:text-brand hover:underline"
                draggable={false}
                href={'/deals/' + deal.id + '?return_to=' + encodeURIComponent(url)}
                data-lead-id={deal.lead.id}
            >
                {deal.contact.name}
            </Link>
            <p className="mt-0.5 text-[13px] font-normal text-muted">{deal.service.name}</p>
            {deal.name !== deal.contact.name + ' · ' + deal.service.name && (
                <p className="mt-1 text-xs font-normal text-muted">{deal.name}</p>
            )}
        </div>
    );
}

function WorkStatus({ deal }) {
    const {
        url,
        props: { timezone },
    } = usePage();
    const { invoice, closed_at, gap, completed_at } = deal.billing;
    if (gap) return <p className="text-xs text-amber-900">Billing needs review</p>;
    if (!invoice) return null;
    return (
        <div className="space-y-1 text-xs">
            <p className="text-muted">Closed {pretty(closed_at, timezone)}</p>
            {completed_at && <p className="text-muted">Completed {pretty(completed_at, timezone)}</p>}
            <Link
                className="font-medium text-brand hover:underline"
                href={'/invoices/' + invoice.id + '?return_to=' + encodeURIComponent(url)}
            >
                Balance {usd(invoice.balance_cents)} ↗
            </Link>
            {deal.lead.stage === 'Closed' && (
                <Link
                    className="block font-medium text-brand hover:underline"
                    href={'/deals/' + deal.id + '?return_to=' + encodeURIComponent(url)}
                >
                    View handoff ↗
                </Link>
            )}
        </div>
    );
}

function Amount({ deal }) {
    return (
        <div className="flex flex-wrap items-center gap-1.5 font-medium tabular-nums">
            {deal.current_quote?.declined_at && deal.follow_up_status !== 'declined' ? (
                <span className="text-xs text-muted">Revision needed</span>
            ) : (
                usd(deal.current_quote?.amount_cents)
            )}
            {deal.draft && <span className="pill bg-stone-100 text-muted">Draft</span>}
        </div>
    );
}

function StageTotal({ stage, total }) {
    const { openLeads } = usePage().props;
    return (
        <header className="space-y-2 p-3">
            <div className="flex items-center justify-between gap-2">
                <Stage lead={{ stage }} />
                <span className="text-[13px] font-semibold tabular-nums">{total.count}</span>
            </div>
            <p className="flex flex-wrap items-baseline justify-between gap-1">
                <span className="text-xs text-muted">Quoted value</span>
                <strong className="font-semibold tabular-nums">{usd(total.amount_cents)}</strong>
            </p>
            {stage === 'New lead' && (
                <Link
                    href="/leads?view=open"
                    className="block text-xs font-medium text-brand hover:underline"
                >
                    {openLeads} open {openLeads === 1 ? 'lead' : 'leads'} before conversion ↗
                </Link>
            )}
            {stage === 'Closed' && <p className="text-xs text-muted">Accepted work awaiting completion</p>}
        </header>
    );
}

function Board({ deals, totals }) {
    const active = useRef(null);
    const [over, setOver] = useState('');
    const [move, setMove] = useState(null);
    function drop(event, stage) {
        event.preventDefault();
        setOver('');
        const deal = active.current;
        active.current = null;
        if (!deal?.actions.includes(stage)) return;
        document.querySelector('[data-move="' + deal.id + '"]')?.focus({ preventScroll: true });
        setMove({ deal, stage });
    }
    return (
        <>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {Object.entries(totals).map(([stage, total]) => (
                    <section
                        key={stage}
                        aria-label={stage}
                        data-stage={stage}
                        className={
                            'min-h-36 min-w-0 rounded-xl border pb-2 ' +
                            (over === stage ? 'border-brand bg-emerald-50' : 'bg-[#edf1ef]')
                        }
                        onDragOver={(e) => {
                            if (active.current?.actions.includes(stage)) {
                                e.preventDefault();
                                setOver(stage);
                            }
                        }}
                        onDragLeave={(e) => {
                            if (!e.currentTarget.contains(e.relatedTarget)) setOver('');
                        }}
                        onDrop={(e) => drop(e, stage)}
                    >
                        <StageTotal stage={stage} total={total} />
                        {total.count === 0 && (
                            <p className="mx-2 rounded-lg border border-dashed border-[#cad4d0] py-6 text-center text-xs text-muted">
                                No deals
                            </p>
                        )}
                        {deals
                            .filter((deal) => deal.lead.stage === stage)
                            .map((deal) => (
                                <article
                                    key={deal.id}
                                    aria-label={deal.name}
                                    draggable={deal.actions.length > 0}
                                    onDragStart={(e) => {
                                        if (!deal.actions.length || e.target !== e.currentTarget) return;
                                        active.current = deal;
                                        e.dataTransfer.setData('text/plain', String(deal.id));
                                        e.dataTransfer.effectAllowed = 'move';
                                    }}
                                    onDragEnd={() => {
                                        active.current = null;
                                        setOver('');
                                    }}
                                    className={
                                        'panel mx-2 mb-2 space-y-3 p-3 ' +
                                        (deal.actions.length ? 'cursor-grab active:cursor-grabbing' : '')
                                    }
                                >
                                    <div className="flex items-start justify-between gap-1">
                                        <Name deal={deal} />
                                        {deal.actions.length > 0 && (
                                            <GripVertical
                                                aria-hidden
                                                size={16}
                                                className="mt-0.5 shrink-0 text-muted"
                                            />
                                        )}
                                    </div>
                                    <Amount deal={deal} />
                                    <WorkStatus deal={deal} />
                                    <NextAction deal={deal} />
                                    <div className="flex flex-wrap items-center justify-between gap-1 border-t pt-2.5">
                                        <div className="flex items-center gap-1.5 text-xs">
                                            <Avatar name={deal.lead.owner.name} />
                                            {deal.lead.owner.name}
                                        </div>
                                        <MoveDeal deal={deal} />
                                    </div>
                                </article>
                            ))}
                    </section>
                ))}
            </div>
            {move && <MoveDialog deal={move.deal} target={move.stage} onClose={() => setMove(null)} />}
        </>
    );
}

function DealList({ deals, totals }) {
    return (
        <>
            <div className="panel mb-4 grid grid-cols-2 divide-x sm:grid-cols-4">
                {Object.entries(totals).map(([stage, total]) => (
                    <StageTotal key={stage} stage={stage} total={total} />
                ))}
            </div>
            <div className="panel overflow-hidden">
                <table className="w-full table-fixed text-left">
                    <thead className="table-heading">
                        <tr>
                            <th className="py-3 pl-4 font-medium">Client and service</th>
                            <th className="hidden w-32 font-medium md:table-cell">Stage</th>
                            <th className="hidden w-[12%] font-medium lg:table-cell">Owner</th>
                            <th className="hidden w-[20%] font-medium xl:table-cell">Next action</th>
                            <th className="hidden w-[17%] font-medium sm:table-cell">Quoted value</th>
                            <th className="w-28 sm:w-32">
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {deals.map((deal) => (
                            <tr key={deal.id} className="border-t hover:bg-canvas">
                                <th scope="row" className="space-y-2 px-4 py-3 font-medium">
                                    <Name deal={deal} />
                                    <WorkStatus deal={deal} />
                                    <div className="flex items-center gap-1.5 text-xs lg:hidden">
                                        <span className="md:hidden">
                                            <Stage lead={deal.lead} />
                                        </span>
                                        {deal.lead.owner.name}
                                    </div>
                                    <div className="sm:hidden">
                                        <Amount deal={deal} />
                                    </div>
                                    <div className="xl:hidden">
                                        <NextAction deal={deal} />
                                    </div>
                                </th>
                                <td className="hidden md:table-cell">
                                    <Stage lead={deal.lead} />
                                </td>
                                <td className="hidden lg:table-cell">{deal.lead.owner.name}</td>
                                <td className="hidden pr-2 xl:table-cell">
                                    <NextAction deal={deal} />
                                </td>
                                <td className="hidden sm:table-cell">
                                    <Amount deal={deal} />
                                </td>
                                <td>
                                    <MoveDeal deal={deal} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

export default function Deals({ deals, totals, total, filters, pages }) {
    const {
        url,
        props: { generation, services },
    } = usePage();
    const change = useFilters();
    const board = filters.layout === 'kanban';
    useEffect(() => {
        const key = 'leviosa.move.' + generation;
        const previous = JSON.parse(sessionStorage.getItem(key) ?? 'null');
        if (previous) {
            sessionStorage.removeItem(key);
            if (previous.url === url)
                requestAnimationFrame(() => {
                    window.scrollTo(0, previous.y);
                    document
                        .querySelector('[data-move="' + previous.deal + '"]')
                        ?.focus({ preventScroll: true });
                });
        }
    }, [url, generation]);
    return (
        <>
            <Head title="Deals" />
            <SalesFilters
                title="Deals"
                primary={
                    <Link className="btn" href="/quotes">
                        All quotes
                    </Link>
                }
                total={total}
                filters={filters}
                change={change}
                view={
                    <select
                        className="field w-auto"
                        aria-label="Deal view"
                        value={filters.view}
                        onChange={(e) => change({ view: e.target.value })}
                    >
                        {filters.view === 'parked' && (
                            <option value="parked" hidden>
                                Legacy bookmark
                            </option>
                        )}
                        <option value="all">All deals</option>
                        <option value="progress">Work in progress</option>
                        <option value="review">Needs review</option>
                        <option value="postponed">Postponed</option>
                        <option value="declined">Declined</option>
                        <option value="restricted">Do not contact</option>
                        <option value="closed">Closed work</option>
                        <option value="completed">Completed</option>
                    </select>
                }
            >
                <select
                    className="field w-auto max-w-44"
                    aria-label="Service"
                    value={filters.service || ''}
                    onChange={(e) => change({ service: e.target.value })}
                >
                    <option value="">All services</option>
                    {services.map((item) => (
                        <option value={item.id} key={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
                <div
                    className="inline-flex gap-1 rounded-xl border bg-white p-0.5"
                    role="group"
                    aria-label="Deal layout"
                >
                    <button
                        className="btn btn-ghost aria-pressed:bg-brand/10 aria-pressed:text-brand"
                        aria-pressed={!board}
                        onClick={() => change({ layout: 'list' })}
                    >
                        <List size={16} />
                        List
                    </button>
                    <button
                        className="btn btn-ghost aria-pressed:bg-brand/10 aria-pressed:text-brand"
                        aria-pressed={board}
                        onClick={() => change({ layout: 'kanban' })}
                    >
                        <Columns3 size={16} />
                        Kanban
                    </button>
                </div>
            </SalesFilters>
            {filters.view === 'parked' && (
                <p role="status" className="panel mb-3 p-4">
                    This bookmark shows legacy parked deals. Find parked inquiries in{' '}
                    <Link className="font-medium text-brand underline" href="/leads?view=parked">
                        Leads → Parked
                    </Link>
                    .
                </p>
            )}
            <div className="mb-3 flex flex-wrap items-center gap-2 text-xs text-muted">
                <strong className="font-medium text-ink">Converted inquiries only</strong> · Quoted value
                counts the latest given quote once per deal.
                {filters.q || filters.service || filters.owner || filters.view !== 'all' ? (
                    <Link className="ml-auto text-brand underline" href={'/deals?layout=' + filters.layout}>
                        Clear filters
                    </Link>
                ) : null}
            </div>
            {!total && (
                <p role="status" className="panel mb-3 p-4 text-center text-muted">
                    No matching deals.
                </p>
            )}
            {board ? <Board deals={deals} totals={totals} /> : <DealList deals={deals} totals={totals} />}
            <Pages page={filters.page} pages={pages} change={change} />
        </>
    );
}
