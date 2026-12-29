import { router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    PanelRight,
    Inbox,
    Files,
    FolderOpen,
    CalendarClock,
    Download,
    FolderInput,
    Forward,
    MailOpen,
    Paperclip,
    PenLine,
    RefreshCw,
    Reply,
    Send,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Avatar, pretty } from './Common';
import { outlook } from './outlook';
import OutlookResults, { initialView, useResults, SearchMail } from './OutlookResults';
import OutlookDetails, { useMessageRecord } from './OutlookDetails';
import { EditFile } from './SampleFiles';
import OutlookComposer, { Recipients } from './OutlookComposer';

function useMail(operation, { folder_id, message_id, cursor } = {}, version) {
    const [result, setResult] = useState({ loading: true, items: [] });
    const [reload, setReload] = useState(0);
    const [more, setMore] = useState();

    useEffect(() => {
        const controller = new AbortController();
        setResult((previous) => ({ loading: true, items: more ? previous.items : [] }));
        const params = {};
        if (folder_id) params.folder_id = folder_id;
        if (message_id) params.message_id = message_id;
        if (operation === 'message') params.with_context = '1';
        if (more || cursor) params.cursor = more || cursor;
        outlook(operation, params, { signal: controller.signal })
            .then(({ data, cursor }) => {
                if (controller.signal.aborted) return;
                setResult((previous) => ({
                    data,
                    cursor,
                    items: [...previous.items, ...(data?.value ?? [])],
                }));
            })
            .catch((error) => {
                if (!controller.signal.aborted)
                    setResult((previous) => ({ ...previous, loading: false, error }));
            });
        return () => controller.abort();
    }, [operation, folder_id, message_id, cursor, version, reload, more]);

    return {
        ...result,
        retry: () => setReload((n) => n + 1),
        loadMore: result.cursor ? () => setMore(result.cursor) : null,
    };
}

function ReadStatus({ read, label }) {
    if (read.loading)
        return (
            <span role="status" className="text-muted">
                Loading {label}…
            </span>
        );
    if (read.error)
        return (
            <div className="flex flex-wrap items-center gap-2">
                <span className="error" role="alert">
                    {read.error.message}
                </span>
                <button type="button" className="btn" onClick={read.retry}>
                    Retry
                </button>
            </div>
        );
    if (read.loadMore)
        return (
            <button type="button" className="btn btn-ghost" onClick={read.loadMore}>
                More {label}
            </button>
        );
}

function Attachments({ id, linked, files }) {
    const { generation } = usePage().props;
    const [save, setSave] = useState();
    const [downloading, setDownloading] = useState();
    const [error, setError] = useState('');

    async function download(file, store = false) {
        setDownloading(file.id);
        setError('');
        try {
            const { data } = await outlook('attachment', { message_id: id, attachment_id: file.id });
            if (typeof data?.contentBytes !== 'string')
                throw new Error('Outlook did not return a downloadable file.');
            const bytes = Uint8Array.from(atob(data.contentBytes), (character) => character.charCodeAt(0));
            if (store) {
                const base = '/contacts/' + linked.contact_id + '/files';
                const response = await fetch(base + '?' + new URLSearchParams({ generation }), {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                });
                if (!response.ok) throw new Error('Cannot access client files. Reopen CRM details.');
                setSave({
                    base,
                    catalog: await response.json(),
                    attachment: new File([bytes], data.name || file.name, { type: data.contentType }),
                });
                return;
            }
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([bytes], { type: 'application/octet-stream' }));
            link.download = (data.name || file.name || 'attachment').replace(
                /[\\/\x00-\x1f\u202a-\u202e\u2066-\u2069]/g,
                '_',
            );
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 30000);
        } catch (error) {
            setError(error.message);
        } finally {
            setDownloading(null);
        }
    }

    return (
        <section className="flex flex-col items-start gap-2 border-t pt-4">
            <h4 className="font-semibold">Attachments</h4>
            {files.map((file) => (
                <div key={file.id} className="flex max-w-full flex-wrap gap-1">
                    <button
                        type="button"
                        className="btn max-w-full py-2 text-left whitespace-normal"
                        disabled={!!downloading}
                        onClick={() => download(file)}
                    >
                        <Download size={15} />
                        <span className="wrap-anywhere">{file.name}</span>
                        <span className="text-xs text-muted">
                            {downloading === file.id ? 'Downloading…' : Math.ceil(file.size / 1024) + ' KB'}
                        </span>
                    </button>
                    {linked?.contact_id && /\.(pdf|jpe?g|png)$/i.test(file.name) && (
                        <button
                            type="button"
                            className="btn"
                            disabled={!!downloading}
                            onClick={() => download(file, true)}
                        >
                            <Files size={14} />
                            Save to client
                        </button>
                    )}
                </div>
            ))}
            {save && (
                <EditFile
                    action="upload"
                    {...save}
                    clientName={linked.name}
                    onClose={() => setSave(null)}
                    onSaved={() => setSave(null)}
                />
            )}
            {!files.length && <span className="text-muted">No files attached.</span>}
            {error && (
                <p className="error" role="alert">
                    {error}
                </p>
            )}
        </section>
    );
}

