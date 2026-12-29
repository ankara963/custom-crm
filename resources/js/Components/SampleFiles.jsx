import { useForm, usePage } from '@inertiajs/react';
import { FileText, Plus, ShieldCheck, Search, Download } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Dialog, FormErrors, pretty } from './Common';
import { requestKey } from './LeadForm';

function EditFile({ action, file, base, dealId, catalog, onClose, onSaved }) {
    const { generation } = usePage().props;
    const add = action === 'add';
    const remove = action === 'remove';
    const title = add ? 'Add sample file' : remove ? 'Remove sample link' : 'Change category';
    const ref = useRef(null);
    const form = useForm({
        generation,
        request_key: requestKey(),
        ...(add
            ? { template: '', deal_id: dealId ?? '', category: '' }
            : remove
              ? { version: file.version, confirmed: true }
              : { version: file.version, category: file.category }),
    });
    const submit = (event) => {
        event.preventDefault();
        if (form.processing) return;
        form.submit(add ? 'post' : remove ? 'delete' : 'patch', base + (add ? '' : '/' + file.id), {
            preserveScroll: true,
            onSuccess: onSaved,
            onError: () =>
                requestAnimationFrame(() =>
                    ref.current?.querySelector('[aria-invalid="true"], [role=alert]')?.focus(),
                ),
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
                    {add ? (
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
                            {!dealId && (
                                <label className="block">
                                    <span className="label">Link to</span>
                                    <select
                                        className="field"
                                        value={form.data.deal_id}
                                        aria-invalid={!!form.errors.deal_id}
                                        onChange={(e) => form.setData('deal_id', e.target.value)}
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
                        </>
                    ) : (
                        <strong>{file.name}</strong>
                    )}
                    {remove ? (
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
                                onChange={(e) => form.setData('category', e.target.value)}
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
                        disabled={form.processing || !!form.errors.version || !!form.errors.generation}
                    >
                        {add ? 'Link sample' : remove ? 'Remove link' : 'Save category'}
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
    const [catalog, setCatalog] = useState(null);
    const [query, setQuery] = useState('');
    const [retry, setRetry] = useState(0);
    const base = '/contacts/' + contactId + '/files';
    const params = new URLSearchParams({ generation });
    if (dealId) params.set('deal_id', dealId);
    const url = base + '?' + params;
    useEffect(() => {
        if (!contactId) return;
        const controller = new AbortController();
        setCatalog(null);
        fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal })
            .then((response) => {
                if (!response.ok) throw new Error();
                return response.json();
            })
            .then((result) => {
                if (!controller.signal.aborted) setCatalog(result);
            })
            .catch(() => {
                if (!controller.signal.aborted) setCatalog({ error: true });
            });
        return () => controller.abort();
    }, [url, auth.user.id, retry, contactId, deal?.billing?.invoice?.id, invoices?.length]);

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
        <section aria-label="Sample files" className="panel divide-y" id="files">
            <header className="flex flex-wrap items-center gap-3 px-5 py-4">
                <h2 className="mr-auto text-base font-semibold">
                    Sample files{' '}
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
                                aria-label="Search sample files"
                                placeholder="Search files"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                            />
                        </label>
                        <button type="button" className="btn" onClick={() => setEditing({ action: 'add' })}>
                            <Plus size={15} />
                            Add sample file
                        </button>
                    </>
                )}
            </header>
            {!catalog ? (
                <p className="p-5 text-muted" role="status">
                    Loading samples…
                </p>
            ) : catalog.error ? (
                <p className="p-5 text-muted" role="alert">
                    Unable to load sample files.{' '}
                    <button className="text-brand underline" onClick={() => setRetry((n) => n + 1)}>
                        Retry
                    </button>
                </p>
            ) : !visible.length ? (
                <p className="p-5 text-muted">
                    {query ? 'No matching samples.' : 'No sample files linked yet.'}
                </p>
            ) : (
                visible.map((file) => {
                    const generated = file.source === 'generated';
                    const route = base + '/' + file.id;
                    const suffix = '?generation=' + generation;
                    return (
                        <article key={file.id} className="flex flex-wrap items-center gap-3 px-5 py-4">
                            <FileText size={18} className="text-muted" aria-hidden />
                            <div className="min-w-0 flex-1 basis-56">
                                <h3 className="font-medium wrap-anywhere">{file.name}</h3>
                                <p className="mt-1 text-[13px] text-muted wrap-anywhere">
                                    {catalog.categories[file.category]} · {file.actor} ·{' '}
                                    {pretty(file.created_at, timezone)}
                                    {!dealId && ' · ' + linkedJob(file)}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-3 text-[13px]">
                                {generated && (
                                    <span className="flex items-center gap-1 text-muted">
                                        <ShieldCheck size={14} />
                                        Generated
                                    </span>
                                )}
                                <a
                                    className="font-medium text-brand hover:underline"
                                    href={route + '/preview' + suffix}
                                >
                                    Preview
                                </a>
                                {generated ? (
                                    <a className="btn" href={route + '/download' + suffix}>
                                        <Download size={14} />
                                        PDF
                                    </a>
                                ) : (
                                    <>
                                        <button
                                            className="font-medium text-brand hover:underline"
                                            onClick={() => setEditing({ action: 'edit', file })}
                                        >
                                            Change category
                                        </button>
                                        <button
                                            className="font-medium text-red-800 hover:underline"
                                            onClick={() => setEditing({ action: 'remove', file })}
                                        >
                                            Remove
                                        </button>
                                    </>
                                )}
                            </div>
                        </article>
                    );
                })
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
                        setRetry((n) => n + 1);
                    }}
                />
            )}
        </section>
    );
}
