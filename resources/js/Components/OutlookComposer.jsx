import { useRef, useState } from 'react';
import { Dialog } from './Common';
import { outlook } from './outlook';

const titles = {
    send: 'New message',
    reply: 'Reply',
    forward: 'Forward',
    'update-draft': 'Edit draft',
    'send-draft': 'Send draft',
    'add-attachment': 'Add attachment',
    move: 'Move message',
    'delete-message': 'Delete message',
};

const success = {
    draft: 'Draft saved. You can add attachments before sending.',
    'update-draft': 'Draft updated.',
    'add-attachment': 'File added to the draft.',
    move: 'Message moved.',
    'delete-message': 'Message deleted.',
};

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

function encodeFile(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result.split(',')[1]);
        reader.onerror = () =>
            reject(new Error('Unable to read this file. Choose another file and try again.'));
        reader.readAsDataURL(file);
    });
}

export default function OutlookComposer({
    operation,
    message = {},
    recipient,
    outreach,
    folders,
    onClose,
    onComplete,
}) {
    const editing = operation === 'update-draft';
    const composing = operation === 'send' || editing;
    const writing = composing || operation === 'reply' || operation === 'forward';
    const draftSend = operation === 'send-draft';
    const [to, setTo] = useState(editing ? addresses(message.toRecipients).join(', ') : recipient || '');
    const [subject, setSubject] = useState(message.subject || '');
    const [body, setBody] = useState(editing ? message.body?.content || '' : '');
    const [destination, setDestination] = useState('');
    const [file, setFile] = useState(null);
    const [review, setReview] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const pending = useRef(false);

    const recipients = to
        .split(',')
        .map((email) => email.trim())
        .filter(Boolean);
    const replyTo = addresses(message.replyTo?.length ? message.replyTo : [message.from]);
    const draftHasRecipients = [message.toRecipients, message.ccRecipients, message.bccRecipients].some(
        (list) => addresses(list).length > 0,
    );
    const noRecipient = (operation === 'reply' && !replyTo.length) || (draftSend && !draftHasRecipients);
    const blocked = busy || error?.uncertain || noRecipient;
    const actionLabel =
        {
            'update-draft': 'Save changes',
            'add-attachment': 'Add attachment',
            move: 'Confirm move',
            'delete-message': 'Confirm delete',
        }[operation] || (review || draftSend ? 'Confirm send' : 'Send');

    function close() {
        if (pending.current) return;
        if (dirty && !window.confirm('Discard your unsaved changes?')) return;
        onClose();
    }

    async function submit(event) {
        event.preventDefault();
        if (pending.current || blocked) return;
        const action = event.nativeEvent.submitter?.value || operation;
        setError(null);
        if (writing && !editing && !review && action !== 'draft') {
            setReview(true);
            return;
        }

        pending.current = true;
        setBusy(true);
        try {
            const params = message.id ? { message_id: message.id } : {};
            if (composing) Object.assign(params, { to: recipients, subject, body });
            if (outreach) {
                const { lead_id, contact_id, version } = outreach;
                params.outreach = lead_id ? { lead_id, version } : { contact_id, version };
            }
            if (action === 'reply' || action === 'forward') params.comment = body;
            if (action === 'forward') params.to = recipients;
            if (action === 'move') params.destination_id = destination;
            if (action === 'add-attachment') {
                if (
                    !file ||
                    !file.size ||
                    file.size > 1572864 ||
                    file.name.length > 180 ||
                    /[\\/]/.test(file.name)
                )
                    throw new Error(
                        'Choose a nonempty file up to 1.5 MiB with a name of 180 characters or fewer, without slashes.',
                    );
                params.name = file.name;
                params.content_bytes = await encodeFile(file);
            }
            const { data } = await outlook(action, params);
            const keepOpen = ['update-draft', 'add-attachment', 'reply', 'forward'].includes(action);
            onComplete(
                success[action] || 'Outlook accepted the message for sending.',
                action === 'draft' ? data?.id : keepOpen ? message.id : null,
            );
        } catch (error) {
            setError(error);
            setReview(false);
        } finally {
            pending.current = false;
            setBusy(false);
        }
    }

    return (
        <Dialog title={review ? 'Review message' : titles[operation]} onClose={close}>
            <form
                onSubmit={submit}
                autoComplete="off"
                onChange={() => {
                    if (writing) setDirty(true);
                    if (!error?.uncertain) setError(null);
                }}
            >
                <fieldset className="dialog-body min-w-0 wrap-anywhere" disabled={busy}>
                    {outreach && (
                        <p className="rounded-md bg-amber-50 p-3 text-[13px] text-amber-900">
                            Shared Outlook mailbox · {outreach.name}.{' '}
                            {outreach.email_conflict &&
                                'The current email differs from the original inquiry. '}
                            Confirm the recipient before sending. Resetting CRM data cannot undo an Outlook
                            action.
                        </p>
                    )}
                    {writing && !review ? (
                        <>
                            {operation === 'reply' ? (
                                <Recipients to={replyTo} />
                            ) : (
                                <div>
                                    <label className="label" htmlFor="mail-to">
                                        To
                                    </label>
                                    <input
                                        id="mail-to"
                                        data-focus
                                        className="field"
                                        type="email"
                                        multiple={!outreach}
                                        readOnly={!!outreach}
                                        required={!editing}
                                        value={to}
                                        onChange={(event) => setTo(event.target.value)}
                                        aria-describedby="address-hint"
                                    />
                                    <p id="address-hint" className="mt-1 text-xs text-muted">
                                        {outreach
                                            ? 'Current CRM email. Edit the profile to change it.'
                                            : 'Separate up to 20 addresses with commas.'}
                                    </p>
                                    {editing && <Recipients message={message} to={[]} />}
                                </div>
                            )}
                            {composing ? (
                                <div>
                                    <label className="label" htmlFor="mail-subject">
                                        Subject
                                    </label>
                                    <input
                                        id="mail-subject"
                                        className="field"
                                        value={subject}
                                        required={!editing}
                                        maxLength={255}
                                        onChange={(event) => setSubject(event.target.value)}
                                    />
                                </div>
                            ) : (
                                <p className="font-medium">{subject || '(No subject)'}</p>
                            )}
                            <div>
                                <label className="label" htmlFor="mail-body">
                                    Message{operation === 'forward' && ' (optional)'}
                                </label>
                                <textarea
                                    id="mail-body"
                                    className="field"
                                    rows={7}
                                    maxLength={100000}
                                    required={!editing && operation !== 'forward'}
                                    value={body}
                                    data-focus={operation === 'reply' || undefined}
                                    onChange={(event) => setBody(event.target.value)}
                                />
                                {operation === 'send' && (
                                    <p className="mt-1 text-xs text-muted">
                                        To attach files, save a draft first.
                                    </p>
                                )}
                            </div>
                            {editing && message.body?.wasHtml && (
                                <label className="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-[13px] text-amber-900">
                                    <input type="checkbox" className="mt-1 accent-brand" required />
                                    Convert this draft to plain text. Saving changes removes formatting and
                                    inline images.
                                </label>
                            )}
                        </>
                    ) : (
                        <>
                            <div className="space-y-1 rounded-lg border bg-canvas p-3">
                                <h3 className="font-semibold">{subject || '(No subject)'}</h3>
                                {!review && message.from?.emailAddress?.address && (
                                    <p>
                                        From <bdi>{message.from.emailAddress.address}</bdi>
                                    </p>
                                )}
                                {review ? (
                                    <Recipients to={operation === 'reply' ? replyTo : recipients} />
                                ) : (
                                    <Recipients message={message} />
                                )}
                            </div>
                            {(review || draftSend) && (
                                <>
                                    <div className="max-h-52 overflow-y-auto whitespace-pre-wrap">
                                        {draftSend ? message.body?.content : body}
                                    </div>
                                    {operation === 'forward' && (
                                        <p>The original email and its attachments will be forwarded.</p>
                                    )}
                                    {draftSend && message.hasAttachments && (
                                        <p>This draft includes attachments.</p>
                                    )}
                                    {!noRecipient && (
                                        <p>Send from the shared Outlook mailbox to the recipients above?</p>
                                    )}
                                </>
                            )}
                            {operation === 'move' && (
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
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={folders.loadMore}
                                        >
                                            More folders
                                        </button>
                                    )}
                                </div>
                            )}
                            {operation === 'delete-message' && (
                                <p>Delete this message from the shared mailbox for everyone?</p>
                            )}
                            {operation === 'add-attachment' && (
                                <div>
                                    <label className="label" htmlFor="mail-file">
                                        File to attach (up to 1.5 MiB)
                                    </label>
                                    <input
                                        id="mail-file"
                                        data-focus
                                        type="file"
                                        className="field file:mr-3 file:font-medium file:text-brand"
                                        required
                                        onChange={(event) => setFile(event.target.files[0])}
                                    />
                                </div>
                            )}
                        </>
                    )}
                    {noRecipient && (
                        <p className="error" role="alert">
                            No recipient address is available.{' '}
                            {draftSend ? 'Edit the draft before sending.' : 'Check the sender in Outlook.'}
                        </p>
                    )}
                    {error && (
                        <div role="alert" className="error">
                            <p>{error.message}</p>
                            {Object.values(error.errors || {})
                                .flat()
                                .map((detail, i) => (
                                    <p key={i}>{detail}</p>
                                ))}
                            {error.uncertain && (
                                <p className="font-medium">
                                    This action may already have completed. Check the shared mailbox in
                                    Outlook before trying again.
                                </p>
                            )}
                        </div>
                    )}
                </fieldset>
                <footer className="dialog-footer">
                    <button
                        type="button"
                        className="btn btn-ghost mr-auto"
                        onClick={review ? () => setReview(false) : close}
                        disabled={busy}
                    >
                        {review ? 'Back' : 'Cancel'}
                    </button>
                    <button
                        type="submit"
                        className={operation === 'delete-message' ? 'btn btn-danger' : 'btn btn-primary'}
                        disabled={
                            blocked ||
                            (operation === 'move' && !destination) ||
                            (operation === 'add-attachment' && !file)
                        }
                    >
                        {busy ? 'Working…' : actionLabel}
                    </button>
                    {operation === 'send' && !review && (
                        <button type="submit" value="draft" className="btn" formNoValidate disabled={blocked}>
                            Save draft
                        </button>
                    )}
                </footer>
            </form>
        </Dialog>
    );
}