function MessageReader({ id, onBack, onAction, autoReply, wide, view, patch, refreshLinks }) {
    const { timezone } = usePage().props;
    const read = useMail('message', { message_id: id });
    const message = read.data;
    const from = message?.from?.emailAddress;
    const sender = from?.name || from?.address || 'Unknown sender';
    const outgoing = message?.direction === 'outbound';
    const enabled = message && !message.isDraft && message.direction !== 'unknown';
    const record = useMessageRecord(enabled ? id : null, message?.crm, message?.crm_error);
    const linked = record.data?.linked;
    const restricted = record.data?.blocked || message?.outreach?.blocked;
    const show = enabled && (view.details ?? wide);
    const toggle = useRef();
    const heading = useRef();
    useEffect(() => {
        if (autoReply && message?.id === id && !message.isDraft) onAction({ operation: 'reply', message });
    }, [autoReply, message, id]);
    useEffect(() => {
        heading.current?.focus({ preventScroll: true });
        if (!wide && window.innerWidth < 1024) heading.current?.scrollIntoView({ block: 'start' });
    }, []);
    const close = () => {
        patch({ details: false });
        requestAnimationFrame(() => toggle.current?.focus());
    };
    const actions = message?.isDraft
        ? [
              ['update-draft', PenLine, 'Edit draft'],
              ['add-attachment', Paperclip, 'Add attachment'],
              ['send-draft', Send, 'Send draft'],
          ]
        : [
              ...(!restricted && enabled
                  ? [outgoing ? ['follow-up', Reply, 'Follow up with recipient'] : ['reply', Reply, 'Reply']]
                  : []),
              ['forward', Forward, 'Forward'],
          ];
    return (
        <div
            className={
                show && wide ? 'grid min-w-0 grid-cols-[minmax(0,1fr)_minmax(16rem,31%)] divide-x' : 'min-w-0'
            }
        >
            <article
                ref={heading}
                tabIndex={-1}
                className={
                    (show && !wide ? 'hidden ' : '') +
                    'min-w-0 scroll-mt-16 lg:max-h-[70dvh] lg:overflow-y-auto'
                }
                aria-label="Message details"
            >
                <div className="flex min-h-12 flex-wrap items-center gap-1 border-b px-2 py-1.5">
                    <button type="button" className="btn btn-ghost lg:hidden" onClick={onBack}>
                        <ArrowLeft size={15} />
                        Back to messages
                    </button>
                    {message &&
                        actions.map(([operation, Icon, label]) => (
                            <button
                                key={operation}
                                type="button"
                                className="btn btn-ghost px-2 text-ink"
                                onClick={() => onAction({ operation, message })}
                            >
                                <Icon size={15} />
                                {label}
                            </button>
                        ))}
                    {enabled && (
                        <button
                            ref={toggle}
                            type="button"
                            aria-expanded={!!show}
                            onClick={() => patch({ details: !show })}
                            className={
                                'btn ml-auto px-2 ' +
                                (show ? 'border-brand/20 bg-brand-wash text-brand' : 'btn-ghost')
                            }
                        >
                            <PanelRight size={15} />
                            CRM details
                        </button>
                    )}
                </div>
                <div className="flex flex-col gap-5 p-4 wrap-anywhere sm:p-5">
                    <ReadStatus read={read} label="message" />
                    {message && (
                        <>
                            <h3 className="text-lg leading-snug font-semibold tracking-tight">
                                {message.isDraft && <span className="pill mr-2">Draft</span>}
                                {message.subject || '(No subject)'}
                            </h3>
                            <div className="flex items-start gap-3">
                                <Avatar name={sender} />
                                <div className="min-w-0 grow text-[13px] text-muted">
                                    <div className="mb-1 flex flex-wrap items-baseline justify-between gap-x-2">
                                        <span>
                                            From <strong className="font-semibold text-ink">{sender}</strong>{' '}
                                            {from?.name && from.address}
                                        </span>
                                        <time className="text-xs" title={timezone}>
                                            {pretty(
                                                outgoing ? message.sentDateTime : message.receivedDateTime,
                                                timezone,
                                                true,
                                            )}
                                        </time>
                                    </div>
                                    <Recipients message={message} />
                                </div>
                            </div>
                            {restricted && (
                                <p className="text-sm text-amber-900">
                                    Outreach unavailable. Check the CRM record and contact preferences.
                                </p>
                            )}
                            {enabled && (
                                <p className="text-xs text-muted" role="status">
                                    {record.loading
                                        ? 'Checking CRM link…'
                                        : linked
                                          ? 'Linked to ' + linked.name + ' · ' + linked.label
                                          : record.error
                                            ? 'CRM link unavailable'
                                            : 'Mailbox only'}
                                </p>
                            )}
                            <div className="leading-6 whitespace-pre-wrap">
                                {message.body?.content || '(No message text)'}
                            </div>
                            {(message.hasAttachments || message.isDraft) && (
                                <Attachments id={id} linked={linked} files={message.files ?? []} />
                            )}
                            <footer className="mt-5 flex flex-wrap justify-between border-t pt-2">
                                <button
                                    type="button"
                                    className="btn btn-ghost"
                                    onClick={() => onAction({ operation: 'move', message })}
                                >
                                    <FolderInput size={15} />
                                    Move
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-ghost text-red-700"
                                    onClick={() => onAction({ operation: 'delete-message', message })}
                                >
                                    <Trash2 size={15} />
                                    Delete
                                </button>
                            </footer>
                        </>
                    )}
                </div>
            </article>
            {show && (
                <OutlookDetails
                    message={message}
                    record={record}
                    onBack={close}
                    focus={!wide}
                    onChange={refreshLinks}
                />
            )}
        </div>
    );
}

