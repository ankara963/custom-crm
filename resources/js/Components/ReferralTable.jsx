import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Avatar, Stage, pretty } from './Common';

export default function ReferralTable({ records, recent = false }) {
    const {
        url,
        props: { timezone },
    } = usePage();
    if (!records.length)
        return (
            <p className="border-t p-8 text-center text-muted">
                {recent ? 'No recent work for this selection.' : 'No linked inquiries yet.'}
            </p>
        );
    return (
        <div className="overflow-x-auto rounded-b-xl">
            <table className="w-full table-fixed text-left">
                <thead className="table-heading border-y">
                    <tr>
                        <th className="w-auto py-2.5 pl-4 font-medium sm:pl-5 md:w-[25%]">
                            {recent ? 'Customer' : 'Lead name'}
                        </th>
                        <th className="hidden w-[22%] px-3 font-medium xl:table-cell">
                            {recent ? 'Service' : 'Service interest'}
                        </th>
                        <th className="hidden px-3 font-medium md:table-cell">Referred by</th>
                        <th className="hidden w-[12%] px-3 font-medium sm:table-cell">Owner</th>
                        <th className="w-24 font-medium sm:w-28">Stage</th>
                        <th className="hidden w-[120px] font-medium sm:table-cell">
                            {recent ? 'Updated' : 'Entered'}
                        </th>
                        <th className="w-8">
                            <span className="sr-only">Open</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {records.map((lead) => {
                        const target = recent && lead.deal ? '/deals/' + lead.deal.id : '/leads/' + lead.id;
                        const href = target + '?return_to=' + encodeURIComponent(url);
                        const service = lead.deal?.service ?? lead.service;
                        const broker = lead.broker?.name ?? (lead.source === 'direct' ? 'Direct' : 'Unknown');
                        return (
                            <tr key={lead.id} className="group hover:bg-brand-wash">
                                <td className="py-2 pl-4 sm:pl-5">
                                    <div className="flex items-center gap-2.5">
                                        <Avatar name={lead.name} />
                                        <div className="min-w-0">
                                            <Link
                                                className="block truncate font-medium group-hover:text-brand hover:underline"
                                                href={href}
                                                data-lead-id={lead.id}
                                                title={lead.name}
                                            >
                                                {lead.name}
                                            </Link>
                                            <div className="truncate text-xs text-muted md:hidden">
                                                {broker} · {lead.owner.name}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td
                                    className="hidden truncate px-3 text-[13px] text-muted xl:table-cell"
                                    title={service?.name}
                                >
                                    {service?.name || '—'}
                                </td>
                                <td className="hidden truncate px-3 text-[13px] md:table-cell" title={broker}>
                                    {broker}
                                </td>
                                <td className="hidden px-3 text-[13px] sm:table-cell">{lead.owner.name}</td>
                                <td>
                                    <Stage lead={lead} />
                                </td>
                                <td className="hidden text-[13px] text-muted sm:table-cell">
                                    {pretty(recent ? lead.events_max_occurred_at : lead.entered_at, timezone)}
                                </td>
                                <td>
                                    <Link
                                        href={href}
                                        aria-label={'Open ' + lead.name}
                                        data-lead-id={lead.id}
                                        className="flex h-8 items-center text-muted hover:text-brand"
                                    >
                                        <ChevronRight size={16} />
                                    </Link>
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}
