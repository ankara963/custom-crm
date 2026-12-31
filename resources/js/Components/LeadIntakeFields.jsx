import { usePage } from '@inertiajs/react';
import { Eye, EyeOff, LockKeyhole, X } from 'lucide-react';
import { useRef, useState } from 'react';

export const bureaus = { experian: 'Experian', equifax: 'Equifax', transunion: 'TransUnion' };
export const documents = { id_document: 'ID', proof_of_address: 'Proof of address' };
const displayLimit = (kb) => (kb % 1024 === 0 ? kb / 1024 + ' MB' : kb.toLocaleString('en-US') + ' KB');

export function emptyIntake() {
    return {
        ssn: '',
        dob: '',
        address: '',
        mothers_maiden_name: '',
        ...Object.fromEntries(Object.keys(bureaus).map((key) => [key, { username: '', password: '' }])),
        other: '',
    };
}

export function uploadErrors(data, { fileKb, totalKb }) {
    const errors = {};
    let total = 0;
    for (const name of Object.keys(documents)) {
        const size = data[name]?.size ?? 0;
        total += size;
        if (size > fileKb * 1024) errors[name] = 'Choose a file up to ' + displayLimit(fileKb) + '.';
    }
    if (total > totalKb * 1024 && !Object.keys(errors).length)
        errors.attachments = 'Choose files totaling no more than ' + displayLimit(totalKb) + '.';
    return errors;
}

function PrivateInput({ secretLabel, className, ...props }) {
    const [visible, setVisible] = useState(false);
    return (
        <div className="relative">
            <input
                {...props}
                className={className + ' pr-12'}
                type={visible ? 'text' : 'password'}
                autoComplete="new-password"
                autoCapitalize="none"
                spellCheck={false}
            />
            <button
                type="button"
                className="icon-btn absolute top-1 right-1"
                aria-label={(visible ? 'Hide ' : 'Show ') + secretLabel}
                onClick={() => setVisible(!visible)}
            >
                {visible ? <EyeOff size={17} /> : <Eye size={17} />}
            </button>
        </div>
    );
}

function IntakeDocument({ name, label, form, error }) {
    const input = useRef(null);
    function select(file) {
        form.clearErrors(name, 'attachments', 'save');
        form.setData(name, file);
    }
    return (
        <div className="min-w-0">
            <label className="label" htmlFor={name}>
                {label}
            </label>
            <div className="flex items-center gap-1">
                <input
                    ref={input}
                    type="file"
                    accept=".pdf,.jpeg,.jpg,.png"
                    className="field truncate file:mr-2 file:font-medium file:text-brand"
                    id={name}
                    name={name}
                    aria-invalid={!!error}
                    aria-describedby={error ? 'error-' + name : 'intake-limits'}
                    onChange={(event) => select(event.target.files[0] ?? null)}
                />
                {form.data[name] && (
                    <button
                        type="button"
                        className="icon-btn"
                        aria-label={'Remove ' + label}
                        onClick={() => {
                            input.current.value = '';
                            select(null);
                            input.current.focus();
                        }}
                    >
                        <X size={16} />
                    </button>
                )}
            </div>
            {error && (
                <p className="error" id={'error-' + name} role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}

export default function LeadIntakeFields({ field, form, sizeErrors }) {
    const { today, leadUploadLimits } = usePage().props;
    const { intake } = form.data;
    const errors = { ...form.errors, ...sizeErrors };
    const yesterday = new Date(today);
    yesterday.setUTCDate(yesterday.getUTCDate() - 1);
    return (
        <fieldset
            disabled={form.processing}
            aria-labelledby="intake-private-title"
            className="min-w-0 space-y-4 rounded-xl border bg-canvas p-4 print:hidden"
        >
            <div>
                <h3 id="intake-private-title" className="flex items-center gap-1.5 text-sm font-semibold">
                    <LockKeyhole size={15} className="text-brand" />
                    Private intake
                </h3>
                <p className="mt-1 text-xs leading-5 text-muted">
                    Use fictional details, logins and files only. After saving, only admins can view this section.
                </p>
                {errors.intake && (
                    <p className="error" role="alert">
                        {errors.intake}
                    </p>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                {field('intake.ssn', 'SSN *', {
                    as: PrivateInput,
                    secretLabel: 'SSN',
                    inputMode: 'numeric',
                    placeholder: '9 digits or XXX-XX-XXXX',
                    maxLength: 11,
                    required: true,
                })}
                {field('intake.dob', 'Date of birth (DOB) *', {
                    type: 'date',
                    max: yesterday.toISOString().slice(0, 10),
                    required: true,
                })}
                <div className="sm:col-span-2">
                    {field('intake.address', 'Address *', {
                        as: 'textarea',
                        rows: 2,
                        maxLength: 500,
                        placeholder: 'Street, city, state and ZIP code',
                        required: true,
                    })}
                </div>
                <div className="sm:col-span-2">
                    {field('intake.mothers_maiden_name', 'Mother’s maiden name *', {
                        maxLength: 150,
                        required: true,
                    })}
                </div>
            </div>
            <fieldset className="min-w-0 space-y-3">
                <legend className="mb-2 text-sm font-semibold">Credit report logins (optional)</legend>
                {Object.entries(bureaus).map(([key, label]) => (
                    <div key={key} className="grid gap-3 sm:grid-cols-2">
                        {field('intake.' + key + '.username', label + ' username or email', {
                            maxLength: 254,
                            autoCapitalize: 'none',
                            spellCheck: false,
                            required: !!intake[key].password,
                        })}
                        {field('intake.' + key + '.password', label + ' password', {
                            as: PrivateInput,
                            secretLabel: label + ' password',
                            maxLength: 255,
                            required: !!intake[key].username,
                        })}
                    </div>
                ))}
            </fieldset>
            {field('intake.other', 'Other (optional)', { as: 'textarea', rows: 2, maxLength: 4000 })}
            <fieldset className="min-w-0">
                <legend className="text-sm font-semibold">Attachments (optional)</legend>
                <p id="intake-limits" className="mt-1 mb-3 text-xs leading-5 text-muted">
                    PDF, JPEG or PNG · {displayLimit(leadUploadLimits.fileKb)} per file ·{' '}
                    {displayLimit(leadUploadLimits.totalKb)} total
                </p>
                <div className="grid gap-3 sm:grid-cols-2">
                    {Object.entries(documents).map(([name, label]) => (
                        <IntakeDocument key={name} name={name} label={label} form={form} error={errors[name]} />
                    ))}
                </div>
                {errors.attachments && (
                    <p className="error" role="alert">
                        {errors.attachments}
                    </p>
                )}
            </fieldset>
        </fieldset>
    );
}