function Reminders({ version }) {
    const [items, setItems] = useState([]);
    const [error, setError] = useState(false);
    useEffect(() => {
        const controller = new AbortController();
        function refresh() {
            outlook('reminders', {}, { signal: controller.signal })
                .then(({ data }) => {
                    if (!controller.signal.aborted) {
                        setItems(data);
                        setError(false);
                    }
                })
                .catch(() => {
                    if (!controller.signal.aborted) setError(true);
                });
        }
        refresh();
        const timer = setInterval(refresh, 60000);
        return () => {
            controller.abort();
            clearInterval(timer);
        };
    }, [version]);
    async function dismiss(id) {
        try {
            await outlook('dismiss', { id });
            setItems((list) => list.filter((item) => item.id !== id));
        } catch {
            setError(true);
        }
    }
    return (
        <div aria-live="polite">
            {error && (
                <p className="px-4 py-1 text-xs text-muted">
                    Reminders unavailable. Refresh mail to check again.
                </p>
            )}
            {items.map((item) => (
                <div
                    key={item.id}
                    className="flex flex-wrap items-center gap-2 border-b bg-amber-50 px-4 py-1 text-[13px]"
                >
                    <CalendarClock size={16} />
                    <a className="font-semibold underline" href={item.url + '?return_to=/outlook'}>
                        {item.name}
                    </a>
                    {item.state === 'uncertain'
                        ? 'Reply status uncertain. Check Sent Items and sync CRM history.'
                        : 'No matching reply since your email.'}
                    <button className="btn btn-ghost ml-auto" type="button" onClick={() => dismiss(item.id)}>
                        Dismiss reminder
                    </button>
                </div>
            ))}
        </div>
    );
}

function restore(key, reply) {
    let previous;
    try {
        const saved = JSON.parse(sessionStorage.getItem('leviosa.mail'));
        if (saved?.key === key) previous = saved.view;
    } catch {
        /* Storage is optional. */
    }
    if (new URLSearchParams(location.search).get('folder') === 'sent')
        return { ...initialView, folder: 'sentitems' };
    if (reply) return { ...initialView, selected: reply };
    return previous || initialView;
}

const favorites = [
    ['inbox', 'Inbox', Inbox],
    ['sentitems', 'Sent', Send],
    ['drafts', 'Drafts', PenLine],
];
const folderAlias = (name) =>
    ({ inbox: 'inbox', 'sent items': 'sentitems', sent: 'sentitems', drafts: 'drafts' })[name?.toLowerCase()];

