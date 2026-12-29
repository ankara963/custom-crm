import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Avatar } from '@/Components/Common';
import { SalesFilters, Pages, useFilters } from '@/Components/SalesFilters';

export default function Contacts({ contacts, filters }) {
    const { url } = usePage();
    const change = useFilters();
    return (
        <>
            <Head title="Contacts" />
            <SalesFilters title="Contacts" total={contacts.total} filters={filters} change={change} />
            <section className="panel overflow-hidden">
                {contacts.data.length === 0 ? (
                    <div className="p-10 text-center text-muted">
                        {filters.q || filters.owner ? (
                            <>
                                No matching contacts.{' '}
                                <Link href="/contacts" className="font-medium text-brand underline">
                                    Clear filters
                                </Link>
                            </>
                        ) : (
                            <>
                                <h2 className="font-semibold text-ink">No contacts yet</h2>
                                <p className="mt-1 mb-4">
                                    Convert a lead and choose Create a new contact to add your first customer.
                                </p>
                                <Link href="/leads" className="btn">
                                    Open Leads
                                </Link>
                            </>
                        )}
                    </div>
                ) : (
                    <table className="w-full table-fixed text-left">
                        <thead className="table-heading">
                            <tr>
                                <th className="py-3 pl-4 font-medium">Contact</th>
                                <th className="hidden w-[28%] font-medium md:table-cell">Email and phone</th>
                                <th className="hidden w-[16%] font-medium sm:table-cell">Owner</th>
                                <th className="hidden w-[10%] font-medium lg:table-cell">Inquiries</th>
                                <th className="w-12 font-medium sm:w-[10%]">Deals</th>
                                <th className="w-9">
                                    <span className="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {contacts.data.map((person) => {
                                const href =
                                    '/contacts/' + person.id + '?return_to=' + encodeURIComponent(url);
                                return (
                                    <tr key={person.id} className="border-t hover:bg-canvas">
                                        <th scope="row" className="px-4 py-3 font-medium">
                                            <Link
                                                href={href}
                                                className="flex items-center gap-3 hover:text-brand hover:underline"
                                            >
                                                <Avatar name={person.name} />
                                                <div className="min-w-0 wrap-anywhere">
                                                    {person.name}
                                                    {person.do_not_contact_at && (
                                                        <p className="text-xs font-semibold text-red-800">
                                                            Do not contact
                                                        </p>
                                                    )}
                                                    {person.company && (
                                                        <p className="mt-0.5 text-xs font-normal text-muted">
                                                            {person.company}
                                                        </p>
                                                    )}
                                                    <p className="mt-0.5 text-xs font-normal text-muted md:hidden">
                                                        {person.email ?? person.phone}
                                                    </p>
                                                    <p className="mt-0.5 text-xs font-normal text-muted sm:hidden">
                                                        Owner · {person.owner?.name ?? 'Unassigned'}
                                                    </p>
                                                </div>
                                            </Link>
                                        </th>
                                        <td className="hidden pr-3 text-[13px] wrap-anywhere md:table-cell">
                                            {person.email}
                                            <div className="text-xs text-muted">{person.phone}</div>
                                        </td>
                                        <td className="hidden sm:table-cell">
                                            {person.owner?.name ?? 'Unassigned'}
                                        </td>
                                        <td className="hidden lg:table-cell">{person.leads_count}</td>
                                        <td>{person.deals_count}</td>
                                        <td>
                                            <Link
                                                className="icon-btn"
                                                aria-label={'Open ' + person.name}
                                                href={href}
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
            <Pages page={contacts.current_page} pages={contacts.last_page} change={change} />
        </>
    );
}
