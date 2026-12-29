import { ArrowLeft, CheckCircle2, File, Paperclip, Send, X } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Dialog } from './Common';
import {
    ContactJobs,
    LinkedRecord,
    NoReplyReminder,
    RecipientSuggestions,
    Templates,
    unresolved,
} from './OutlookComposeTools';
import { outlook } from './outlook';

export function addresses(recipients) {
    return (recipients || []).map((person) => person?.emailAddress?.address).filter(Boolean);
}

export function Recipients({ message = {}, to = addresses(message.toRecipients) }) {
    return [
        ['To', to],
        ['Cc', addresses(message.ccRecipients)],
        ['Bcc', addresses(message.bccRecipients)],
    ].map(
        ([label, list]) =>
            list.length > 0 && (
                <div key={label} className="wrap-anywhere">
                    <span className="font-medium">{label}</span> <bdi>{list.join(', ')}</bdi>
                </div>
            ),
    );
}

function MessageAction({ operation, message, folders, onClose, onComplete }) {
    const move = operation === 'move';
    const [destination, setDestination] = useState('');
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    function close() {
        if (!busy) onClose();
    }
    async function submit(event) {
        event.preventDefault();
        if (busy || error?.uncertain) return;
        setBusy(true);
        try {
            await outlook(operation, {
                message_id: message.id,
                ...(move && { destination_id: destination }),
            });
            onComplete(move ? 'Message moved.' : 'Message deleted.', null);
        } catch (failure) {
            setError(failure);
            setBusy(false);
        }
    }
    return (
        <Dialog title={move ? 'Move message' : 'Delete message'} onClose={close}>
            <form onSubmit={submit}>
                <div className="dialog-body wrap-anywhere">
                    <h3 className="font-semibold">{message.subject || '(No subject)'}</h3>
                    <Recipients message={message} />
                    {move ? (
                        <div>
                            <label className="label" htmlFor="move-to">
                                Move to folder
                            </label>
                            <select
                                id="move-to"
                                data-focus
                                className="field"
                                required
                                value={destination}
                                onChange={(event) => setDestination(event.target.value)}
                            >
                                <option value="">Select a destination</option>
                                {folders.items
                                    .filter((folder) => folder.id !== message.parentFolderId)
                                    .map((folder) => (
                                        <option key={folder.id} value={folder.id}>
                                            {folder.displayName}
                                        </option>
                                    ))}
                            </select>
                            {folders.loading && <p role="status">Loading folders…</p>}
                            {folders.error && (
                                <p className="error" role="alert">
                                    {folders.error.message}{' '}
                                    <button type="button" className="btn" onClick={folders.retry}>
                                        Retry
                                    </button>
                                </p>
                            )}
                            {folders.loadMore && (
                                <button type="button" className="btn btn-ghost" onClick={folders.loadMore}>
                                    More folders
                                </button>
                            )}
                        </div>
                    ) : (
                        <p>Delete this message from the shared mailbox for everyone?</p>
                    )}
                    {error && (
                        <p className="error" role="alert">
                            {error.message}
                        </p>
                    )}
                </div>
                <footer className="dialog-footer">
                    <button className="btn" type="button" onClick={close} disabled={busy}>
                        Cancel
                    </button>
                    <button
                        type="submit"
                        className={move ? 'btn btn-primary' : 'btn btn-danger'}
                        disabled={busy || error?.uncertain || (move && !destination)}
                    >
                        {busy ? 'Working…' : move ? 'Confirm move' : 'Confirm delete'}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

function Drawer({ title, returnLabel = 'Back to mail', onClose, busy, children }) {
    const ref = useRef(null);
    useLayoutEffect(() => {
        const dialog = ref.current;
        const opener = document.activeElement;
        const viewport = window.visualViewport;
        function fit() {
            if (!viewport || viewport.scale !== 1) return;
            dialog.style.height = viewport.height + 'px';
            dialog.style.top = viewport.offsetTop + 'px';
        }
        dialog.showModal();
        fit();
        viewport?.addEventListener('resize', fit);
        viewport?.addEventListener('scroll', fit);
        return () => {
            viewport?.removeEventListener('resize', fit);
            viewport?.removeEventListener('scroll', fit);
            dialog.close();
            if (opener?.isConnected && opener !== document.body) opener.focus({ preventScroll: true });
        };
    }, []);
    useLayoutEffect(() => {
        const dialog = ref.current;
        const focus = dialog.querySelector('[data-focus]') || dialog.querySelector('h2');
        focus.focus({ preventScroll: true });
        dialog.querySelector('[data-scroll]')?.scrollTo(0, 0);
    }, [title]);
    return (
        <dialog
            ref={ref}
            aria-label={title}
            className="fixed inset-0 m-0 ml-auto h-dvh max-h-none w-full max-w-[38rem] overflow-hidden bg-white text-ink shadow-xl open:flex open:flex-col"
            onCancel={(event) => {
                event.preventDefault();
                onClose();
            }}
        >
            <header className="flex shrink-0 flex-wrap items-center justify-between gap-1 border-b px-4 py-2 sm:px-6 sm:py-4">
                <h2 tabIndex={-1} className="text-lg font-semibold tracking-tight outline-none">
                    {title}
                </h2>
                <button type="button" className="btn btn-ghost px-1" onClick={onClose} disabled={busy}>
                    <ArrowLeft size={16} aria-hidden /> {returnLabel}
                </button>
            </header>
            {children}
        </dialog>
    );
}

function encodeFile(file) {
    return new Promise((resolve, reject) => {
        if (!file.size || file.size > 1572864 || file.name.length > 180 || /[\\/]/.test(file.name)) {
            reject(
                new Error(
                    'Choose a nonempty file up to 1.5 MiB with a name of 180 characters or fewer, without slashes.',
                ),
            );
            return;
        }
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result.split(',')[1]);
        reader.onerror = () =>
            reject(new Error('Unable to read this file. Choose another file and try again.'));
        reader.readAsDataURL(file);
    });
}

function FileList({ files }) {
    if (!files?.length) return null;
    return (
        <ul aria-label="Attachments" className="space-y-1">
            {files.map(({ name, size, id }) => (
                <li className="flex items-center gap-2 rounded-md border px-3 py-2 text-[13px]" key={id}>
                    <File size={15} className="shrink-0 text-brand" aria-hidden />
                    <bdi>{name}</bdi>{' '}
                    <span className="ml-auto shrink-0 text-xs text-muted">{size.toLocaleString()} bytes</span>
                </li>
            ))}
        </ul>
    );
}

function values(draft, recipient = '', subject = '') {
    return draft
        ? {
              to: addresses(draft.toRecipients).join(', '),
              subject: draft.subject || '',
              body: draft.body?.content || '',
          }
        : { to: recipient, subject, body: '' };
}

function identity({ version, lead_id, contact_id, deal_id }) {
    return { ...(lead_id ? { lead_id } : { contact_id }), version, ...(deal_id && { deal_id }) };
}

function ConfirmSend({ disabled, onConfirm }) {
    // Don't turn the second click of a double-click on Review into a transmission.
    const [ready, setReady] = useState(false);
    useEffect(() => {
        const timer = setTimeout(() => setReady(true), 500);
        return () => clearTimeout(timer);
    }, []);
    return (
        <button
            type="button"
            className="btn btn-primary aria-disabled:opacity-50"
            disabled={disabled}
            aria-disabled={!ready || !!disabled}
            onPointerDown={(event) => {
                if (!ready) event.preventDefault();
            }}
            onClick={(event) => {
                if (ready && event.detail <= 1) onConfirm();
            }}
        >
            <Send size={15} aria-hidden /> Confirm send
        </button>
    );
}

function Editor({
    operation,
    message = {},
    recipient,
    subject,
    outreach,
    mailbox,
    hint,
    onClose,
    onComplete,
    onCheckSent,
    returnLabel,
    timezone,
}) {
    const [draft, setDraft] = useState(message.isDraft ? message : null);
    const [fields, setFields] = useState(() => values(draft, recipient, subject));
    const [record, setRecord] = useState(outreach);
    const [saved, setSaved] = useState({ fields, record });
    const [savedAt, setSavedAt] = useState('');
    const subjectInput = useRef(null);
    const [file, setFile] = useState(null);
    const [converted, setConverted] = useState(false);
    const [review, setReview] = useState(operation === 'send-draft');
    const [discard, setDiscard] = useState(false);
    const [receipt, setReceipt] = useState(null);
    const attempted = useRef(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [notice, setNotice] = useState('');
    const [reloadId, setReloadId] = useState(null);
    const picker = useRef(null);
    const pending = useRef(false);

    const directAttachment = operation === 'add-attachment';
    const forward = operation === 'forward';
    const replying = operation === 'reply' && !draft;
    const writing = !forward && !replying;
    const contact =
        !draft &&
        !replying &&
        operation === 'send' &&
        !hint &&
        outreach?.contact_id &&
        !outreach.lead_id &&
        !outreach.deal_id
            ? outreach
            : null;
    const mayLink = !draft && !outreach && !recipient && operation === 'send';
    const locked = !!(record || replying || (recipient && !draft));
    const changed =
        fields.to !== saved.fields.to ||
        fields.subject !== saved.fields.subject ||
        fields.body !== saved.fields.body ||
        record?.version !== saved.record?.version ||
        record?.deal_id !== saved.record?.deal_id;
    const addressesTo = fields.to
        .split(',')
        .map((value) => value.trim())
        .filter(Boolean);
    const copies = [...addresses(draft?.ccRecipients), ...addresses(draft?.bccRecipients)];
    const files = forward ? message.files : draft?.files;
    const missingFiles = (forward ? message.hasAttachments : draft?.hasAttachments) && !files?.length;
    const blocked =
        record?.blocked ||
        !mailbox.from ||
        (draft && (!draft.version || draft.sender_conflict)) ||
        missingFiles;
    const needsSave = !!draft && changed;
    const restricted = !!(busy || error?.uncertain || reloadId || blocked);
    const title = discard
        ? 'Discard changes?'
        : receipt
          ? 'Accepted by Outlook'
          : review
            ? 'Review email'
            : directAttachment
              ? 'Add attachment'
              : draft
                ? 'Edit draft'
                : replying
                  ? 'Reply'
                  : forward
                    ? 'Forward'
                    : 'New message';
    const returnId = operation === 'reply' || forward ? message.id : null;

    function close() {
        if (pending.current) return;
        if (discard) return setDiscard(false);
        if (receipt) return onComplete('Accepted by Outlook.', returnId);
        if (!error?.uncertain && (changed || file)) return setDiscard(true);
        finish();
    }

    function finish() {
        if (savedAt && !error?.uncertain)
            return onComplete('Draft saved to shared Drafts.', draft?.id || reloadId);
        onClose({ refresh: attempted.current });
    }

    function selectRecord(next) {
        if (record && (fields.body || fields.subject || file)) {
            setDiscard({ next });
            return;
        }
        setRecord(next);
        change({ to: next?.email || '' });
        if (next) subjectInput.current?.focus();
    }

    function discardChanges() {
        if (discard === true) return finish();
        setRecord(discard.next);
        setFile(null);
        setFields(values(null, discard.next?.email));
        setError(null);
        setDiscard(false);
    }

    function change(patch) {
        setError(null);
        setFields((current) => ({ ...current, ...patch }));
    }

    async function reloadDraft(id) {
        setReloadId(id);
        const { data } = await outlook('message', { message_id: id });
        if (!data?.isDraft || !data.version || data.id !== id)
            throw new Error('Open shared Drafts to check the latest copy.');
        const current = values(data);
        const linked = data.outreach || null;
        setDraft(data);
        setFields(current);
        setRecord(linked);
        setSaved({ fields: current, record: linked });
        setConverted(false);
        setReloadId(null);
        return data;
    }

    async function saveDraft() {
        if (draft && !changed) return draft;
        if (draft?.body?.wasHtml && !converted) throw new Error('Confirm conversion to plain text first.');
        const params = { from: mailbox.from, ...fields, to: addressesTo };
        if (draft) Object.assign(params, { message_id: draft.id, version: draft.version });
        else if (record) params.outreach = identity(record);
        const { data } = await outlook(draft ? 'update-draft' : 'draft', params);
        const id = data?.id || draft?.id;
        if (!id)
            throw Object.assign(new Error('Check shared Drafts for the saved message.'), { uncertain: true });
        setSavedAt(
            new Date().toLocaleTimeString('en-US', {
                hour: 'numeric',
                minute: '2-digit',
                timeZone: timezone,
                timeZoneName: 'short',
            }),
        );
        const current = await reloadDraft(id);
        if (record && !current.outreach) {
            setRecord({ blocked: true });
            throw new Error('The CRM link could not be verified. Check shared Drafts before sending.');
        }
        return current;
    }

    async function run(action) {
        if (pending.current || error?.uncertain || (action !== 'reload' && (blocked || reloadId))) return;
        pending.current = true;
        setBusy(true);
        setError(null);
        setNotice('');
        let draftId = draft?.id;
        try {
            if (action === 'reload') {
                await reloadDraft(reloadId);
                setNotice('Latest shared draft loaded. Review the current version before sending.');
            } else if (action === 'attach') {
                const content = await encodeFile(file);
                const current = await saveDraft();
                draftId = current.id;
                if (current.sender_conflict || current.outreach?.blocked) {
                    throw new Error('The draft changed. Check the sending address and linked recipient.');
                }
                await outlook('add-attachment', {
                    from: mailbox.from,
                    message_id: current.id,
                    version: current.version,
                    name: file.name,
                    content_bytes: content,
                });
                setFile(null);
                if (picker.current) picker.current.value = '';
                if (directAttachment) return onComplete('File added to the draft.', current.id);
                await reloadDraft(current.id);
                setNotice('File added to the shared draft.');
            } else if (action === 'save') {
                await saveDraft();
            } else if (action === 'send' && review) {
                const params = { from: mailbox.from };
                if (draft) Object.assign(params, { message_id: draft.id, version: draft.version });
                else {
                    params.to = addressesTo;
                    if (record) params.outreach = identity(record);
                    if (replying || forward)
                        Object.assign(params, { message_id: message.id, comment: fields.body });
                    else Object.assign(params, { subject: fields.subject, body: fields.body });
                }
                if (record) attempted.current = true;
                const { event_id } = await outlook(draft ? 'send-draft' : operation, params);
                if (event_id) setReceipt(event_id);
                else onComplete('Accepted by Outlook.', returnId);
            }
        } catch (failure) {
            setReview(false);
            if (failure.reason === 'draft_changed' && draftId) {
                setFile(null);
                if (picker.current) picker.current.value = '';
                try {
                    await reloadDraft(draftId);
                    setNotice(
                        'Someone changed the shared draft. We loaded the latest version for a fresh review.',
                    );
                } catch (readError) {
                    setError(readError);
                }
            } else setError(failure);
        } finally {
            pending.current = false;
            setBusy(false);
        }
    }

    function reviewEmail(event) {
        event.preventDefault();
        if (restricted || review || file || needsSave) return;
        if (!addressesTo.length && !copies.length)
            return setError(new Error('Enter a recipient address before review.'));
        if (unresolved(fields.subject + fields.body))
            return setError(new Error('Replace the remaining template fields before review.'));
        setError(null);
        setReview(true);
    }

    const unresolvedDraft = draft && unresolved(fields.subject + fields.body);
    const noRecipient = !addressesTo.length && !copies.length;
    const uploadLabel = draft && !changed ? 'Add attachment' : 'Save to shared Drafts and attach';
    const subjectLine = fields.subject || '(No subject)';

    return (
        <Drawer title={title} returnLabel={returnLabel} onClose={close} busy={busy}>
            {discard ? (
                <div data-scroll className="space-y-5 overflow-y-auto p-5">
                    <p>
                        {discard === true
                            ? 'Closing will discard your unsaved changes. Anything already saved in shared Drafts will stay there.'
                            : 'Switching records clears your current email and selected file so details stay with the correct customer and job.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" data-focus className="btn" onClick={() => setDiscard(false)}>
                            Keep editing
                        </button>
                        <button type="button" className="btn btn-danger" onClick={discardChanges}>
                            Discard changes
                        </button>
                    </div>
                </div>
            ) : receipt ? (
                <>
                    <div data-scroll className="grow space-y-4 overflow-y-auto p-5">
                        <p role="status" className="flex items-start gap-2">
                            <CheckCircle2 size={19} className="shrink-0 text-brand" aria-hidden />
                            Outlook accepted your message. Check Sent Items to verify it was sent.
                        </p>
                        <LinkedRecord record={record} />
                        <NoReplyReminder eventId={receipt} />
                    </div>
                    <footer className="dialog-footer">
                        <button type="button" className="btn btn-primary" onClick={close}>
                            Done
                        </button>
                    </footer>
                </>
            ) : (
                <form autoComplete="off" className="flex min-h-0 grow flex-col" onSubmit={reviewEmail}>
                    <div
                        data-scroll
                        className="min-h-0 grow overflow-y-auto overscroll-contain px-4 py-4 sm:px-6"
                    >
                        <fieldset
                            disabled={
                                busy ||
                                error?.uncertain ||
                                !!reloadId ||
                                draft?.sender_conflict ||
                                record?.blocked
                            }
                            className="min-w-0 space-y-4 wrap-anywhere"
                        >
                            <div className="space-y-1 border-b pb-3 text-[13px]">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold">From</span>
                                    <bdi>{mailbox.from || 'Unavailable'}</bdi>
                                    <span className="pill">Live Outlook</span>
                                </div>
                                {draft?.sender_conflict && (
                                    <p className="error" role="alert">
                                        This draft uses a different sender (
                                        {draft.from?.emailAddress?.address || 'unverified'}). Open Outlook to
                                        review it.
                                    </p>
                                )}
                                <LinkedRecord record={record} />
                                {hint && !draft && <p className="text-muted">{hint}</p>}
                                {contact && !review && (
                                    <ContactJobs
                                        contact={contact}
                                        selected={record}
                                        onChange={selectRecord}
                                    />
                                )}
                            </div>
                            <div>
                                {review || directAttachment || replying ? (
                                    <Recipients message={draft || {}} to={addressesTo} />
                                ) : (
                                    <>
                                        <label className="label" htmlFor="mail-to">
                                            To
                                        </label>
                                        <input
                                            id="mail-to"
                                            className="field"
                                            type="email"
                                            multiple={!locked}
                                            readOnly={locked}
                                            value={fields.to}
                                            required={!copies.length}
                                            data-focus={!locked || undefined}
                                            onChange={(event) => change({ to: event.target.value })}
                                            aria-describedby="address-hint"
                                        />
                                        <div id="address-hint" className="mt-1 text-xs text-muted">
                                            {record
                                                ? 'Current CRM email. Edit the profile to change it.'
                                                : locked
                                                  ? 'Only the selected recipient is included.'
                                                  : 'Separate up to 20 addresses with commas.'}
                                        </div>
                                        {mayLink &&
                                            (record ? (
                                                <button
                                                    type="button"
                                                    className="btn btn-ghost"
                                                    onClick={() => selectRecord(null)}
                                                >
                                                    Use a different recipient
                                                </button>
                                            ) : (
                                                <RecipientSuggestions
                                                    value={fields.to}
                                                    onSelect={selectRecord}
                                                />
                                            ))}
                                        {draft && <Recipients message={draft} to={[]} />}
                                    </>
                                )}
                                {record?.email_conflict && (
                                    <p className="mt-1 text-[13px] text-amber-900">
                                        The current CRM email differs from the original inquiry. Check the
                                        address above.
                                    </p>
                                )}
                                {message.outreach_conflict && !draft && (
                                    <p className="mt-1 text-[13px] text-amber-900">
                                        The Reply-To address differs from the CRM record. This reply stays in
                                        the mailbox only.
                                    </p>
                                )}
                                {record?.blocked && (
                                    <p role="alert" className="error">
                                        Outreach is restricted or the CRM recipient changed. Check the record
                                        before continuing.
                                    </p>
                                )}
                            </div>
                            {review || directAttachment ? (
                                <>
                                    <h3 className="break-words text-base font-semibold">{subjectLine}</h3>
                                    {!directAttachment && (
                                        <>
                                            <p className="leading-6 whitespace-pre-wrap">
                                                {fields.body || '(No message text)'}
                                            </p>
                                            {forward && (
                                                <div className="space-y-2 border-l-2 pl-3">
                                                    <h4 className="font-semibold">
                                                        Original email and attachments will be forwarded
                                                    </h4>
                                                    <p className="whitespace-pre-wrap">
                                                        {message.body?.content}
                                                    </p>
                                                </div>
                                            )}
                                        </>
                                    )}
                                    {unresolvedDraft && (
                                        <p className="error" role="alert">
                                            Replace the remaining template fields before sending.
                                        </p>
                                    )}
                                    {noRecipient && !directAttachment && (
                                        <p className="error" role="alert">
                                            Edit the draft to add a recipient before sending.
                                        </p>
                                    )}
                                </>
                            ) : (
                                <>
                                    {record && writing && (
                                        <Templates
                                            record={record}
                                            templates={mailbox.templates}
                                            onApply={(subject, body) =>
                                                change({
                                                    subject: fields.subject || subject,
                                                    body: [fields.body, body].filter(Boolean).join('\n\n'),
                                                })
                                            }
                                        />
                                    )}
                                    {writing ? (
                                        <div>
                                            <label className="label" htmlFor="mail-subject">
                                                Subject
                                            </label>
                                            <input
                                                id="mail-subject"
                                                ref={subjectInput}
                                                className="field"
                                                type="text"
                                                value={fields.subject}
                                                maxLength={255}
                                                required={!draft}
                                                data-focus={locked || undefined}
                                                onChange={(event) => change({ subject: event.target.value })}
                                            />
                                        </div>
                                    ) : (
                                        <h3 className="font-medium">{subjectLine}</h3>
                                    )}
                                    <div>
                                        <label className="label" htmlFor="mail-body">
                                            Message{forward && ' (optional)'}
                                        </label>
                                        <textarea
                                            id="mail-body"
                                            className="field min-h-32 resize-y"
                                            rows={8}
                                            maxLength={100000}
                                            required={!forward && !draft}
                                            data-focus={replying || undefined}
                                            value={fields.body}
                                            onChange={(event) => change({ body: event.target.value })}
                                        />
                                    </div>
                                    {draft?.body?.wasHtml && (
                                        <label className="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-[13px] text-amber-900">
                                            <input
                                                type="checkbox"
                                                className="mt-1 accent-brand"
                                                checked={converted}
                                                onChange={(event) => setConverted(event.target.checked)}
                                            />
                                            Convert this draft to plain text. Saving edits removes formatting
                                            and inline images.
                                        </label>
                                    )}
                                </>
                            )}
                            <FileList files={files} />
                            {missingFiles && (
                                <p className="error" role="alert">
                                    The file list could not be verified. Reopen this email before sending.
                                </p>
                            )}
                            {!review && !forward && (
                                <div className="space-y-2">
                                    <input
                                        ref={picker}
                                        id="mail-file"
                                        aria-label="File to attach (up to 1.5 MiB)"
                                        type="file"
                                        data-focus={directAttachment || undefined}
                                        className={
                                            directAttachment ? 'field file:mr-2 file:text-brand' : 'hidden'
                                        }
                                        onChange={(event) => {
                                            setError(null);
                                            setFile(event.target.files[0] || null);
                                        }}
                                    />
                                    {!directAttachment && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                className="btn"
                                                onClick={() => picker.current.click()}
                                            >
                                                <Paperclip size={15} aria-hidden /> Attach file
                                            </button>
                                            <span className="text-xs text-muted">Up to 1.5 MiB</span>
                                        </div>
                                    )}
                                    {file && (
                                        <div className="flex flex-wrap items-center justify-between gap-1">
                                            <bdi className="text-[13px]">
                                                {file.name} · {file.size.toLocaleString()} bytes
                                            </bdi>
                                            <button
                                                type="button"
                                                className="icon-btn"
                                                aria-label="Remove selected file"
                                                onClick={() => {
                                                    setFile(null);
                                                    picker.current.value = '';
                                                    setError(null);
                                                }}
                                            >
                                                <X size={16} aria-hidden />
                                            </button>
                                        </div>
                                    )}
                                    <p className="text-xs leading-5 text-muted">
                                        {replying
                                            ? 'Attaching creates a new email in shared Drafts for this recipient, outside the reply thread.'
                                            : draft
                                              ? 'Attached files are saved to the shared draft immediately.'
                                              : 'Attaching saves the email in shared Drafts. Other mailbox users can read and edit it.'}
                                    </p>
                                    {needsSave && !file && (
                                        <p role="status" className="text-[13px]">
                                            Save your changes to shared Drafts before review.
                                        </p>
                                    )}
                                </div>
                            )}
                        </fieldset>
                    </div>
                    <div className="max-h-[25dvh] shrink-0 space-y-1 overflow-y-auto px-4 text-[13px] wrap-anywhere sm:px-6">
                        {!mailbox.from && (
                            <p className="error pb-2" role="alert">
                                The sending address could not be verified. Check mailbox setup.
                            </p>
                        )}
                        {!!draft && !draft.version && (
                            <p className="error pb-2" role="alert">
                                The draft version is unavailable. Reopen the draft.
                            </p>
                        )}
                        {error && (
                            <div role="alert" className="error pb-2">
                                <p>
                                    <strong>{error.uncertain ? 'Status unknown' : 'Failed'}</strong> ·{' '}
                                    {error.message}
                                </p>
                                {Object.values(error.errors || {})
                                    .flat()
                                    .map((detail, i) => (
                                        <p key={i}>{detail}</p>
                                    ))}
                                {error.uncertain && (
                                    <>
                                        <p>Check the shared mailbox in Outlook before trying again.</p>
                                        {onCheckSent ? (
                                            <button type="button" className="btn mt-1" onClick={onCheckSent}>
                                                Check Sent Items
                                            </button>
                                        ) : (
                                            <a
                                                className="btn mt-1"
                                                href="/outlook?folder=sent"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                Check Sent Items
                                            </a>
                                        )}
                                    </>
                                )}
                            </div>
                        )}
                        <div role="status" aria-live="polite" className="text-brand">
                            {busy ? (
                                <p className="pb-2">Working…</p>
                            ) : (
                                <>
                                    {savedAt && <p className="pb-2">Saved to shared Drafts · {savedAt}</p>}
                                    {notice && <p className="pb-2">{notice}</p>}
                                </>
                            )}
                        </div>
                    </div>
                    <footer className="dialog-footer shrink-0 px-3 py-3 sm:px-6">
                        <button
                            type="button"
                            className="btn btn-ghost mr-auto"
                            onClick={close}
                            disabled={busy}
                        >
                            {savedAt || error?.uncertain ? 'Done' : 'Cancel'}
                        </button>
                        {reloadId && !busy ? (
                            <button type="button" className="btn" onClick={() => run('reload')}>
                                Reload shared draft
                            </button>
                        ) : review ? (
                            <>
                                <button
                                    type="button"
                                    className="btn"
                                    onClick={() => setReview(false)}
                                    disabled={busy}
                                >
                                    Edit
                                </button>
                                <ConfirmSend
                                    disabled={restricted || noRecipient || unresolvedDraft}
                                    onConfirm={() => run('send')}
                                />
                            </>
                        ) : file || directAttachment ? (
                            <button
                                className="btn btn-primary"
                                type="button"
                                disabled={restricted || !file}
                                onClick={() => run('attach')}
                            >
                                {uploadLabel}
                            </button>
                        ) : (
                            <>
                                {writing && (
                                    <button
                                        type="button"
                                        className="btn"
                                        onClick={() => run('save')}
                                        disabled={restricted || (draft && !changed)}
                                    >
                                        Save to shared Drafts
                                    </button>
                                )}
                                <button
                                    key="review"
                                    type="submit"
                                    className="btn btn-primary"
                                    disabled={restricted || needsSave}
                                >
                                    Review email
                                </button>
                            </>
                        )}
                    </footer>
                </form>
            )}
        </Drawer>
    );
}

function ReplyTarget({ message, ...props }) {
    const options =
        message.destinations ?? addresses(message.replyTo?.length ? message.replyTo : [message.from]);
    const outbound = message.direction === 'outbound' || props.operation === 'follow-up';
    const pick = options.length > 1 || message.self || message.multiple_reply_to;
    const [index, setIndex] = useState(pick ? null : 0);
    const [result, setResult] = useState(null);
    const [error, setError] = useState('');
    const recipient = options[index];

    useEffect(() => {
        if (!outbound || !recipient) return;
        const controller = new AbortController();
        outlook('follow-up', { message_id: message.id, recipient: index }, { signal: controller.signal })
            .then(({ data }) => {
                if (controller.signal.aborted) return;
                if (data?.recipient !== recipient || !['reply', 'send'].includes(data.operation)) {
                    throw new Error(
                        'Recipients changed. Reopen this message to review the current addresses.',
                    );
                }
                setResult(data);
            })
            .catch((failure) => {
                if (!controller.signal.aborted) setError(failure.message);
            });
        return () => controller.abort();
    }, [index, message.id, outbound, recipient]);

    if (!recipient || (outbound && !result)) {
        return (
            <Drawer
                title={outbound ? 'Follow up with recipient' : 'Reply'}
                onClose={props.onClose}
                returnLabel={props.returnLabel}
            >
                <div data-scroll className="space-y-4 overflow-y-auto p-5 wrap-anywhere">
                    {error || !options.length ? (
                        <p className="error" role="alert">
                            {error || 'No verified recipient address. Check the message in Outlook.'}
                        </p>
                    ) : recipient ? (
                        <p role="status">Checking for a matching reply…</p>
                    ) : (
                        <>
                            <p>
                                {message.self
                                    ? 'This email was addressed to your own mailbox. Choose the address deliberately.'
                                    : 'Choose one recipient. Other recipients will not be copied.'}
                            </p>
                            {options.map((address, i) => (
                                <button
                                    key={address}
                                    data-focus={!i || undefined}
                                    type="button"
                                    className="btn w-full whitespace-normal"
                                    onClick={() => setIndex(i)}
                                >
                                    <bdi>{address}</bdi>
                                </button>
                            ))}
                        </>
                    )}
                </div>
            </Drawer>
        );
    }

    const newEmail = outbound ? result.operation === 'send' : !!pick;
    const link = message.outreach?.blocked
        ? message.outreach
        : outbound
          ? result.outreach
          : message.outreach_conflict
            ? null
            : message.outreach || props.outreach;
    const current = link?.blocked || link?.email?.toLowerCase() === recipient.toLowerCase() ? link : null;
    const hint = newEmail
        ? 'New email to the selected recipient. Copied recipients are excluded.'
        : outbound
          ? 'Replying to the latest matching incoming email in this conversation.'
          : message.replyTo?.length
            ? 'Using the sender’s Reply-To address.'
            : null;
    return (
        <Editor
            {...props}
            operation={newEmail ? 'send' : 'reply'}
            outreach={current}
            recipient={recipient}
            hint={hint}
            subject={result?.subject || message.subject || ''}
            message={{ ...message, id: result?.message_id || message.id }}
            onComplete={(text, id) =>
                props.onComplete(text, id === result?.message_id || !id ? message.id : id)
            }
        />
    );
}

export default function OutlookComposer({ mailbox, ...props }) {
    const [connection, setConnection] = useState(mailbox);
    const [failure, setFailure] = useState('');
    const { operation, message } = props;
    const management = operation === 'move' || operation === 'delete-message';
    useEffect(() => {
        if (mailbox || management) return;
        const controller = new AbortController();
        outlook('check', {}, { signal: controller.signal })
            .then(({ data }) => {
                if (!controller.signal.aborted) setConnection(data);
            })
            .catch((error) => {
                if (!controller.signal.aborted) setFailure(error.message);
            });
        return () => controller.abort();
    }, [mailbox, management]);

    if (management) return <MessageAction {...props} />;
    if (!connection?.connected) {
        return (
            <Drawer title="Outlook" returnLabel={props.returnLabel} onClose={props.onClose}>
                <div data-scroll className="p-5">
                    {connection || failure ? (
                        <p role="alert">
                            {failure ||
                                'The shared mailbox is disconnected. Check Outlook setup to send email.'}
                        </p>
                    ) : (
                        <p role="status">Checking Outlook connection…</p>
                    )}
                </div>
            </Drawer>
        );
    }
    if (operation === 'reply' || operation === 'follow-up')
        return <ReplyTarget {...props} mailbox={connection} />;

    return (
        <Editor
            {...props}
            mailbox={connection}
            subject={operation === 'forward' ? message.subject : ''}
            outreach={operation === 'forward' ? null : message?.isDraft ? message.outreach : props.outreach}
        />
    );
}
