import { useForm, usePage } from '@inertiajs/react';
import { FileText, Plus, ShieldCheck, Search, Upload } from 'lucide-react';
import InvoiceDownload from './InvoiceDownload';
import { useEffect, useRef, useState } from 'react';
import { Dialog, FormErrors, pretty } from './Common';
import { requestKey } from './LeadForm';

const sizes = (bytes) =>
    bytes < 1024
        ? bytes + ' B'
        : bytes < 1048576
          ? Math.ceil(bytes / 1024) + ' KB'
          : (bytes / 1048576).toFixed(1) + ' MB';
const displayLimit = (kb) => (kb % 1024 === 0 ? kb / 1024 + ' MB' : kb.toLocaleString('en-US') + ' KB');

const buttons = {
    add: ['Add sample file', 'Link sample'],
    upload: ['Upload a document', 'Upload file'],
    evidence: ['Link signed agreement', 'Link evidence'],
    edit: ['Change category', 'Save category'],
    remove: ['Remove sample link', 'Remove link'],
};

export function EditFile({ action, file, base, dealId, catalog, onClose, onSaved, attachment, clientName }) {
    const { generation } = usePage().props;
    const upload = action === 'upload';
    const add = action === 'add' || upload;
    const remove = action === 'remove';
    const evidence = action === 'evidence';
    const [title, submitText] = buttons[action];
    const jobFor = (id) => catalog.jobs.find((job) => job.id === Number(id));
    const existing = jobFor(file?.deal_id);
    const ref = useRef(null);
    const form = useForm({
        generation,
        request_key: requestKey(),
        ...(upload
            ? { document: attachment ?? null, deal_id: dealId ?? '', category: '', quote_id: '' }
            : evidence
              ? {
                    version: file.version,
                    quote_id: existing.accepted_quote_id,
                    signature_id: existing.signature.id,
                }
              : add
                ? { template: '', deal_id: dealId ?? '', category: '' }
                : remove
                  ? { version: file.version, confirmed: true }
                  : { version: file.version, category: file.category }),
    });
    const job = jobFor(form.data.deal_id);
    const agreement = upload && form.data.category === 'agreement';
    const tooLarge = upload && form.data.document?.size > catalog.max_kb * 1024;
    const path =
        base +
        (upload || file?.source === 'upload' ? '/uploads' : '') +
        (add ? '' : '/' + file.id) +
        (evidence ? '/evidence' : '');
    const submit = (event) => {
        event.preventDefault();
        if (form.processing || tooLarge) return;
        form.submit(add ? 'post' : remove ? 'delete' : 'patch', path, {
            preserveScroll: true,
            onSuccess: onSaved,
            onError: () =>
                requestAnimationFrame(() =>
                    ref.current?.querySelector('[aria-invalid="true"], [role=alert]')?.focus(),
                ),
            onHttpException: (response) => {
                if (upload && response.status === 413) {
                    form.setError(
                        'document',
                        'The server rejected the upload size. Choose a smaller file and try again.',
                    );
                    return false;
                }
            },
            onNetworkError: () => {
                form.setError('sample', 'Check your connection and retry with these same details.');
                return false;
            },
        });
    };
    const close = () => {
        if (!form.processing && (!form.isDirty || confirm('Discard the unsaved filing changes?'))) onClose();
    };
    return (
        <Dialog title={title} onClose={close}>
            <form ref={ref} onSubmit={submit}>
                <div className="dialog-body">
                    {upload && (
                        <label className="block">
                            <span className="label">Document</span>
                            {attachment && (
                                <span className="block text-sm font-semibold text-brand">
                                    Save to {clientName}
                                </span>
                            )}
                            {attachment ? (
                                <strong className="block wrap-anywhere">
                                    {attachment.name} · {sizes(attachment.size)}
                                </strong>
                            ) : (
                                <input
                                    type="file"
                                    data-focus
                                    required
                                    accept=".pdf,.jpeg,.jpg,.png"
                                    className="field file:mr-3 file:font-medium file:text-brand"
                                    aria-invalid={tooLarge || !!form.errors.document}
                                    onChange={(e) => {
                                        form.clearErrors('document');
                                        form.setData('document', e.target.files[0] ?? null);
                                    }}
                                />
                            )}
                            <span className="mt-2 block text-xs text-muted">
                                Private upload · PDF, JPEG or PNG up to {displayLimit(catalog.max_kb)}.{' '}
                                {!attachment && 'Use fictional documents during testing.'}
                            </span>
                            {tooLarge && (
                                <span className="error" role="alert">
                                    Choose a smaller document.
                                </span>
                            )}
                        </label>
                    )}
                    {action === 'add' && (
                        <>
                            <p className="muted">
                                Choose a fictional placeholder from the demo catalog. No document will be
                                uploaded.
                            </p>
                            <label className="block">
                                <span className="label">Sample template</span>
                                <select
                                    data-focus
                                    required
                                    className="field"
                                    value={form.data.template}
                                    aria-invalid={!!form.errors.template}
                                    onChange={(e) =>
                                        form.setData({
                                            ...form.data,
                                            template: e.target.value,
                                            category: catalog.templates[e.target.value]?.category ?? '',
                                        })
                                    }
                                >
                                    <option value="">Choose a sample</option>
                                    {Object.entries(catalog.templates).map(([value, template]) => (
                                        <option key={value} value={value}>
                                            {template.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </>
                    )}
                    {add && !dealId && (
                        <label className="block">
                            <span className="label">Link to</span>
                            <select
                                className="field"
                                value={form.data.deal_id}
                                aria-invalid={!!form.errors.deal_id}
                                onChange={(e) =>
                                    form.setData({
                                        ...form.data,
                                        deal_id: e.target.value,
                                        ...(upload ? { quote_id: '' } : {}),
                                    })
                                }
                            >
                                <option value="">Contact only</option>
                                {catalog.jobs.map((job) => (
                                    <option key={job.id} value={job.id}>
                                        {job.name} · #{job.id}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {file && <strong className="wrap-anywhere">{file.name}</strong>}
                    {evidence ? (
                        <p className="wrap-anywhere">
                            Confirm this is the signed agreement for {existing.name}, quote version{' '}
                            {existing.quotes.find((q) => q.id === existing.accepted_quote_id)?.version}.
                            Linking it to the recorded signature locks its category and leaves billing
                            unchanged.
                        </p>
                    ) : remove ? (
                        <p>
                            Remove this fictional file link from the record? The agreement status and billing
                            history will stay unchanged.
                        </p>
                    ) : (
                        <label className="block">
                            <span className="label">File category</span>
                            <select
                                required
                                data-focus={!add ? true : undefined}
                                className="field"
                                value={form.data.category}
                                aria-invalid={!!form.errors.category}
                                onChange={(e) =>
                                    form.setData({
                                        ...form.data,
                                        category: e.target.value,
                                        ...(upload ? { quote_id: '' } : {}),
                                    })
                                }
                            >
                                <option value="">Choose a category</option>
                                {Object.entries(catalog.categories).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {agreement && (
                        <div>
                            {job?.quotes.length > 0 && (
                                <label className="block">
                                    <span className="label">Quote version (optional)</span>
                                    <select
                                        className="field"
                                        value={form.data.quote_id}
                                        onChange={(event) => form.setData('quote_id', event.target.value)}
                                    >
                                        <option value="">No quote selected</option>
                                        {job.quotes.map((quote) => (
                                            <option key={quote.id} value={quote.id}>
                                                Version {quote.version}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <p className="mt-2 text-[13px] text-muted">
                                Uploading does not record a signature.{' '}
                                {job
                                    ? 'Record the signature on the job, then link the signed document as evidence.'
                                    : 'Choose a job if this agreement will serve as evidence.'}
                            </p>
                        </div>
                    )}
                    {form.progress && <p role="status">Uploading… {form.progress.percentage}%</p>}
                    <FormErrors errors={form.errors} />
                </div>
                <footer className="dialog-footer">
                    <button
                        type="button"
                        data-focus={remove ? true : undefined}
                        className="btn"
                        onClick={close}
                    >
                        Cancel
                    </button>
                    <button
                        className={'btn ' + (remove ? 'text-red-800' : 'btn-primary')}
                        disabled={
                            form.processing || tooLarge || !!form.errors.version || !!form.errors.generation
                        }
                    >
                        {submitText}
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

export default function SampleFiles({ contactId, dealId = null }) {
    const {
        props: { auth, generation, timezone, deal, invoices },
    } = usePage();
    const [editing, setEditing] = useState(null);
    const [result, setResult] = useState(null);
    const [query, setQuery] = useState('');
    const [retry, setRetry] = useState(0);
    const base = '/contacts/' + contactId + '/files';
    const params = new URLSearchParams({ generation });
    if (dealId) params.set('deal_id', dealId);
    const url = base + '?' + params;
    const scope = [url, auth.user.id, auth.user.role].join('|');
    const catalog = result?.scope === scope ? result.catalog : null;
    const refresh = () => setRetry((n) => n + 1);
    useEffect(() => {
        if (!contactId) return;
        const controller = new AbortController();
        fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal })
            .then((response) => {
                if (!response.ok) throw new Error();
                return response.json();
            })
            .then((catalog) => {
                if (!controller.signal.aborted) setResult({ scope, catalog });
            })
            .catch(() => {
                if (!controller.signal.aborted) setResult({ scope, catalog: { error: true } });
            });
        return () => controller.abort();
    }, [url, scope, retry, contactId, deal?.billing?.invoice?.id, deal?.billing?.signed, invoices?.length]);

    if (!contactId) return null;
    const linkedJob = (file) => catalog.jobs.find((job) => job.id === file.deal_id)?.name ?? 'Contact only';
    const visible =
        catalog?.files?.filter((file) =>
            [file.name, catalog.categories[file.category], linkedJob(file)]
                .join(' ')
                .toLowerCase()
                .includes(query.trim().toLowerCase()),
        ) ?? [];
    return (
        <section
            aria-label="Client documents and sample files"
            className="panel scroll-mt-20 divide-y"
            id="files"
            tabIndex={-1}
        >
            <header className="flex flex-wrap items-center gap-3 px-5 py-4">
                <h2 className="mr-auto text-base font-semibold">
                    Files{' '}
                    {catalog?.files && (
                        <span className="ml-1 text-sm font-normal text-muted">{visible.length}</span>
                    )}
                </h2>
                {catalog?.files && (
                    <>
                        <label className="relative min-w-0 max-w-56">
                            <Search size={15} className="absolute left-3 top-3 text-muted" />
                            <input
                                type="search"
                                className="field pl-9"
                                aria-label="Search files"
                                placeholder="Search files"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                            />
                        </label>
                        <button type="button" className="btn" onClick={() => setEditing({ action: 'add' })}>
                            <Plus size={15} />
                            Add sample file
                        </button>
                        <button
                            type="button"
                            className="btn btn-primary"
                            disabled={!catalog.max_kb}
                            onClick={() => setEditing({ action: 'upload' })}
                        >
                            <Upload size={15} /> Upload file
                        </button>
                        {!catalog.max_kb && (
                            <p role="status">Uploads unavailable. Check the server’s file size limits.</p>
                        )}
                    </>
                )}
            </header>
            {!catalog ? (
                <p className="p-5 text-muted" role="status">
                    Loading files…
                </p>
            ) : catalog.error ? (
                <p className="p-5 text-muted" role="alert">
                    Unable to load files.{' '}
                    <button className="text-brand underline" onClick={refresh}>
                        Retry
                    </button>
                </p>
            ) : !visible.length ? (
                <p className="p-5 text-muted">
                    {query ? 'No matching samples or documents.' : 'No files linked yet.'}
                </p>
            ) : (
                visible.map((file) => {
                    const generated = file.source === 'generated';
                    const uploaded = file.source === 'upload';
                    const job = catalog.jobs.find((item) => item.id === file.deal_id);
                    const canLink =
                        uploaded &&
                        file.category === 'agreement' &&
                        !file.signature_id &&
                        job?.signature &&
                        job.accepted_quote_id &&
                        (!file.quote_id || job.accepted_quote_id === file.quote_id);
                    const route = base + (uploaded ? '/uploads/' : '/') + file.id;
                    const suffix = '?' + params;
                    return (
                        <article
                            key={file.source + '-' + file.id}
                            className="flex flex-wrap items-center gap-3 px-5 py-4"
                        >
                            <FileText size={18} className="text-muted" aria-hidden />
                            <div className="min-w-0 flex-1 basis-56">
                                <h3 className="font-medium wrap-anywhere">{file.name}</h3>
                                <p className="mt-1 text-[13px] text-muted wrap-anywhere">
                                    {catalog.categories[file.category]} · {file.actor} ·{' '}
                                    {pretty(file.created_at, timezone, uploaded)}
                                    {uploaded && ' · ' + sizes(file.size_bytes)}
                                    {!dealId && ' · ' + linkedJob(file)}
                                </p>
                                {file.quote_id && (
                                    <p className="mt-1 text-[13px]">
                                        {file.signature_id && <strong>Signed agreement evidence · </strong>}
                                        <a className="text-brand underline" href={'/quotes/' + file.quote_id}>
                                            Quote version {file.quote_version}
                                        </a>
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-3 text-[13px]">
                                {generated ? (
                                    <span className="flex items-center gap-1 text-muted">
                                        <ShieldCheck size={14} />
                                        Generated
                                    </span>
                                ) : (
                                    <span className="text-muted">{uploaded ? 'Uploaded' : 'Sample'}</span>
                                )}
                                <a
                                    className="font-medium text-brand hover:underline"
                                    href={route + '/preview' + suffix}
                                    target={uploaded ? '_blank' : undefined}
                                    rel="noopener noreferrer"
                                >
                                    Preview
                                </a>
                                {generated ? (
                                    <InvoiceDownload
                                        href={route + '/download' + suffix}
                                        number={file.name}
                                        label="PDF"
                                    />
                                ) : (
                                    <>
                                        {uploaded && (
                                            <a
                                                className="font-medium text-brand hover:underline"
                                                href={route + '/download' + suffix}
                                            >
                                                Download
                                            </a>
                                        )}
                                        {!file.signature_id && (
                                            <button
                                                className="font-medium text-brand hover:underline"
                                                onClick={() => setEditing({ action: 'edit', file })}
                                            >
                                                Change category
                                            </button>
                                        )}
                                        {canLink && (
                                            <button
                                                className="font-medium text-brand hover:underline"
                                                onClick={() => setEditing({ action: 'evidence', file })}
                                            >
                                                Link signed agreement
                                            </button>
                                        )}
                                        {!uploaded && (
                                            <button
                                                className="font-medium text-red-800 hover:underline"
                                                onClick={() => setEditing({ action: 'remove', file })}
                                            >
                                                Remove
                                            </button>
                                        )}
                                    </>
                                )}
                            </div>
                        </article>
                    );
                })
            )}
            {catalog?.files && (
                <details
                    className="px-5 py-3 text-[13px]"
                    onToggle={(event) => {
                        if (event.currentTarget.open) refresh();
                    }}
                >
                    <summary className="cursor-pointer font-medium text-muted">File history</summary>
                    <div className="mt-2 flex justify-between gap-2">
                        <span className="text-muted">Up to 50 recent actions</span>
                        <button type="button" onClick={refresh} className="text-brand underline">
                            Refresh history
                        </button>
                    </div>
                    <ul className="mt-2 divide-y">
                        {catalog.history.map((event, index) => {
                            const file = catalog.files.find(
                                (item) =>
                                    item.id ===
                                    (item.source === 'upload' ? event.document_id : event.sample_file_id),
                            );
                            return (
                                <li key={index} className="flex flex-wrap justify-between gap-x-2 py-2">
                                    <span className="min-w-0 wrap-anywhere">
                                        {event.action}
                                        {file && ' · ' + file.name}
                                    </span>
                                    <span className="text-muted">
                                        {event.actor} · {pretty(event.created_at, timezone, true)}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                    {!catalog.history.length && <p className="text-muted">No file activity yet.</p>}
                </details>
            )}
            {editing && catalog?.files && (
                <EditFile
                    {...editing}
                    catalog={catalog}
                    base={base}
                    dealId={dealId}
                    onClose={() => setEditing(null)}
                    onSaved={() => {
                        setEditing(null);
                        setQuery('');
                        refresh();
                    }}
                />
            )}
        </section>
    );
}
