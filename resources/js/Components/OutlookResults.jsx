import { usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, MessagesSquare, Paperclip, Search, X } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { outlook } from './outlook';
import { pretty } from './Common';

const empty = { query: '', scope: 'folder', filter: '', sales: '' };
export const initialView = {
    folder: 'inbox',
    ...empty,
    selected: null,
    pages: [null],
    scroll: 0,
    details: null,
};
export const searching = (view) => Boolean(view.query || view.filter || view.sales);

function matches(item, view) {
    if (view.filter === 'unread' && item.isRead !== false) return false;
    if (view.filter === 'files' && !item.hasAttachments) return false;
    const people = [item.from, ...(item.toRecipients || []), ...(item.ccRecipients || [])];
    return [
        item.subject,
        ...people.flatMap((person) => [person?.emailAddress?.name, person?.emailAddress?.address]),
    ].some((value) => value?.toLowerCase().includes(view.query.toLowerCase()));
}

// The query stays in this tab. Ask Outlook for subsequent pages, with bounded work per navigation.
export function useResults(view, version) {
    const [state, setState] = useState({ loading: true, items: [] });
    const [attempt, setAttempt] = useState(0);
    const active = searching(view);
    const folder = active && view.scope === 'mailbox' ? '' : view.folder;
    const cursor = view.pages.at(-1);
    useEffect(() => {
        const controller = new AbortController();
        const { signal } = controller;
        setState({ loading: true, items: [] });
        async function load() {
            let next = cursor;
            const seen = new Set();
            const rows = new Map();
            for (let page = 0; page < (active ? 5 : 1); page++) {
                const response = await outlook(
                    'messages',
                    { ...(folder ? { folder_id: folder } : {}), ...(next ? { cursor: next } : {}) },
                    { signal },
                );
                const items = response.data.value;
                const ids = items.map((item) => item.id);
                if (ids.length && seen.has(ids.join('|')))
                    throw new Error('Outlook repeated this page. Refresh mail.');
                seen.add(ids.join('|'));
                const sales =
                    view.sales && ids.length ? (await outlook('links', { ids }, { signal })).data : [];
                items.forEach((item, index) => {
                    if ((!view.sales || view.sales === sales[index]) && (!active || matches(item, view)))
                        rows.set(item.id, item);
                });
                next = response.cursor;
                if (!next || rows.size >= 20) break;
            }
            if (!signal.aborted) setState({ items: [...rows.values()], cursor: next });
        }
        load().catch((error) => {
            if (!signal.aborted) setState({ error, items: [] });
        });
        return () => controller.abort();
    }, [version, attempt, cursor, folder, view.query, view.filter, view.sales]);
    return { ...state, retry: () => setAttempt((n) => n + 1) };
}

