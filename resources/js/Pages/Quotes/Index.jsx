import { Head, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import ModuleToolbar from '@/Components/ModuleToolbar';
import QuoteVersions from '@/Components/QuoteVersions';

export default function Quotes({ quotes }) {
    const params = new URL(usePage().url, location.origin).searchParams;
    const filter = params.get('status');
    const status = ['draft', 'given', 'accepted', 'declined', 'superseded'].includes(filter) ? filter : 'all';
    const q = params.get('q') || '';
    function change(key, value) {
        if (!value || value === 'all') params.delete(key);
        else params.set(key, value);
        router.replace({
            url: '/quotes' + (params.size ? '?' + params : ''),
            preserveState: true,
            preserveScroll: true,
        });
    }
    const shown = quotes.filter(
        (quote) =>
            (status === 'all' || quote.display_state === status) &&
            [quote.deal.name, quote.deal.contact.name, quote.deal.service.name].some((name) =>
                name.toLowerCase().includes(q.toLowerCase().trim()),
            ),
    );
    return (
        <>
            <Head title="Quotes" />
            <ModuleToolbar
                title="Quotes"
                count={shown.length}
                view={
                    <select
                        aria-label="Quote status"
                        className="field w-auto"
                        value={status}
                        onChange={(e) => change('status', e.target.value)}
                    >
                        <option value="all">All versions</option>
                        <option value="draft">Drafts</option>
                        <option value="given">Given / awaiting decision</option>
                        <option value="accepted">Accepted</option>
                        <option value="declined">Declined</option>
                        <option value="superseded">Superseded / read-only</option>
                    </select>
                }
                search={
                    <label className="relative min-w-36 flex-1 sm:max-w-80">
                        <Search aria-hidden className="absolute top-3 left-3 text-muted" size={16} />
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => change('q', e.target.value)}
                            className="field pl-9"
                            aria-label="Search quotes"
                            placeholder="Customer, job or service"
                        />
                    </label>
                }
            />
            <section className="panel">
                {!shown.length && quotes.length ? (
                    <div className="p-8 text-center text-muted">
                        No matching quotes.{' '}
                        <button
                            className="font-medium text-brand underline"
                            onClick={() => router.replace({ url: '/quotes' })}
                        >
                            Clear filters
                        </button>
                    </div>
                ) : (
                    <QuoteVersions quotes={shown} />
                )}
            </section>
        </>
    );
}
