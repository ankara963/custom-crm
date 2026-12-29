import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Bookmark,
    ChevronLeft,
    ChevronRight,
    Columns3,
    Filter,
    Plus,
    Search,
    SearchX,
    Trash2,
    X,
} from 'lucide-react';
import { Avatar, Dialog, FormErrors, Stage } from '@/Components/Common';
import ModuleToolbar from '@/Components/ModuleToolbar';
import { useLeadForm } from '@/Components/Layout';

const sourceNames = { broker: 'Broker referral', direct: 'Direct', unknown: 'Unknown' };
const actionNames = { today: 'Due today', overdue: 'Overdue', none: 'No next action' };
const sortable = { name: 'name', created: 'entered_at', next: 'next_action_date' };
const widths = {
    name: 181,
    contact: 172,
    interest: 128,
    referrer: 112,
    owner: 72,
    next: 129,
    created: 109,
    creator: 100,
    stage: 131,
};

export default function Index({
    leads,
    total,
    hasLeads,
    hasConverted,
    lastPage,
    criteria,
    normalized,
    savedViews,
    views,
    columnLabels,
    defaultColumns,
    sizes,
}) {
    const {
        url,
        props: { staff, services, brokers, timezone, today },
    } = usePage();
    const { openLead } = useLeadForm();
    const [dialog, setDialog] = useState(null);
    const [busy, setBusy] = useState(false);
    const [search, setSearch] = useState(criteria.filters.q ?? '');
    const debounce = useRef(null);
    const { filters, columns, sort, direction, page, per_page: size } = criteria;
    const active = savedViews.find((view) => view.id === criteria.saved);
    const activeFilters = Object.entries(filters).filter(([key]) => key !== 'view' && key !== 'q');
    const createdDate = new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: timezone,
    });
    const directory = { owner: staff, broker: brokers, service: services };

    useEffect(() => () => clearTimeout(debounce.current), []);
    useEffect(() => {
        if (!debounce.current) setSearch(filters.q ?? '');
    }, [url, filters.q]);

    function openDialog(mode) {
        clearTimeout(debounce.current);
        debounce.current = null;
        setDialog(mode);
    }

    function visit(params, replace = false) {
        clearTimeout(debounce.current);
        debounce.current = null;
        setDialog(null);
        router.get('/leads', params, {
            replace,
            preserveState: true,
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    }

    function apply(changes = {}, replace = false) {
        const options = {
            ...filters,
            q: search.trim(),
            saved: criteria.saved,
            sort,
            direction,
            columns: columns.join(','),
            per_page: size,
            ...changes,
        };
        visit(
            Object.fromEntries(Object.entries(options).filter(([, value]) => value != null && value !== '')),
            replace,
        );
    }

    function searchFor(value) {
        setSearch(value);
        clearTimeout(debounce.current);
        debounce.current = setTimeout(() => apply({ q: value.trim() }, true), 250);
    }

    function toggleSort(field) {
        apply({ sort: field, direction: sort === field && direction === 'asc' ? 'desc' : 'asc' });
    }

    function clearFilters() {
        setSearch('');
        visit({ view: filters.view, sort, direction, columns: columns.join(','), per_page: size });
    }

    function clearFilter(key) {
        apply(key === 'source' ? { source: null, broker: null } : { [key]: null });
    }

    const cell = (lead, key) => {
        switch (key) {
            case 'contact':
                return lead.email || lead.phone;
            case 'interest':
                return lead.service;
            case 'referrer':
                return lead.broker || sourceNames[lead.source];
            case 'owner':
            case 'creator':
                return lead[key];
            case 'created':
                return createdDate.format(new Date(lead.entered_at));
            case 'stage':
                return <Stage lead={{ ...lead, parked_at: lead.parked }} />;
            case 'next':
                return lead.parked ? 'Paused' : lead.next_action;
        }
    };

    const leadUrl = (lead) => '/leads/' + lead.id + '?return_to=' + encodeURIComponent(url);
    const options = Object.entries(views).map(([value, label]) => (
        <option key={value} value={value}>
            {label}
        </option>
    ));
    const selection = active ? 'saved-' + active.id : filters.view;
    const showConverted = hasConverted && !filters.q && !activeFilters.length;
    const clear = filters.q || activeFilters.length ? clearFilters : () => visit({ view: 'all' });

    return (
        <>
            <Head title="Leads" />
            <ModuleToolbar
                title="Leads"
                count={total}
                busy={busy}
                primary={
                    <div className="flex flex-wrap items-center gap-2">
                        <Link className="btn" href="/contacts">
                            Contacts
                        </Link>
                        <Link className="btn" href="/brokers">
                            Brokers
                        </Link>
                        <button
                            type="button"
                            className="btn btn-primary"
                            onClick={() => openLead({ full: true })}
                        >
                            <Plus size={16} />
                            Full lead form
                        </button>
                    </div>
                }
                view={
                    <select
                        aria-label="Lead view"
                        className="field min-w-0 max-w-full font-medium"
                        style={{ width: 'auto', maxWidth: 'min(100%, 16rem)' }}
                        value={selection}
                        onChange={(event) => {
                            const next = event.target.value;
                            visit(next.startsWith('saved-') ? { saved: next.slice(6) } : { view: next });
                        }}
                    >
                        <optgroup label="Lead views">{options}</optgroup>
                        {savedViews.length > 0 && (
                            <optgroup label="My saved views">
                                {savedViews.map((view) => (
                                    <option key={view.id} value={'saved-' + view.id}>
                                        {view.name}
                                    </option>
                                ))}
                            </optgroup>
                        )}
                    </select>
                }
                search={
                    <form
                        role="search"
                        className="relative min-w-40 flex-1 sm:max-w-72"
                        onSubmit={(event) => {
                            event.preventDefault();
                            apply();
                        }}
                    >
                        <Search
                            aria-hidden
                            className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted"
                            size={15}
                        />
                        <input
                            className="field"
                            style={{ paddingInline: '2.15rem' }}
                            value={search}
                            onChange={(e) => searchFor(e.target.value)}
                            maxLength={120}
                            aria-label="Search leads"
                            placeholder="Search leads"
                        />
                        {search && (
                            <button
                                type="button"
                                aria-label="Clear lead search"
                                className="absolute top-1/2 right-1 -translate-y-1/2 rounded p-1.5 text-muted hover:bg-canvas"
                                onClick={() => {
                                    setSearch('');
                                    apply({ q: '' });
                                }}
                            >
                                <X size={15} />
                            </button>
                        )}
                    </form>
                }
            >
                <button className="btn" onClick={() => openDialog('filters')}>
                    <Filter size={15} />
                    Filters{activeFilters.length > 0 && ' (' + activeFilters.length + ')'}
                </button>
                <button
                    className="btn"
                    aria-label="Sort leads"
                    title="Sort leads"
                    onClick={() => openDialog('sort')}
                >
                    <ArrowUpDown size={15} />
                    <span className="hidden xl:inline">Sort</span>
                </button>
                <button
                    className="btn"
                    aria-label="Visible columns"
                    title="Visible columns"
                    onClick={() => openDialog('columns')}
                >
                    <Columns3 size={15} />
                    <span className="hidden xl:inline">Columns</span>
                </button>
                <button className="btn" onClick={() => openDialog('save')}>
                    <Bookmark fill={active ? 'currentColor' : 'none'} size={15} />
                    {active ? 'Manage view' : 'Save view'}
                </button>
            </ModuleToolbar>

            {normalized && (
                <p role="status" className="mb-3 text-sm text-amber-800">
                    Some settings were unavailable and have been reset.{' '}
                    <button className="underline" onClick={() => visit({})}>
                        Reset view
                    </button>
                </p>
            )}
            {(activeFilters.length > 0 || filters.q || active) && (
                <div className="mb-3 flex flex-wrap items-center gap-2 text-xs">
                    {active && <span className="text-muted">{views[filters.view]}</span>}
                    {activeFilters.map(([key, value]) => {
                        const label =
                            sourceNames[value] ??
                            actionNames[value] ??
                            directory[key]?.find((item) => item.id === Number(value))?.name;
                        return (
                            <button
                                className="inline-flex max-w-full items-center gap-1.5 rounded-md border border-line bg-white px-2 py-1 text-ink"
                                key={key}
                                onClick={() => clearFilter(key)}
                                aria-label={'Remove ' + key + ' filter'}
                            >
                                <span className="truncate">
                                    <span className="capitalize">{key}</span> · {label}
                                </span>
                                <X size={12} />
                            </button>
                        );
                    })}
                    {(activeFilters.length > 0 || filters.q) && (
                        <button
                            className="px-1 py-1 font-medium text-brand hover:underline"
                            onClick={clearFilters}
                        >
                            Clear filters
                        </button>
                    )}
                </div>
            )}

            <section className="panel @container overflow-hidden" aria-label="Lead results" aria-busy={busy}>
                {leads.length ? (
                    <>
                        <div className="hidden scroll-pr-12 overflow-x-auto @3xl:block">
                            <table
                                className="w-full table-fixed text-left text-sm"
                                style={{
                                    minWidth: columns.reduce(
                                        (n, key) => n + widths[key],
                                        filters.view === 'converted' ? 186 : 44,
                                    ),
                                }}
                            >
                                <colgroup>
                                    {columns.map((key) => (
                                        <col key={key} style={{ width: widths[key] }} />
                                    ))}
                                    {filters.view === 'converted' && <col style={{ width: 142 }} />}
                                    <col style={{ width: 44 }} />
                                </colgroup>
                                <thead className="table-heading border-b">
                                    <tr>
                                        {columns.map((key) => (
                                            <th
                                                key={key}
                                                scope="col"
                                                className="h-10 px-3 first:pl-4 font-medium first:sticky first:left-0 first:bg-slate-50"
                                                aria-sort={
                                                    sort === sortable[key]
                                                        ? direction === 'asc'
                                                            ? 'ascending'
                                                            : 'descending'
                                                        : undefined
                                                }
                                            >
                                                {sortable[key] ? (
                                                    <button
                                                        className="inline-flex items-center gap-1 hover:text-brand"
                                                        onClick={() => toggleSort(sortable[key])}
                                                    >
                                                        {columnLabels[key]}
                                                        {sort === sortable[key] &&
                                                            (direction === 'asc' ? (
                                                                <ArrowUp size={13} />
                                                            ) : (
                                                                <ArrowDown size={13} />
                                                            ))}
                                                    </button>
                                                ) : (
                                                    columnLabels[key]
                                                )}
                                            </th>
                                        ))}
                                        {filters.view === 'converted' && (
                                            <th scope="col" className="font-medium">
                                                Linked records
                                            </th>
                                        )}
                                        <th scope="col" className="sticky right-0 bg-slate-50">
                                            <span className="sr-only">Open</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {leads.map((lead) => (
                                        <tr
                                            key={lead.id}
                                            className="group cursor-pointer bg-white hover:bg-brand-wash focus-within:bg-brand-wash"
                                            onClick={(event) => {
                                                if (
                                                    !event.target.closest('a') &&
                                                    !window.getSelection()?.toString()
                                                ) {
                                                    event.currentTarget.querySelector('a').click();
                                                }
                                            }}
                                        >
                                            {columns.map((key) =>
                                                key === 'name' ? (
                                                    <th
                                                        key={key}
                                                        scope="row"
                                                        className="sticky left-0 h-12 bg-inherit pl-4 pr-2 font-semibold"
                                                    >
                                                        <Link
                                                            href={leadUrl(lead)}
                                                            data-lead-id={lead.id}
                                                            className="flex items-center gap-2.5 rounded-sm text-ink group-hover:text-brand"
                                                            title={lead.name}
                                                        >
                                                            <Avatar name={lead.name} />
                                                            <span className="min-w-0 truncate">
                                                                {lead.name}
                                                                {lead.do_not_contact && (
                                                                    <span className="block text-xs text-red-800">
                                                                        Do not contact
                                                                    </span>
                                                                )}
                                                            </span>
                                                        </Link>
                                                    </th>
                                                ) : (
                                                    <td
                                                        key={key}
                                                        className="h-12 truncate px-3 text-[13px] text-ink/85"
                                                        title={
                                                            key !== 'stage'
                                                                ? cell(lead, key) || undefined
                                                                : undefined
                                                        }
                                                    >
                                                        {cell(lead, key) || (
                                                            <span className="text-muted">—</span>
                                                        )}
                                                        {key === 'next' &&
                                                            !lead.parked &&
                                                            lead.next_action_date && (
                                                                <span
                                                                    className={
                                                                        'block truncate text-xs ' +
                                                                        (lead.next_action_date < today
                                                                            ? 'text-amber-800'
                                                                            : 'text-muted')
                                                                    }
                                                                >
                                                                    {dueDate(lead.next_action_date, today)}
                                                                </span>
                                                            )}
                                                    </td>
                                                ),
                                            )}
                                            {filters.view === 'converted' && (
                                                <td>
                                                    <ConversionLinks lead={lead} url={url} />
                                                </td>
                                            )}
                                            <td className="sticky right-0 bg-inherit pr-2 text-right">
                                                <Link
                                                    tabIndex={-1}
                                                    data-lead-id={lead.id}
                                                    href={leadUrl(lead)}
                                                    aria-label={'Open ' + lead.name}
                                                    className="icon-btn text-muted"
                                                >
                                                    <ChevronRight size={16} />
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <ul className="divide-y divide-line @3xl:hidden">
                            {leads.map((lead) => (
                                <li key={lead.id}>
                                    <Link
                                        data-lead-id={lead.id}
                                        href={leadUrl(lead)}
                                        className="flex items-center gap-3 px-4 py-3 hover:bg-canvas"
                                    >
                                        <div className="min-w-0 flex-1 text-sm">
                                            <h2 className="truncate font-semibold">{lead.name}</h2>
                                            {lead.do_not_contact && (
                                                <span className="text-xs font-semibold text-red-800">
                                                    Do not contact
                                                </span>
                                            )}
                                            {columns.includes('contact') && (
                                                <div className="truncate text-muted">
                                                    {cell(lead, 'contact')}
                                                </div>
                                            )}
                                            <dl className="mt-1 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                                {columns
                                                    .filter((key) => !['name', 'contact'].includes(key))
                                                    .map((key) => (
                                                        <div
                                                            key={key}
                                                            className={key === 'interest' ? 'col-span-2' : ''}
                                                        >
                                                            <dt className="inline text-muted">
                                                                {columnLabels[key]}{' '}
                                                            </dt>
                                                            <dd className="inline [overflow-wrap:anywhere]">
                                                                {cell(lead, key) || '—'}
                                                                {key === 'next' &&
                                                                    !lead.parked &&
                                                                    lead.next_action_date &&
                                                                    ' · ' +
                                                                        dueDate(lead.next_action_date, today)}
                                                            </dd>
                                                        </div>
                                                    ))}
                                            </dl>
                                        </div>
                                        <ChevronRight size={16} className="shrink-0 text-muted" aria-hidden />
                                    </Link>
                                    {filters.view === 'converted' && (
                                        <div className="px-4 pb-3">
                                            <ConversionLinks lead={lead} url={url} />
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </>
                ) : (
                    <div className="flex flex-col items-center px-5 py-14 text-center">
                        <SearchX className="mb-3 text-muted" size={27} />
                        <h2 className="font-semibold">
                            {showConverted
                                ? 'No open leads'
                                : hasLeads
                                  ? 'No leads match this view'
                                  : 'No leads yet'}
                        </h2>
                        <p className="mt-1 mb-5 text-sm text-muted">
                            {showConverted
                                ? 'Converted leads move to Deals. You can also find the customer in Contacts.'
                                : hasLeads
                                  ? 'Try another search or change the filters.'
                                  : 'Create a lead to start tracking an inquiry.'}
                        </p>
                        {showConverted ? (
                            <div className="flex flex-wrap justify-center gap-2">
                                <Link className="btn btn-primary" href="/deals">
                                    View deals
                                </Link>
                                <Link className="btn" href="/contacts">
                                    View contacts
                                </Link>
                                <Link className="btn" href="/leads?view=converted">
                                    Converted leads
                                </Link>
                            </div>
                        ) : hasLeads ? (
                            <button className="btn" onClick={clear}>
                                {filters.q || activeFilters.length ? 'Clear filters' : 'Show all leads'}
                            </button>
                        ) : (
                            <button className="btn btn-primary" onClick={() => openLead({ full: true })}>
                                Full lead form
                            </button>
                        )}
                    </div>
                )}
                {total > 0 && (
                    <footer className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-2 text-xs text-muted">
                        <label className="flex items-center gap-1.5">
                            <select
                                aria-label="Rows per page"
                                value={size}
                                onChange={(event) => apply({ per_page: event.target.value })}
                                className="rounded border border-line bg-white p-1.5 text-ink"
                            >
                                {sizes.map((number) => (
                                    <option key={number}>{number}</option>
                                ))}
                            </select>
                            per page
                        </label>
                        <div className="flex items-center gap-2 tabular-nums">
                            <span>
                                {(page - 1) * size + 1}–{Math.min(page * size, total)} of {total}
                            </span>
                            <button
                                className="icon-btn"
                                disabled={page <= 1 || busy}
                                aria-label="Previous page"
                                onClick={() => apply({ page: page - 1 })}
                            >
                                <ChevronLeft size={16} />
                            </button>
                            <button
                                className="icon-btn"
                                disabled={page >= lastPage || busy}
                                aria-label="Next page"
                                onClick={() => apply({ page: page + 1 })}
                            >
                                <ChevronRight size={16} />
                            </button>
                        </div>
                    </footer>
                )}
            </section>

            {dialog && (
                <ViewDialog
                    key={dialog}
                    mode={dialog}
                    active={active}
                    criteria={criteria}
                    search={search.trim()}
                    views={views}
                    directory={directory}
                    columnLabels={columnLabels}
                    defaultColumns={defaultColumns}
                    onClose={() => setDialog(null)}
                    apply={apply}
                />
            )}
        </>
    );
}

function dueDate(value, today) {
    if (value === today) return 'Today';
    return new Date(value + 'T12:00:00Z').toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
}

function ViewDialog({
    mode,
    active,
    criteria,
    search,
    views,
    directory,
    columnLabels,
    defaultColumns,
    onClose,
    apply,
}) {
    const { generation } = usePage().props;
    const [remove, setRemove] = useState(false);
    const form = useForm({
        filters: { ...criteria.filters, q: search },
        columns: criteria.columns,
        sort: criteria.sort,
        direction: criteria.direction,
        name: active?.name ?? '',
        generation,
    });
    const { filters, columns } = form.data;
    const title = {
        columns: 'Visible columns',
        filters: 'Filter leads',
        sort: 'Sort leads',
        save: active ? 'Manage personal view' : 'Save personal view',
    }[mode];

    function changeFilter(key, value) {
        const next = { ...filters, [key]: value };
        if (key === 'source' && value !== 'broker') next.broker = '';
        if (key === 'view' && value === 'mine') next.owner = '';
        if (key === 'view' && value === 'parked') next.action = '';
        form.setData('filters', next);
    }

    function save(event) {
        event.preventDefault();
        if (mode === 'filters') {
            apply(filters);
        } else if (mode === 'columns') {
            apply({ columns: columns.join(',') });
        } else if (mode === 'sort') {
            apply({ sort: form.data.sort, direction: form.data.direction });
        } else {
            const options = { onSuccess: onClose };
            if (remove) form.delete('/views/' + active.id, options);
            else if (active) form.patch('/views/' + active.id, options);
            else form.post('/views', options);
        }
    }

    function select(key, label, options, placeholder, disabled = false) {
        return (
            <label key={key} className="grid gap-1.5">
                <span className="label">{label}</span>
                <select
                    className="field"
                    value={filters[key] ?? ''}
                    disabled={disabled}
                    onChange={(event) => changeFilter(key, event.target.value)}
                >
                    {placeholder && <option value="">{placeholder}</option>}
                    {Object.entries(options).map(([value, name]) => (
                        <option key={value} value={value}>
                            {name}
                        </option>
                    ))}
                </select>
            </label>
        );
    }
    function names(key) {
        return Object.fromEntries(
            directory[key].map((item) => [item.id, item.name + (item.active ? '' : ' (inactive)')]),
        );
    }

    return (
        <Dialog
            title={remove ? 'Remove personal view?' : title}
            onClose={() => !form.processing && onClose()}
        >
            <form onSubmit={save}>
                <div className="dialog-body">
                    {mode === 'filters' && (
                        <div className="grid gap-4">
                            {select('view', 'Base view', views)}
                            {select(
                                'owner',
                                'Owner',
                                names('owner'),
                                filters.view === 'mine' ? 'Me' : 'Any owner',
                                filters.view === 'mine',
                            )}
                            {select('service', 'Interest', names('service'), 'Any service')}
                            {select('source', 'Source', sourceNames, 'Any source')}
                            {select(
                                'broker',
                                'Referred by',
                                names('broker'),
                                'Any broker',
                                !!filters.source && filters.source !== 'broker',
                            )}
                            {select(
                                'action',
                                'Next action',
                                actionNames,
                                'Any next action',
                                filters.view === 'parked',
                            )}
                        </div>
                    )}
                    {mode === 'columns' && (
                        <div className="grid gap-1">
                            {Object.entries(columnLabels).map(([key, label]) => (
                                <label
                                    key={key}
                                    className="flex cursor-pointer items-center gap-2.5 rounded-md py-2 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-brand"
                                        checked={columns.includes(key)}
                                        disabled={key === 'name'}
                                        onChange={(event) =>
                                            form.setData(
                                                'columns',
                                                Object.keys(columnLabels).filter((value) =>
                                                    value === key
                                                        ? event.target.checked
                                                        : columns.includes(value),
                                                ),
                                            )
                                        }
                                    />
                                    {label}
                                </label>
                            ))}
                            <button
                                type="button"
                                className="mt-2 justify-self-start text-sm font-medium text-brand hover:underline"
                                onClick={() => form.setData('columns', defaultColumns)}
                            >
                                Restore default columns
                            </button>
                        </div>
                    )}
                    {mode === 'sort' && (
                        <div className="grid gap-4">
                            <label className="grid gap-1.5">
                                <span className="label">Sort by</span>
                                <select
                                    className="field"
                                    value={form.data.sort}
                                    onChange={(event) => form.setData('sort', event.target.value)}
                                >
                                    <option value="entered_at">Created date</option>
                                    <option value="name">Lead name</option>
                                    <option value="next_action_date">Next action date</option>
                                </select>
                            </label>
                            <label className="grid gap-1.5">
                                <span className="label">Order</span>
                                <select
                                    className="field"
                                    value={form.data.direction}
                                    onChange={(event) => form.setData('direction', event.target.value)}
                                >
                                    <option value="asc">
                                        {form.data.sort === 'name' ? 'A to Z' : 'Earliest first'}
                                    </option>
                                    <option value="desc">
                                        {form.data.sort === 'name' ? 'Z to A' : 'Latest first'}
                                    </option>
                                </select>
                            </label>
                        </div>
                    )}
                    {mode === 'save' &&
                        (remove ? (
                            <p className="text-sm">
                                Removing “{form.data.name}” deletes your saved filters and columns for this
                                view. All leads will stay in the CRM.
                            </p>
                        ) : (
                            <div className="grid gap-4">
                                <label className="grid gap-1.5">
                                    <span className="label">View name</span>
                                    <input
                                        data-focus
                                        name="name"
                                        className="field"
                                        maxLength={60}
                                        required
                                        value={form.data.name}
                                        onChange={(event) => form.setData('name', event.target.value)}
                                    />
                                </label>
                                <p className="text-sm text-muted">
                                    Only you can see this view. It saves your current filters, search, sorting
                                    and visible columns.
                                </p>
                                {active && (
                                    <button
                                        className="inline-flex items-center gap-2 justify-self-start text-sm font-medium text-red-700 hover:underline"
                                        type="button"
                                        onClick={() => setRemove(true)}
                                    >
                                        <Trash2 size={14} />
                                        Remove view
                                    </button>
                                )}
                            </div>
                        ))}
                    <FormErrors errors={form.errors} />
                </div>
                <div className="dialog-footer flex-wrap">
                    <button
                        type="button"
                        disabled={form.processing}
                        className="btn btn-ghost"
                        onClick={() => (remove ? setRemove(false) : onClose())}
                    >
                        Cancel
                    </button>
                    {mode === 'save' && active && !remove && (
                        <button
                            type="button"
                            onClick={() => form.post('/views', { onSuccess: onClose })}
                            disabled={
                                form.processing ||
                                !form.data.name.trim() ||
                                active.name === form.data.name.trim()
                            }
                            className="btn"
                        >
                            Save as new
                        </button>
                    )}
                    <button
                        type="submit"
                        className={'btn ' + (remove ? 'btn-danger' : 'btn-primary')}
                        disabled={form.processing}
                    >
                        {remove
                            ? 'Remove view'
                            : mode === 'save'
                              ? active
                                  ? 'Update view'
                                  : 'Save view'
                              : 'Apply'}
                    </button>
                </div>
            </form>
        </Dialog>
    );
}

function ConversionLinks({ lead, url }) {
    const back = '?return_to=' + encodeURIComponent(url);
    return (
        <div className="flex gap-3 text-[13px] font-medium text-brand">
            {lead.contact_id && (
                <Link className="hover:underline" href={'/contacts/' + lead.contact_id + back}>
                    Contact
                </Link>
            )}
            {lead.deal_id && (
                <Link className="hover:underline" href={'/deals/' + lead.deal_id + back}>
                    Deal
                </Link>
            )}
        </div>
    );
}
