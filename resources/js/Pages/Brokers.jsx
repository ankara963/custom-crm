import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, Handshake, Search, Settings2 } from 'lucide-react';
import ModuleToolbar from '@/Components/ModuleToolbar';
import { pretty } from '@/Components/Common';

export default function Brokers({ directory }) {
    const {
        url,
        props: { timezone, auth },
    } = usePage();
    const params = new URL(url, location.origin).searchParams;
    const q = params.get('q') || '';
    const status = ['active', 'archived'].includes(params.get('status')) ? params.get('status') : 'all';
    const sort = ['leads', 'recent'].includes(params.get('sort')) ? params.get('sort') : 'name';
    function change(key, value) {
        if (!value || value === 'all' || (key === 'sort' && value === 'name')) params.delete(key);
        else params.set(key, value);
        router.replace({
            url: '/brokers' + (params.size ? '?' + params : ''),
            preserveState: true,
            preserveScroll: true,
        });
    }
    const records = directory.filter(
        (row) =>
            row.name.toLowerCase().includes(q.toLowerCase().trim()) &&
            (status === 'all' || row.active === (status === 'active')),
    );
    if (sort === 'leads') records.sort((a, b) => b.leads_count - a.leads_count);
    if (sort === 'recent')
        records.sort((a, b) => (b.leads_max_entered_at || '').localeCompare(a.leads_max_entered_at || ''));
    return (
        <>
            <Head title="Brokers" />
            <ModuleToolbar
                title="Brokers"
                count={records.length}
                primary={
                    auth.user.role === 'admin' && (
                        <Link href="/setup" className="btn">
                            <Settings2 size={16} />
                            Manage directory
                        </Link>
                    )
                }
                view={
                    <select
                        className="field w-auto"
                        aria-label="Broker status"
                        value={status}
                        onChange={(e) => change('status', e.target.value)}
                    >
                        <option value="all">All brokers</option>
                        <option value="active">Active</option>
                        <option value="archived">Archived</option>
                    </select>
                }
                search={
                    <label className="relative min-w-36 flex-1 sm:max-w-72">
                        <Search className="absolute top-3 left-3 text-muted" size={16} />
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => change('q', e.target.value)}
                            className="field pl-9"
                            aria-label="Search brokers"
                            placeholder="Search brokers"
                        />
                    </label>
                }
            >
                <select
                    className="field w-auto"
                    aria-label="Sort brokers"
                    value={sort}
                    onChange={(e) => change('sort', e.target.value)}
                >
                    <option value="name">Name A–Z</option>
                    <option value="leads">Most referrals</option>
                    <option value="recent">Latest referral</option>
                </select>
            </ModuleToolbar>
            <p className="mb-3 text-[13px] text-muted">
                Open leads exclude parked inquiries and those already converted to deals.
            </p>
            <section className="panel overflow-hidden">
                {!records.length ? (
                    <div className="p-10 text-center text-muted">
                        {directory.length ? (
                            <>
                                No matching brokers.
                                <Link className="ml-2 font-medium text-brand underline" href="/brokers">
                                    Clear filters
                                </Link>
                            </>
                        ) : (
                            'No brokers in the directory yet.'
                        )}
                    </div>
                ) : (
                    <table className="w-full table-fixed text-left">
                        <thead className="table-heading">
                            <tr>
                                <th className="py-3 pl-4 font-medium sm:pl-5">Broker</th>
                                <th className="hidden w-[18%] font-medium md:table-cell">Status</th>
                                <th className="w-20 font-medium sm:w-[16%]">Referrals</th>
                                <th className="w-14 font-medium sm:w-[14%]">Open leads</th>
                                <th className="hidden w-[22%] font-medium sm:table-cell">Last referral</th>
                                <th className="w-10">
                                    <span className="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {records.map((row) => {
                                const href = '/brokers/' + row.id + '?return_to=' + encodeURIComponent(url);
                                return (
                                    <tr className="border-t hover:bg-canvas" key={row.id}>
                                        <th scope="row" className="py-3 pr-2 pl-4 font-medium sm:pl-5">
                                            <Link
                                                className="flex items-center gap-3 hover:text-brand hover:underline"
                                                href={href}
                                            >
                                                <Handshake size={18} className="text-brand" />
                                                <span className="wrap-anywhere">
                                                    {row.name}
                                                    {!row.active && (
                                                        <span className="block text-xs text-muted md:hidden">
                                                            Archived
                                                        </span>
                                                    )}
                                                </span>
                                            </Link>
                                        </th>
                                        <td className="hidden md:table-cell">
                                            <span
                                                className={
                                                    row.active ? 'pill' : 'pill bg-stone-100 text-muted'
                                                }
                                            >
                                                {row.active ? 'Active' : 'Archived'}
                                            </span>
                                        </td>
                                        <td>{row.leads_count}</td>
                                        <td>{row.open_count}</td>
                                        <td className="hidden text-[13px] text-muted sm:table-cell">
                                            {pretty(row.leads_max_entered_at, timezone)}
                                        </td>
                                        <td>
                                            <Link
                                                className="icon-btn"
                                                href={href}
                                                aria-label={'Open ' + row.name}
                                            >
                                                <ChevronRight size={16} />
                                            </Link>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                )}
            </section>
        </>
    );
}