export default function OutlookMail({ recipient, outreach, reply, mailbox }) {
    const { auth, timezone, generation } = usePage().props;
    const key = [auth.user.id, mailbox.account, mailbox.session_key, generation].join('.');
    const [view, setView] = useState(() => restore(key, reply));
    const patch = (fields) => setView((previous) => ({ ...previous, ...fields }));
    const [wide, setWide] = useState(() => window.innerWidth >= 1360);
    const [version, setVersion] = useState(0);
    const folders = useMail('folders', {}, version);
    const mail = useResults(view, version);
    const [action, setAction] = useState(recipient ? { operation: 'send', recipient, outreach } : null);
    const [replyPending, setReplyPending] = useState(!!reply);
    const [notice, setNotice] = useState('');
    const [syncing, setSyncing] = useState(false);
    const [syncError, setSyncError] = useState('');
    const [sync, setSync] = useState(mailbox.sync);
    const panel = useRef();
    const selected = view.selected;
    useEffect(() => {
        const query = matchMedia('(min-width: 1360px)');
        const resize = () => {
            setWide(query.matches);
            patch({ details: null });
        };
        query.addEventListener('change', resize);
        return () => query.removeEventListener('change', resize);
    }, []);
    useEffect(() => {
        try {
            sessionStorage.setItem('leviosa.mail', JSON.stringify({ key, view }));
        } catch {
            /* Browsing still works in memory. */
        }
    }, [view, key]);
    useEffect(() => {
        const params = new URLSearchParams(location.search);
        if (['lead', 'contact', 'reply', 'folder'].some((name) => params.has(name))) {
            router.replace({
                url: '/outlook',
                preserveState: true,
                preserveScroll: true,
                props: (props) => ({ ...props, recipient: null, reply: null, outreach: null }),
            });
        }
    }, []);
    async function syncHistory() {
        if (syncing) return;
        setSyncing(true);
        setNotice('');
        setSyncError('');
        try {
            const { data } = await outlook('sync');
            setSync(data.sync);
            setNotice(
                'History updated. Confirmed ' +
                    data.sent +
                    ' sent ' +
                    (data.sent === 1 ? 'message' : 'messages') +
                    ' and linked ' +
                    data.received +
                    ' ' +
                    (data.received === 1 ? 'reply' : 'replies') +
                    '.',
            );
            setVersion((n) => n + 1);
        } catch (error) {
            setSyncError(error.message);
            setSync((previous) => ({ ...previous, failed: true }));
        } finally {
            setSyncing(false);
        }
    }
    function changeFolder(folder) {
        setReplyPending(false);
        setView({ ...initialView, folder });
        setNotice('');
    }
    function choose(id) {
        setReplyPending(false);
        patch({ selected: id, details: null });
        if (!id)
            requestAnimationFrame(() => {
                const buttons = panel.current?.querySelectorAll('[data-mail-row]');
                const previous = Array.from(buttons ?? []).find(
                    (button) => button.dataset.mailRow === selected,
                );
                (previous ?? panel.current?.querySelector('input[type=search]'))?.focus();
            });
    }
    function complete(text, id) {
        setNotice(text);
        setAction(null);
        if (id && (text.includes('Draft saved') || text.includes('File added')))
            setView({ ...initialView, folder: 'drafts', selected: id });
        else if (action?.operation !== 'send') patch({ selected: id || null });
        setVersion((n) => n + 1);
    }
    function compose() {
        setAction({ operation: 'send' });
    }
    const inbox = folders.items.find((item) => folderAlias(item.displayName) === 'inbox');
    const extra = folders.items.filter((item) => !folderAlias(item.displayName));
    const activeExtra = !favorites.some(([id]) => view.folder === id);
    return (
        <section ref={panel} className="panel min-w-0 overflow-hidden" aria-label="Shared mailbox">
            <div className={selected ? 'hidden lg:block' : undefined}>
                <div className="flex flex-wrap items-center gap-2 border-b p-3">
                    <button type="button" className="btn btn-primary" onClick={compose}>
                        <PenLine size={15} />
                        New email
                    </button>
                    <button
                        type="button"
                        className="btn btn-ghost"
                        onClick={() => {
                            setVersion((n) => n + 1);
                            setNotice('');
                        }}
                    >
                        <RefreshCw size={15} />
                        Refresh mail
                    </button>
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 lg:ml-auto">
                        <button type="button" className="btn" disabled={syncing} onClick={syncHistory}>
                            <RefreshCw className={syncing ? 'motion-safe:animate-spin' : ''} size={14} />
                            Sync CRM history
                        </button>
                        <div className="text-xs leading-5 text-muted" role="status">
                            <p>
                                {syncing ? 'Checking linked mail…' : sync?.failed ? 'Sync failed · ' : ''}
                                {sync?.last_success
                                    ? 'Last sync ' + pretty(sync.last_success, timezone, true)
                                    : 'Never synced'}
                            </p>
                            <p>Checks linked sent mail and matched replies.</p>
                        </div>
                    </div>
                </div>
                <Reminders version={version} />
            </div>
            {syncError && (
                <p role="alert" className="error p-3">
                    {syncError}
                </p>
            )}
            {notice && (
                <div
                    role="status"
                    className="flex items-center justify-between gap-2 border-b bg-brand-wash px-4 py-1 text-brand"
                >
                    <span>{notice}</span>
                    <button
                        type="button"
                        className="icon-btn"
                        aria-label="Dismiss"
                        onClick={() => setNotice('')}
                    >
                        <X size={15} />
                    </button>
                </div>
            )}
            <div className={selected ? 'hidden lg:block' : undefined}>
                <div
                    className="flex flex-wrap items-center gap-1 border-b px-3 py-2"
                    role="group"
                    aria-label="Quick access"
                >
                    {favorites.map(([id, label, Icon]) => (
                        <button
                            type="button"
                            key={id}
                            className={
                                'btn px-2.5 ' +
                                (view.folder === id
                                    ? 'border-transparent bg-brand-soft text-brand'
                                    : 'btn-ghost')
                            }
                            aria-pressed={view.folder === id}
                            onClick={() => changeFolder(id)}
                        >
                            <Icon size={15} />
                            {label}
                            {id === 'inbox' && inbox?.unreadItemCount > 0 && (
                                <span className="rounded bg-brand px-1.5 py-0.5 text-xs text-white">
                                    {inbox.unreadItemCount}
                                </span>
                            )}
                        </button>
                    ))}
                    <label className="relative flex min-w-0 items-center gap-1 text-[13px] font-medium text-muted">
                        <FolderOpen className="pointer-events-none absolute left-2" size={15} />
                        <select
                            aria-label="Mail folder"
                            className="min-h-9 w-auto min-w-28 max-w-full rounded-lg border-0 bg-transparent pl-7"
                            value={activeExtra ? view.folder : 'favorites'}
                            onChange={(e) => changeFolder(e.target.value)}
                        >
                            <option value="favorites" disabled>
                                Folders
                            </option>
                            <option value="">All messages</option>
                            {favorites.map(([id, label]) => (
                                <option key={id} value={id}>
                                    {label}
                                </option>
                            ))}
                            {extra.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.displayName}
                                    {item.unreadItemCount > 0 ? ' (' + item.unreadItemCount + ')' : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <ReadStatus read={folders} label="folders" />
                </div>
                <SearchMail view={view} patch={patch} />
            </div>
            <div
                className={
                    'grid ' +
                    (selected || mail.items.length
                        ? 'lg:min-h-[26rem] lg:grid-cols-[minmax(16rem,30%)_minmax(0,1fr)]'
                        : '')
                }
            >
                <OutlookResults
                    {...{ view, patch, mail, compose, choose }}
                    rememberScroll={(scroll) => patch({ scroll })}
                />
                {selected ? (
                    <MessageReader
                        key={selected + ':' + version}
                        id={selected}
                        view={view}
                        patch={patch}
                        wide={wide}
                        refreshLinks={() => {
                            setVersion((n) => n + 1);
                        }}
                        onBack={() => choose(null)}
                        autoReply={replyPending}
                        onAction={(next) => {
                            setReplyPending(false);
                            setAction(next);
                        }}
                    />
                ) : (
                    !!mail.items.length && (
                        <div className="hidden flex-col items-center justify-center gap-2 p-8 text-center text-muted lg:flex">
                            <MailOpen size={28} className="mb-1 text-brand" />
                            <h3 className="text-base font-semibold text-ink">Select a message</h3>
                            <p>Read the email and check its CRM record.</p>
                        </div>
                    )
                )}
            </div>
            {action && (
                <OutlookComposer
                    {...action}
                    folders={folders}
                    mailbox={mailbox}
                    timezone={timezone}
                    onClose={() => setAction(null)}
                    onCheckSent={() => {
                        setAction(null);
                        changeFolder('sentitems');
                    }}
                    onComplete={complete}
                />
            )}
        </section>
    );
}
