import { requestKey } from '@/Components/LeadForm';
import { useForm, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import { Dialog, FormErrors } from '@/Components/Common';

export default function EditContact({ contact, onClose }) {
    const root = useRef(null);
    const form = useForm({
        generation: usePage().props.generation,
        request_key: requestKey(),
        version: contact.version,
        name: contact.name,
        phone: contact.phone ?? '',
        email: contact.email ?? '',
        company: contact.company ?? '',
    });
    function close() {
        if (!form.processing && (!form.isDirty || window.confirm('Discard your profile changes?'))) onClose();
    }
    function submit(e) {
        e.preventDefault();
        if (form.processing) return;
        form.patch('/contacts/' + contact.id, {
            preserveScroll: true,
            onSuccess: onClose,
            onError: () =>
                requestAnimationFrame(() => root.current?.querySelector('[aria-invalid=true]')?.focus()),
            onNetworkError: () => {
                form.setError('save', 'Connection lost. Retry to check the result.');
                return false;
            },
        });
    }
    const { name, phone, email, company, ...other } = form.errors;
    return (
        <Dialog title="Edit contact" onClose={close}>
            <form ref={root} onSubmit={submit} noValidate>
                <div className="dialog-body">
                    <p className="text-[13px] text-muted">
                        Update verified contact details only. Earlier inquiries retain the details entered at
                        intake.
                    </p>
                    {[
                        ['name', 'Full name', 'text', 150],
                        ['email', 'Email', 'email', 254],
                        ['phone', 'Phone', 'tel', 40],
                        ['company', 'Company (optional)', 'text', 150],
                    ].map(([field, label, type, length]) => (
                        <div key={field}>
                            <label htmlFor={'contact-' + field} className="label">
                                {label}
                            </label>
                            <input
                                data-focus={field === 'name' ? true : undefined}
                                id={'contact-' + field}
                                type={type}
                                maxLength={length}
                                className="field"
                                value={form.data[field]}
                                onChange={(e) => {
                                    form.setData(field, e.target.value);
                                    form.clearErrors(field);
                                }}
                                aria-invalid={!!form.errors[field]}
                                aria-describedby={form.errors[field] ? 'error-' + field : undefined}
                            />
                            {form.errors[field] && (
                                <p className="error" id={'error-' + field}>
                                    {form.errors[field]}
                                </p>
                            )}
                        </div>
                    ))}
                    <FormErrors errors={other} />
                </div>
                <footer className="dialog-footer">
                    <button
                        type="button"
                        className="btn btn-ghost"
                        onClick={close}
                        disabled={form.processing}
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        className="btn btn-primary"
                        disabled={
                            form.processing ||
                            !form.isDirty ||
                            !!(other.generation || other.version || other.request_key)
                        }
                    >
                        Save changes
                    </button>
                </footer>
            </form>
        </Dialog>
    );
}
