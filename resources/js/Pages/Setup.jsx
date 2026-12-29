import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Handshake, Layers3, Pencil, Plus, RotateCcw } from 'lucide-react';
import { Dialog, FormErrors } from '@/Components/Common';
import { notifyDirectoryChange } from '@/Components/DirectoryNotice';

function EditEntry({ directory, entry, onClose }) {
    const { generation } = usePage().props;
    const form = useForm({ name: entry?.name ?? '', active: entry?.active ?? true, generation });
    const title = (entry ? 'Edit ' : 'Add ') + (directory === 'brokers' ? 'broker' : 'service');
    function save(e) {
        e.preventDefault();
        form.submit(entry ? 'patch' : 'post', '/setup/' + directory + (entry ? '/' + entry.id : ''), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                notifyDirectoryChange();
            },
        });
    }
    return (
        <Dialog title={title} onClose={onClose}>
            <form onSubmit={save}>
                <div className="dialog-body">
                    <label className="block">
                        <span className="label">Name</span>
                        <input
                            data-focus
                            required
                            className="field"
                            maxLength={120}
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                    </label>
                    {entry && (
                        <div>
                            <label className="flex items-center gap-2 font-medium">
                                <input
                                    className="accent-brand"
                                    type="checkbox"
                                    checked={form.data.active}
                                    onChange={(e) => form.setData('active', e.target.checked)}
                                />
                                Active
                            </label>
                            <p className="mt-1 text-[13px] text-muted">
                                Uncheck to archive. Existing inquiries keep their link. Archived entries can’t
                                be selected for new leads.
                            </p>
                        </div>
                    )}
                    <FormErrors errors={form.errors} />
                </div>
                <footer className="dialog-footer">
                    <button type="button" className="btn" onClick={onClose}>
                        Cancel
                    </button>
                    <button className="btn btn-primary" disabled={form.processing}>
                        Save
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

function Reset({ onClose }) {
    const { generation } = usePage().props;
    const form = useForm({ generation, confirmation: '' });
    return (
        <Dialog title="Reset demo data?" onClose={onClose}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/setup/reset', { onSuccess: onClose });
                }}
            >
                <div className="dialog-body">
                    <p>
                        This permanently removes both employees’ demo leads, history, saved views, contacts
                        and directory edits. The original sample records will be restored. Staff passwords
                        will stay the same. Resetting CRM data cannot undo Outlook mail or calendar changes.
                    </p>
                    <label className="block">
                        <span className="label">Type RESET to confirm</span>
                        <input
                            data-focus
                            autoComplete="off"
                            className="field"
                            value={form.data.confirmation}
                            onChange={(e) => form.setData('confirmation', e.target.value)}
                        />
                    </label>
                    <FormErrors errors={form.errors} />
                </div>
                <footer className="dialog-footer">
                    <button className="btn" type="button" onClick={onClose}>
                        Cancel
                    </button>
                    <button
                        className="btn btn-danger"
                        disabled={form.processing || form.data.confirmation !== 'RESET'}
                    >
                        Reset demo
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}