export function SearchMail({ view, patch }) {
    const [text, setText] = useState(view.query);
    useEffect(() => setText(view.query), [view.query]);
    const change = (values) => {
        const next = { ...view, query: text.trim(), ...values };
        const previous = view.before || { pages: view.pages, selected: view.selected, scroll: view.scroll };
        patch(
            searching(next)
                ? { ...next, before: previous, pages: [null], selected: null, scroll: 0 }
                : { ...next, ...previous, before: null },
        );
    };
    const clear = () => {
        setText('');
        change(empty);
    };
    return (
        <form
            className="flex min-w-0 flex-wrap items-center gap-2 border-b bg-canvas/60 px-3 py-2.5"
            role="search"
            aria-label="Search mail"
            onSubmit={(e) => {
                e.preventDefault();
                change({});
            }}
        >
            <div className="relative min-w-0 basis-full sm:basis-44 sm:grow">
                <input
                    className="field h-9 py-1 pr-10"
                    type="search"
                    maxLength={200}
                    aria-label="Search mail"
                    placeholder="Search mail by person or subject"
                    value={text}
                    onChange={(e) => {
                        setText(e.target.value);
                        if (!e.target.value && view.query) change({ query: '' });
                    }}
                />
                <button
                    type="submit"
                    className="icon-btn absolute top-0 right-0 text-brand"
                    aria-label="Run mail search"
                >
                    <Search size={17} />
                </button>
            </div>
            <select
                className="field h-9 min-h-9 w-auto max-w-full grow py-1 text-[13px] sm:grow-0"
                aria-label="Search scope"
                value={view.scope}
                onChange={(e) => change({ scope: e.target.value })}
            >
                <option value="folder">Current folder</option>
                <option value="mailbox">Whole mailbox</option>
            </select>
            <select
                className="field h-9 min-h-9 w-auto max-w-full grow py-1 text-[13px] sm:grow-0"
                aria-label="Message filter"
                value={view.filter}
                onChange={(e) => change({ filter: e.target.value })}
            >
                <option value="">All mail</option>
                <option value="unread">Unread</option>
                <option value="files">Attachments</option>
            </select>
            <select
                className="field h-9 min-h-9 w-auto max-w-full grow py-1 text-[13px] sm:grow-0"
                aria-label="Sales view"
                value={view.sales}
                onChange={(e) => change({ sales: e.target.value })}
            >
                <option value="">All records</option>
                <option value="open">Open deals</option>
                <option value="lead">Leads</option>
                <option value="contact">Contact only</option>
                <option value="unlinked">Unlinked</option>
            </select>
            {searching(view) && (
                <button type="button" className="btn btn-ghost" onClick={clear}>
                    <X size={14} />
                    Clear search
                </button>
            )}
        </form>
    );
}

function Correspondence({ item, view, choose, timezone }) {
    const sent =
        item.isDraft ||
        item.direction === 'outbound' ||
        (item.direction === 'unknown' && view.folder === 'sentitems');
    const who = (person) => person?.emailAddress?.name || person?.emailAddress?.address;
    const peer = sent
        ? (item.toRecipients || []).map(who).filter(Boolean).join(', ') || 'No recipient'
        : who(item.from) || 'Unknown sender';
    const direction = item.isDraft ? 'Draft to' : sent ? 'To' : 'From';
    const subject = item.subject || '(No subject)';
    const date = (sent && item.sentDateTime) || item.receivedDateTime;
    const localDay = { timeZone: timezone, month: 'short', day: 'numeric', year: 'numeric' };
    const today =
        date &&
        new Date(date).toLocaleDateString('en-US', localDay) ===
            new Date().toLocaleDateString('en-US', localDay);
    const short = today
        ? new Date(date).toLocaleTimeString('en-US', {
              hour: 'numeric',
              minute: '2-digit',
              timeZone: timezone,
          })
        : pretty(date, timezone);
    const unread = !sent && item.isRead === false;
    const preview = item.bodyPreview
        ?.split(/(?:^|\n)(?:>{1,}|From:|On .{1,140} wrote:|_{5,}|-{3,}Original Message)/i)[0]
        .trim()
        .slice(0, 125);
    return (
        <button
            type="button"
            className="flex w-full flex-col gap-1 border-l-3 border-l-transparent px-4 py-3 text-left hover:bg-canvas focus-visible:-outline-offset-4 aria-[current=true]:border-l-brand aria-[current=true]:bg-brand-wash"
            aria-label={
                (unread ? 'Unread · ' : '') +
                direction +
                ' ' +
                peer.slice(0, 43) +
                ' · ' +
                subject.slice(0, 70) +
                (item.hasAttachments ? ' · attachment' : '')
            }
            data-mail-row={item.id}
            aria-current={view.selected === item.id ? 'true' : undefined}
            onClick={() => choose(item.id)}
        >
            <span className="flex w-full items-center gap-2 text-xs text-muted">
                {unread && <span className="size-2 shrink-0 rounded-full bg-brand" />}
                <span className="min-w-0 flex-1 truncate">
                    {direction} <span className="font-medium text-ink">{peer}</span>
                </span>
                {item.hasAttachments && <Paperclip size={13} />}
                <time dateTime={date} title={pretty(date, timezone, true)}>
                    {short}
                </time>
            </span>
            <span className={'w-full truncate ' + (unread ? 'font-semibold' : 'font-medium')}>{subject}</span>
            {preview && <span className="line-clamp-2 text-[13px] wrap-anywhere text-muted">{preview}</span>}
        </button>
    );
}

