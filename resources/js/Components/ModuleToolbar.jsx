import { LoaderCircle } from 'lucide-react';

export default function ModuleToolbar({ title, count, primary, view, search, busy, children }) {
    return (
        <header className="mb-4 flex flex-col gap-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <h1 className="page-title">{title}</h1>
                    {count != null && (
                        <span
                            aria-live="polite"
                            aria-atomic="true"
                            className="rounded-md border border-line bg-white px-2 py-0.5 text-xs font-semibold text-muted tabular-nums"
                        >
                            {count.toLocaleString()}
                            <span className="sr-only"> matching {title.toLowerCase()}</span>
                        </span>
                    )}
                    {busy && (
                        <LoaderCircle
                            role="status"
                            aria-label="Updating results"
                            size={16}
                            className="animate-spin text-brand"
                        />
                    )}
                </div>
                {primary}
            </div>
            {(view || search || children) && (
                <div className="flex flex-wrap items-center gap-2">
                    {view}
                    {search}
                    {children && <div className="ml-auto flex flex-wrap items-center gap-2">{children}</div>}
                </div>
            )}
        </header>
    );
}