export default function Setup({ canResetDemo, outlookSender }) {
    const { brokers, services } = usePage().props;
    const [edit, setEdit] = useState();
    const [reset, setReset] = useState(false);
    useEffect(() => {
        const section = window.location.hash.slice(1);
        if (section === 'services' || section === 'brokers') {
            document.getElementById(section)?.scrollIntoView();
        }
    }, []);
    return (
        <>
            <Head title="Setup" />
            <h1 className="page-title">Setup</h1>
            <p className="mt-2 mb-6 text-muted">
                Manage the brokers and services available during lead intake.
            </p>
            <div className="grid items-start gap-5 xl:grid-cols-2">
                {[
                    ['Brokers', brokers, Handshake],
                    ['Services', services, Layers3],
                ].map(([title, entries, Icon]) => {
                    const directory = title.toLowerCase();
                    return (
                        <section
                            key={directory}
                            id={directory}
                            className="panel scroll-mt-20 divide-y target:ring-2 target:ring-brand"
                        >
                            <header className="flex items-center justify-between gap-2 px-4 py-3">
                                <h2 className="flex items-center gap-2 text-base font-semibold">
                                    <Icon className="text-brand" size={18} />
                                    {title}
                                </h2>
                                <button className="btn" onClick={() => setEdit({ directory })}>
                                    <Plus size={15} />
                                    Add {directory.slice(0, -1)}
                                </button>
                            </header>
                            {!entries.some((entry) => entry.active) && (
                                <p className="bg-amber-50 px-4 py-3 text-[13px] text-amber-950">
                                    {entries.length
                                        ? 'All ' + directory + ' are archived. Edit an entry to reactivate it'
                                        : 'Add your first ' + directory.slice(0, -1)}
                                    {directory === 'brokers'
                                        ? ' to accept broker referrals.'
                                        : ' to convert leads into deals.'}
                                </p>
                            )}
                            {entries.map((entry) => (
                                <div key={entry.id} className="flex items-center gap-2 px-4 py-2">
                                    <span className="mr-auto wrap-anywhere">{entry.name}</span>
                                    <span className={entry.active ? 'pill' : 'pill bg-stone-100 text-muted'}>
                                        {entry.active ? 'Active' : 'Archived'}
                                    </span>
                                    <button
                                        className="icon-btn"
                                        aria-label={'Edit ' + entry.name}
                                        onClick={() => setEdit({ directory, entry })}
                                    >
                                        <Pencil size={15} />
                                    </button>
                                </div>
                            ))}
                        </section>
                    );
                })}
            </div>
            <section id="outlook" className="panel mt-6 scroll-mt-24 space-y-3 p-5 wrap-anywhere">
                <h2 className="text-base font-semibold">Shared Outlook mailbox</h2>
                <p className="text-sm font-medium">
                    {outlookSender
                        ? <>Configured sender · <bdi>{outlookSender}</bdi></>
                        : 'No valid sender address. Sending and saving shared drafts are disabled.'}
                </p>
                <ol className="list-decimal space-y-2 pl-5 text-muted marker:font-semibold marker:text-brand">
                    <li>Connect the Outlook account in the forwarding app and create a private CRM key.</li>
                    <li>
                        Set <code>OUTLOOK_FORWARDER_BASE_URL</code> and <code>OUTLOOK_FORWARDER_API_KEY</code>{' '}
                        in the server’s <code>.env</code> file. Keep the key private.
                    </li>
                    <li>
                        Set <code>OUTLOOK_MAILBOX_ADDRESS</code> to the connected account’s primary address
                        and <code>OUTLOOK_MAILBOX_ALIASES</code> to its other addresses, separated by commas.
                        Check these in the forwarding app. The connection test only verifies read access.
                    </li>
                    <li>
                        Set a unique <code>OUTLOOK_MAILBOX_ID</code> per account. Keep it when rotating keys.
                        Run <code>php artisan config:clear</code>, then open Outlook to verify the connection.
                    </li>
                </ol>
                <Link className="btn" href="/outlook">
                    Open Outlook
                </Link>
            </section>
            {canResetDemo && (
                <section className="panel mt-6 flex flex-wrap items-center justify-between gap-4 p-5">
                    <div>
                        <h2 className="text-base font-semibold">Demo data</h2>
                        <p className="mt-1 text-muted">
                            Restore the original samples and clear both employees’ changes. Resetting cannot
                            undo mailbox or calendar actions.
                        </p>
                    </div>
                    <button className="btn text-red-700" onClick={() => setReset(true)}>
                        <RotateCcw size={15} />
                        Reset demo data
                    </button>
                </section>
            )}
            {edit && <EditEntry {...edit} onClose={() => setEdit(null)} />}
            {canResetDemo && reset && <Reset onClose={() => setReset(false)} />}
        </>
    );
}
