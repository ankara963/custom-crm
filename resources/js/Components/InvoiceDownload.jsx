import { useState } from 'react';
import { Download } from 'lucide-react';

export default function InvoiceDownload({ href, number, label = 'Download PDF' }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    async function download(event) {
        event.preventDefault();
        if (busy) return;
        setBusy(true);
        setError('');
        try {
            const response = await fetch(href, {
                mode: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json, application/pdf' },
                signal: AbortSignal.timeout(35000),
            });
            if (!response.ok) {
                if ([401, 403, 404].includes(response.status)) {
                    setError('Invoice unavailable. Refresh the page and check your access.');
                    return;
                }
                const failure = await response.json().catch(() => null);
                if (/^PDF-[A-F0-9]{12}$/.test(failure?.reference)) {
                    setError('PDF unavailable. Support reference ' + failure.reference + '.');
                    return;
                }
                throw new Error();
            }
            const pdf = await response.blob();
            if (
                pdf.type !== 'application/pdf' ||
                (await pdf.slice(0, 5).text()) !== '%PDF-' ||
                !(await pdf.slice(-32).text()).trimEnd().endsWith('%%EOF')
            ) {
                throw new Error();
            }
            const file = URL.createObjectURL(pdf);
            const save = document.createElement('a');
            save.href = file;
            save.download = number + '.pdf';
            save.click();
            setTimeout(() => URL.revokeObjectURL(file), 30000);
        } catch {
            setError('Download interrupted. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="flex min-w-0 flex-wrap items-center gap-2">
            <a className="btn" href={href} onClick={download} aria-disabled={busy} aria-busy={busy}>
                <Download size={15} />
                {busy ? 'Preparing PDF…' : label}
            </a>
            {error && (
                <div role="alert" className="max-w-72 text-[13px] text-red-800">
                    {error}{' '}
                    <button type="button" className="font-semibold underline" onClick={download}>
                        Retry
                    </button>
                </div>
            )}
        </div>
    );
}
