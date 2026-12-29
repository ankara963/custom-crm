import { router, usePage } from '@inertiajs/react';
import {
    Search,
    X,
    UserRound,
    Contact,
    Handshake,
    ReceiptText,
    BriefcaseBusiness,
    FileText,
} from 'lucide-react';
import { quoteLabels } from './QuoteVersions';
import { useEffect, useRef, useState } from 'react';

const groups = {
    leads: ['Leads', UserRound],
    contacts: ['Contacts', Contact],
    deals: ['Deals', BriefcaseBusiness],
    quotes: ['Quotes', FileText],
    brokers: ['Brokers', Handshake],
    invoices: ['Invoices', ReceiptText],
};

export default function GlobalSearch() {
    const { url } = usePage();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState([]);
    const [status, setStatus] = useState('');
    const [active, setActive] = useState(0);
    const [expanded, setExpanded] = useState(false);
    const field = useRef();
    const menu = useRef();
    const term = query.trim();
    function reset() {
        setQuery('');
        setExpanded(false);
        setStatus('');
        field.current?.blur();
    }
    useEffect(reset, [url]);
    useEffect(() => {
        function shortcut(event) {
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === 'k' &&
                !document.querySelector('dialog[open]')
            ) {
                event.preventDefault();
                field.current.focus();
                field.current.select();
            }
        }
        window.addEventListener('keydown', shortcut);
        return () => window.removeEventListener('keydown', shortcut);
    }, []);
    useEffect(() => {
        if (!term) return;
        const controller = new AbortController();
        setResults([]);
        setStatus('Searching…');
        setActive(0);
        const delay = setTimeout(async () => {
            try {
                const response = await fetch('/search?q=' + encodeURIComponent(term), {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (controller.signal.aborted) return;
                const matches = Object.keys(groups).flatMap((group) =>
                    (data[group] ?? []).map((row) => ({ ...row, group })),
                );
                setResults(matches);
                setStatus(matches.length ? '' : 'No matching records');
            } catch {
                if (!controller.signal.aborted)
                    setStatus('Search failed. Check your connection and try again.');
            }
        }, 240);
        return () => {
            clearTimeout(delay);
            controller.abort();
        };
    }, [term]);
    const open = expanded && !!term;
    useEffect(() => {
        if (open) menu.current?.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' });
    }, [active, open]);
    function go(item) {
        reset();
        router.get('/' + item.group + '/' + item.id, { return_to: url });
    }
    return (
        <div
            className="relative min-w-0 flex-1 sm:max-w-[440px]"
            onBlur={(e) => {
                if (!e.currentTarget.contains(e.relatedTarget)) setExpanded(false);
            }}
        >
            <Search
                size={17}
                className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted"
            />
            <input
                ref={field}
                role="combobox"
                aria-autocomplete="list"
                aria-expanded={open}
                aria-label="Global search across leads, contacts, deals, quotes, brokers and invoices"
                aria-controls="search-results"
                aria-activedescendant={open && results.length ? 'suggestion-' + active : undefined}
                type="text"
                className="field min-h-9 border-transparent bg-canvas py-1.5 pr-9 pl-9 text-[13px] shadow-none focus:bg-white sm:placeholder:text-transparent"
                autoComplete="off"
                maxLength={120}
                placeholder="Search CRM…"
                title="Search leads, contacts, deals, quotes, brokers and invoices"
                value={query}
                onFocus={() => setExpanded(true)}
                onChange={(e) => {
                    if (e.target.value.trim() !== term) setResults([]);
                    setQuery(e.target.value);
                    setExpanded(true);
                }}
                onKeyDown={(e) => {
                    if (e.key === 'Escape') reset();
                    if (!open || !results.length) return;
                    if (['ArrowUp', 'ArrowDown'].includes(e.key)) {
                        e.preventDefault();
                        setActive(
                            (i) => (i + (e.key === 'ArrowDown' ? 1 : -1) + results.length) % results.length,
                        );
                    }
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        go(results[active]);
                    }
                }}
            />
            {!query && (
                <span
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/2 right-12 left-9 hidden -translate-y-1/2 truncate text-[13px] text-muted sm:block"
                >
                    Find leads, deals, quotes and more…
                </span>
            )}
            {query ? (
                <button
                    className="icon-btn absolute top-1/2 right-0 -translate-y-1/2"
                    aria-label="Clear global search"
                    onClick={reset}
                >
                    <X size={16} />
                </button>
            ) : (
                <kbd className="pointer-events-none absolute top-1/2 right-2 hidden -translate-y-1/2 rounded border bg-white px-1.5 py-0.5 font-sans text-[11px] text-muted sm:block">
                    ⌘ K
                </kbd>
            )}
            {open && (
                <div
                    id="search-results"
                    role="listbox"
                    aria-label="Search results"
                    ref={menu}
                    className="popover fixed! inset-x-3 top-14 max-h-[65vh] overflow-auto md:absolute! md:inset-x-0 md:top-11"
                >
                    {status && (
                        <div className="p-4 text-muted" role="status">
                            {status}
                        </div>
                    )}
                    {results.map((item, i) => {
                        const [label, Icon] = groups[item.group];
                        const hint = item.job
                            ? [item.customer_name, item.job, quoteLabels[item.display_state]].join(' · ')
                            : item.group === 'deals'
                              ? [item.customer_name, item.stage].join(' · ')
                              : item.customer_name ||
                                item.email ||
                                item.phone ||
                                (item.active ? 'Active' : 'Archived');
                        return (
                            <div key={item.group + item.id}>
                                {results[i - 1]?.group !== item.group && (
                                    <div className="eyebrow px-3 pt-3 pb-1">{label}</div>
                                )}
                                <div
                                    role="option"
                                    id={'suggestion-' + i}
                                    aria-selected={i === active}
                                    className="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 aria-selected:bg-emerald-50"
                                    onMouseDown={(e) => e.preventDefault()}
                                    onMouseMove={() => setActive(i)}
                                    onClick={() => go(item)}
                                >
                                    <Icon size={17} className="shrink-0 text-brand" />
                                    <div className="min-w-0">
                                        <div className="truncate font-medium">{item.name}</div>
                                        <div className="text-xs wrap-anywhere text-muted">
                                            {item.group === 'leads' && 'Original inquiry · '}
                                            {hint}
                                            {item.owner &&
                                                ' · ' +
                                                    (item.broker?.name ?? item.source) +
                                                    ' · ' +
                                                    (item.parked_at ? 'Parked' : item.stage)}
                                        </div>
                                    </div>
                                    {item.owner && (
                                        <span className="ml-auto shrink-0 text-xs text-muted">
                                            Owner · {item.owner.name}
                                        </span>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                    {!results.length && (
                        <button
                            className="btn btn-ghost"
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={reset}
                        >
                            Clear search
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
