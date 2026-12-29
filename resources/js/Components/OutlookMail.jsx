import { usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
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
import OutlookComposer, { Recipients, addresses } from './OutlookComposer';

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

function MessageList({ folder, selected, onSelect, version }) {
    const { timezone } = usePage().props;
    const [pages, setPages] = useState([undefined]);
    const mail = useMail('messages', { folder_id: folder, cursor: pages.at(-1) }, version);

    function changePage(next) {
        onSelect(null);
        setPages(next);
    }

    return (
        <div className={`${selected ? 'hidden lg:flex' : 'flex'} min-w-0 flex-col lg:border-r`}>
            <header className="flex items-center justify-between gap-2 border-b bg-canvas px-4 py-2">
                <h2 className="font-semibold">Messages</h2>
                <div className="flex items-center gap-1 text-xs text-muted">
                    <span>Page {pages.length}</span>
                    <button
                        type="button"
                        className="icon-btn"
                        aria-label="Previous page"
                        disabled={pages.length === 1 || mail.loading}
                        onClick={() => changePage(pages.slice(0, -1))}
                    >
                        <ChevronLeft size={16} />
                    </button>
                    <button
                        type="button"
                        className="icon-btn"
                        aria-label="Next page"
                        disabled={!mail.cursor || mail.loading}
                        onClick={() => changePage([...pages, mail.cursor])}
                    >
                        <ChevronRight size={16} />
                    </button>
                </div>
            </header>
            <div className="divide-y overflow-y-auto lg:max-h-[62dvh]" key={pages.length}>
                {mail.loading || mail.error ? (
                    <div className="p-5">
                        <ReadStatus read={mail} label="messages" />
                    </div>
                ) : mail.items.length === 0 ? (
                    <p className="p-5 text-muted">No messages on this page.</p>
                ) : (
                    mail.items.map((item) => {
                        const from = item.from?.emailAddress;
                        const correspondent = item.isDraft
                            ? addresses(item.toRecipients).join(', ') || 'No recipient'
                            : from?.name || from?.address || 'Unknown sender';
                        const unread = !item.isDraft && item.isRead === false;
                        return (
                            <button
                                type="button"
                                className="flex w-full flex-col gap-1 border-l-3 border-l-transparent px-4 py-3 text-left hover:bg-canvas focus-visible:-outline-offset-4 aria-[current=true]:border-l-brand aria-[current=true]:bg-[#edf6f0]"
                                key={item.id}
                                aria-current={selected === item.id ? 'true' : undefined}
                                onClick={() => onSelect(item.id)}
                            >
                                <span className="flex w-full items-center gap-2 text-xs text-muted">
                                    {item.isDraft && <span className="font-semibold text-brand">Draft</span>}
                                    {unread && (
                                        <span className="size-2 shrink-0 rounded-full bg-brand">
                                            <span className="sr-only">Unread</span>
                                        </span>
                                    )}
                                    <span className="min-w-0 flex-1 truncate">{correspondent}</span>
                                    {item.hasAttachments && (
                                        <Paperclip size={13} aria-label="Has attachments" />
                                    )}
                                    <span>{pretty(item.receivedDateTime, timezone)}</span>
                                </span>
                                <span
                                    className={
                                        unread
                                            ? 'w-full truncate font-semibold'
                                            : 'w-full truncate font-medium'
                                    }
                                >
                                    {item.subject || '(No subject)'}
                                </span>
                                <span className="line-clamp-2 text-[13px] wrap-anywhere text-muted">
                                    {item.bodyPreview}
                                </span>
                            </button>
                        );
                    })
                )}
            </div>
        </div>
    );
}

function Attachments({ id }) {
    const files = useMail('attachments', { message_id: id });
    const [downloading, setDownloading] = useState();
    const [error, setError] = useState('');

    async function download(file) {
        setDownloading(file.id);
        setError('');
        try {
            const { data } = await outlook('attachment', { message_id: id, attachment_id: file.id });
            if (typeof data?.contentBytes !== 'string')
                throw new Error('Outlook did not return a downloadable file.');
            const bytes = Uint8Array.from(atob(data.contentBytes), (character) => character.charCodeAt(0));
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
            {files.items.map((file) => (
                <button
                    type="button"
                    key={file.id}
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
            ))}
            <ReadStatus read={files} label="attachments" />
            {!files.loading && !files.error && !files.items.length && (
                <span className="text-muted">No files attached.</span>
            )}
            {error && (
                <p className="error" role="alert">
                    {error}
                </p>
            )}
        </section>
    );
}

function MessageReader({ id, onBack, onAction, autoReply }) {
    const { timezone } = usePage().props;
    const read = useMail('message', { message_id: id });
    const message = read.data;
    const from = message?.from?.emailAddress;
    const sender = from?.name || from?.address || 'Unknown sender';
    const heading = useRef(null);
    useEffect(() => {
        if (autoReply && message?.id === id && !message.isDraft) onAction({ operation: 'reply', message });
    }, [autoReply, message, id, onAction]);
    useEffect(() => {
        heading.current?.focus({ preventScroll: true });
        if (heading.current?.getBoundingClientRect().top < 58) {
            heading.current.scrollIntoView({ block: 'start' });
        }
    }, []);

    const actions = message?.isDraft
        ? [
              ['update-draft', PenLine, 'Edit draft'],
              ['add-attachment', Paperclip, 'Add attachment'],
              ['send-draft', Send, 'Send draft'],
          ]
        : [
              ['reply', Reply, 'Reply'],
              ['forward', Forward, 'Forward'],
          ];

    return (
        <article
            className="min-w-0 scroll-mt-36 lg:max-h-[calc(62dvh+53px)] lg:overflow-y-auto"
            ref={heading}
            tabIndex={-1}
            aria-label="Message details"
        >
            <div className="flex flex-wrap items-center gap-1 border-b bg-canvas p-2">
                <button type="button" className="btn btn-ghost lg:hidden" onClick={onBack}>
                    <ArrowLeft size={15} />
                    Back to messages
                </button>
                {message &&
                    [...actions, ['move', FolderInput, 'Move'], ['delete-message', Trash2, 'Delete']].map(
                        ([operation, Icon, label]) => (
                            <button
                                type="button"
                                key={operation}
                                className={
                                    operation === 'delete-message'
                                        ? 'btn btn-ghost text-red-700'
                                        : 'btn btn-ghost text-ink'
                                }
                                onClick={() => onAction({ operation, message })}
                            >
                                <Icon size={15} />
                                {label}
                            </button>
                        ),
                    )}
            </div>
            <div className="flex flex-col gap-5 p-5 wrap-anywhere sm:p-6">
                <ReadStatus read={read} label="message" />
                {message && (
                    <>
                        <h3 className="text-xl font-semibold tracking-tight">
                            {message.isDraft && <span className="pill mr-2">Draft</span>}
                            {message.subject || '(No subject)'}
                        </h3>
                        <div className="flex items-start gap-3">
                            <Avatar name={sender} />
                            <div className="min-w-0 grow text-[13px] text-muted">
                                <div className="mb-1 flex flex-wrap items-baseline justify-between gap-x-2">
                                    <span>
                                        <strong className="font-semibold text-ink">{sender}</strong>{' '}
                                        {from?.name && from.address}
                                    </span>
                                    <time className="text-xs" title={timezone}>
                                        {pretty(message.receivedDateTime, timezone, true)}
                                    </time>
                                </div>
                                <Recipients message={message} />
                            </div>
                        </div>
                        <div className="leading-6 whitespace-pre-wrap">
                            {message.body?.content || '(No message text)'}
                        </div>
                        {(message.hasAttachments || message.isDraft) && <Attachments id={id} />}
                    </>
                )}
            </div>
        </article>
    );
}

export default function OutlookMail({ recipient, outreach, reply }) {
    const folders = useMail('folders');
    const [folder, setFolder] = useState('');
    const [selected, setSelected] = useState(reply);
    const [replyPending, setReplyPending] = useState(!!reply);
    const [version, setVersion] = useState(0);
    const [action, setAction] = useState(recipient ? { operation: 'send', recipient, outreach } : null);
    const [notice, setNotice] = useState('');
    const [syncing, setSyncing] = useState(false);
    const [syncError, setSyncError] = useState('');

    async function syncHistory() {
        setSyncing(true);
        setSyncError('');
        setNotice('');
        try {
            const { data } = await outlook('sync');
            setNotice(
                `History updated. Confirmed ${data.sent} sent ${data.sent === 1 ? 'message' : 'messages'} and linked ${data.received} ${data.received === 1 ? 'reply' : 'replies'}.`,
            );
        } catch (error) {
            setSyncError(error.message);
        } finally {
            setSyncing(false);
        }
    }

    function complete(text, id) {
        setNotice(text);
        setSelected(id);
        setAction(null);
        setVersion((n) => n + 1);
    }

    return (
        <section className="panel min-w-0 overflow-hidden" aria-label="Shared mailbox">
            <div className="flex flex-wrap items-center gap-2 border-b p-3 sm:p-4">
                <select
                    className="field min-h-9 w-auto min-w-28 max-w-full flex-1 py-1.5 sm:max-w-xs"
                    value={folder}
                    aria-label="Mail folder"
                    onChange={(e) => {
                        setFolder(e.target.value);
                        setSelected(null);
                        setNotice('');
                    }}
                >
                    <option value="">All messages</option>
                    {folders.items.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.displayName}
                            {item.unreadItemCount > 0 ? ' (' + item.unreadItemCount + ')' : ''}
                        </option>
                    ))}
                </select>
                <ReadStatus read={folders} label="folders" />
                <button
                    className="btn btn-ghost sm:ml-auto"
                    type="button"
                    disabled={syncing}
                    onClick={syncHistory}
                >
                    {syncing ? 'Syncing history…' : 'Sync history'}
                </button>
                <button
                    type="button"
                    className="icon-btn"
                    aria-label="Refresh messages"
                    title="Refresh messages"
                    onClick={() => {
                        setVersion((n) => n + 1);
                        setNotice('');
                    }}
                >
                    <RefreshCw size={16} />
                </button>
                <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => setAction({ operation: 'send' })}
                >
                    <PenLine size={15} />
                    Compose
                </button>
            </div>
            {syncError && (
                <p role="alert" className="error p-3">
                    {syncError}
                </p>
            )}
            {notice && (
                <div
                    role="status"
                    className="flex items-center justify-between gap-2 border-b bg-emerald-50 px-4 py-1 text-brand"
                >
                    {notice}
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
            <div className="grid lg:min-h-[27rem] lg:grid-cols-[minmax(18rem,34%)_minmax(0,1fr)]">
                <MessageList
                    key={folder}
                    folder={folder}
                    selected={selected}
                    onSelect={setSelected}
                    version={version}
                />
                {selected ? (
                    <MessageReader
                        key={selected + ':' + version}
                        id={selected}
                        onBack={() => setSelected(null)}
                        autoReply={replyPending && selected === reply}
                        onAction={(next) => {
                            setReplyPending(false);
                            setAction(next);
                        }}
                    />
                ) : (
                    <div className="hidden flex-col items-center justify-center gap-2 p-8 text-center text-muted lg:flex">
                        <MailOpen size={28} className="mb-1 text-brand" />
                        <h3 className="text-base font-semibold text-ink">Select a message</h3>
                        <p>Read and respond from the shared mailbox.</p>
                    </div>
                )}
            </div>
            {action && (
                <OutlookComposer
                    {...action}
                    folders={folders}
                    onClose={() => setAction(null)}
                    onComplete={complete}
                />
            )}
        </section>
    );
}
