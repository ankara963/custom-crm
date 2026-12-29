import { router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import ModuleToolbar from '@/Components/ModuleToolbar';

export function SalesFilters({ title, total, filters, change, view, primary, children }) {
    const { staff } = usePage().props;
    const [query, setQuery] = useState(filters.q);
    return (
        <ModuleToolbar
            title={title}
            count={total}
            primary={primary}
            view={view}
            search={
                <form
                    className="flex min-w-36 flex-1 gap-1 sm:max-w-72"
                    role="search"
                    onSubmit={(e) => {
                        e.preventDefault();
                        change({ q: query });
                    }}
                >
                    <input
                        className="field"
                        type="search"
                        placeholder={'Search ' + title.toLowerCase()}
                        aria-label={'Search ' + title.toLowerCase()}
                        value={query}
                        maxLength={120}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            if (!e.target.value && filters.q) change({ q: '' });
                        }}
                    />
                    <button type="submit" aria-label="Run search" className="btn">
                        <Search size={16} />
                    </button>
                </form>
            }
        >
            <select
                aria-label="Owner"
                className="field w-auto max-w-48"
                value={filters.owner || ''}
                onChange={(e) => change({ owner: e.target.value })}
            >
                <option value="">All owners</option>
                {staff.map((person) => (
                    <option key={person.id} value={person.id}>
                        {person.name}
                    </option>
                ))}
            </select>
            {children}
        </ModuleToolbar>
    );
}

export function useFilters() {
    const { url } = usePage();
    return (changes) => {
        const current = new URL(url, location.origin);
        current.searchParams.delete('page');
        for (const [key, value] of Object.entries(changes)) {
            if (value) current.searchParams.set(key, value);
            else current.searchParams.delete(key);
        }
        router.get(current.pathname + current.search, {}, { preserveScroll: true });
    };
}

export function Pages({ page, pages, change }) {
    if (pages <= 1) return null;
    return (
        <nav aria-label="Pages" className="mt-4 flex flex-wrap items-center justify-end gap-2 text-[13px]">
            <span className="mr-2 text-muted">
                Page {page} of {pages}
            </span>
            <button className="btn" disabled={page <= 1} onClick={() => change({ page: page - 1 })}>
                Previous
            </button>
            <button className="btn" disabled={page >= pages} onClick={() => change({ page: page + 1 })}>
                Next
            </button>
        </nav>
    );
}
