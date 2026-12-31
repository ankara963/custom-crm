import { Download, Eye, EyeOff, LockKeyhole } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Dialog, pretty } from './Common';
import { bureaus, documents } from './LeadIntakeFields';

function Secret({ label, value }) {
    const [visible, setVisible] = useState(false);
    return (
        <div className="flex items-center gap-2">
            <span className="min-w-0 font-mono whitespace-pre-wrap wrap-anywhere">
                {visible ? value : '••••••••'}
            </span>
            <button
                className="icon-btn text-brand"
                type="button"
                aria-label={(visible ? 'Hide ' : 'Show ') + label}
                onClick={() => setVisible(!visible)}
            >
                {visible ? <EyeOff size={16} /> : <Eye size={16} />}
            </button>
        </div>
    );
}

function IntakeDialog({ lead, generation, onClose }) {
    const [details, setDetails] = useState(null);
    const [failed, setFailed] = useState(false);
    const base = `/leads/${lead.id}/intake`;
    const query = '?generation=' + encodeURIComponent(generation);

    useEffect(() => {
        const controller = new AbortController();
        async function load() {
            try {
                const response = await fetch(base + query, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (!controller.signal.aborted) setDetails(data);
            } catch {
                if (!controller.signal.aborted) setFailed(true);
            }
        }
        load();
        return () => controller.abort();
    }, [base, query]);

    const logins = Object.entries(bureaus).filter(([key]) => details?.[key]?.username);
    const files = Object.entries(documents).filter(([key]) => details?.attachments?.includes(key));
    return (
        <Dialog title="Private intake" onClose={onClose}>
            <div className="dialog-body wrap-anywhere print:hidden">
                <h3 className="font-semibold">{lead.name}</h3>
                {failed ? (
                    <p className="error" role="alert">
                        Couldn’t load this intake. Reload the record and try again.
                    </p>
                ) : !details ? (
                    <p role="status" className="text-muted">
                        Loading details…
                    </p>
                ) : (
                    <>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <dt className="label">SSN</dt>
                                <dd>
                                    <Secret label="SSN" value={details.ssn} />
                                </dd>
                            </div>
                            <div>
                                <dt className="label">Date of birth</dt>
                                <dd>{pretty(details.dob)}</dd>
                            </div>
                            <div className="sm:col-span-2">
                                <dt className="label">Address</dt>
                                <dd className="whitespace-pre-wrap">{details.address}</dd>
                            </div>
                            <div className="sm:col-span-2">
                                <dt className="label">Mother’s maiden name</dt>
                                <dd>{details.mothers_maiden_name}</dd>
                            </div>
                        </dl>
                        {logins.length > 0 && (
                            <section className="grid gap-3 border-t pt-4">
                                <h3 className="eyebrow">Credit report logins</h3>
                                {logins.map(([key, name]) => (
                                    <div key={key} className="grid items-center gap-x-4 sm:grid-cols-2">
                                        <div>
                                            <h4 className="label">{name}</h4>
                                            {details[key].username}
                                        </div>
                                        <Secret label={name + ' password'} value={details[key].password} />
                                    </div>
                                ))}
                            </section>
                        )}
                        {details.other && (
                            <section className="border-t pt-4">
                                <h3 className="label">Other</h3>
                                <p className="whitespace-pre-wrap">{details.other}</p>
                            </section>
                        )}
                        {files.length > 0 && (
                            <section className="border-t pt-4">
                                <h3 className="label">Attachments</h3>
                                <div className="flex flex-wrap gap-2">
                                    {files.map(([key, name]) => (
                                        <a className="btn" key={key} href={base + '/' + key + query}>
                                            <Download size={15} />
                                            {name}
                                        </a>
                                    ))}
                                </div>
                            </section>
                        )}
                    </>
                )}
            </div>
            <footer className="dialog-footer">
                <button className="btn" type="button" onClick={onClose}>
                    Done
                </button>
            </footer>
        </Dialog>
    );
}

export default function PrivateIntake({ lead, generation }) {
    const [open, setOpen] = useState(false);
    return (
        <>
            <button
                type="button"
                aria-haspopup="dialog"
                className="btn btn-ghost text-brand"
                onClick={() => setOpen(true)}
            >
                <LockKeyhole size={15} />
                Private intake
            </button>
            {open && <IntakeDialog lead={lead} generation={generation} onClose={() => setOpen(false)} />}
        </>
    );
}