export default function OutlookResults({ view, patch, mail, compose, choose, rememberScroll }) {
    const { timezone } = usePage().props;
    const list = useRef();
    useLayoutEffect(() => {
        if (list.current && !mail.loading) list.current.scrollTop = view.scroll;
    }, [mail.loading, view.selected]);
    const active = searching(view);
    const drafts = view.folder === 'drafts' && !active;
    const groups = new Map();
    mail.items.forEach((item) => {
        const key = item.conversationId ? 't:' + item.conversationId : 'm:' + item.id;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(item);
    });
    const page = (pages) => patch({ pages, selected: null, scroll: 0 });
    return (
        <div className={(view.selected ? 'hidden lg:flex' : 'flex') + ' min-w-0 flex-col lg:border-r'}>
            <header className="flex min-h-12 flex-wrap items-center justify-between gap-1 border-b px-4 py-1.5">
                <h2 className="text-[13px] font-semibold" aria-live="polite">
                    {active && !mail.loading ? mail.items.length + ' results · This page' : 'Messages'}
                </h2>
                {(view.pages.length > 1 || mail.cursor) && (
                    <div className="flex items-center text-xs text-muted">
                        Page {view.pages.length}
                        <button
                            type="button"
                            className="icon-btn"
                            aria-label="Previous page"
                            disabled={view.pages.length === 1 || mail.loading}
                            onClick={() => page(view.pages.slice(0, -1))}
                        >
                            <ChevronLeft size={15} />
                        </button>
                        <button
                            type="button"
                            className="icon-btn"
                            aria-label="Next page"
                            disabled={!mail.cursor || mail.loading}
                            onClick={() => page([...view.pages, mail.cursor])}
                        >
                            <ChevronRight size={15} />
                        </button>
                    </div>
                )}
            </header>
            <div
                className="max-h-[66dvh] divide-y overflow-y-auto"
                ref={list}
                onScroll={(e) => rememberScroll(e.currentTarget.scrollTop)}
            >
                {mail.loading ? (
                    <p role="status" className="p-5 text-muted">
                        {active ? 'Searching mail…' : 'Loading messages…'}
                    </p>
                ) : mail.error ? (
                    <div className="p-4">
                        <p role="alert" className="error">
                            {mail.error.message}
                        </p>
                        <button className="btn" onClick={mail.retry}>
                            Retry
                        </button>
                    </div>
                ) : !mail.items.length ? (
                    <div className="space-y-3 p-6 text-center text-muted">
                        <p>
                            {drafts
                                ? 'No saved drafts'
                                : active
                                  ? 'No matches on this page.'
                                  : 'No messages on this page.'}
                        </p>
                        {drafts && (
                            <button className="btn" type="button" onClick={compose}>
                                New email
                            </button>
                        )}
                        {mail.cursor && (
                            <button className="btn" onClick={() => page([...view.pages, mail.cursor])}>
                                Search next page
                            </button>
                        )}
                    </div>
                ) : (
                    [...groups.entries()].map(([key, items]) => (
                        <div key={key}>
                            {items.length > 1 && (
                                <div className="flex items-center gap-1 bg-canvas px-4 py-1 text-xs text-muted">
                                    <MessagesSquare size={13} />
                                    {items.length} messages in this conversation
                                </div>
                            )}
                            {items.map((item) => (
                                <Correspondence key={item.id} {...{ item, view, choose, timezone }} />
                            ))}
                        </div>
                    ))
                )}
            </div>
        </div>
    );
}
