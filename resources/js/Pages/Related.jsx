import { Head, Link, usePage, useRemember } from '@inertiajs/react';
import { Plus, Pencil, ArrowUpRight } from 'lucide-react';
import { useState } from 'react';
import { Avatar, Back, Stage } from '@/Components/Common';
import { useLeadForm } from '@/Components/Layout';
import ReferralTable from '@/Components/ReferralTable';
import QuoteVersions, { money } from '@/Components/QuoteVersions';
import SampleFiles from '@/Components/SampleFiles';
import { InvoiceStrip } from '@/Components/BillingActions';
import EditContact from '@/Components/EditContact';
import Dialer from '@/Components/Dialer';
import Timeline, { withProviderEvents } from '@/Components/Timeline';
import RecordEmailAction from '@/Components/RecordEmailAction';
import RecordEmails from '@/Components/RecordEmails';
import FollowUp, { FollowUpStatus } from '@/Components/FollowUp';

export default function Related({
    contact,
    broker,
    records,
    events,
    quotes,
    invoices = [],
    providerEvents = [],
}) {
    const { openLead } = useLeadForm();
    const [edit, setEdit] = useState(false);
    const name = (contact || broker).name;
    const {
        url,
        props: { outreach, generation, auth },
    } = usePage();
    const [tab, setTab] = useRemember(
        'Info',
        ['contact-tab', generation, auth.user.id, contact?.id].join('/'),
    );
    const jobs = records.filter((record) => record.deal);
    const inquiries = contact ? records.filter((record) => !record.deal) : records;
    return (
        <>
            <Head title={name} />
            <Back fallback={contact ? '/contacts' : '/brokers'} />
            <header className="mb-6 flex flex-wrap items-center gap-4">
                <Avatar name={name} large />
                <div className="min-w-0 flex-1 basis-52 wrap-anywhere">
                    <p className="eyebrow mb-1">
                        {contact ? 'Contact' : broker.active ? 'Broker' : 'Archived broker'}
                    </p>
                    <h1 className="page-title">{name}</h1>
                    {contact && (
                        <>
                            <p className="mt-1 text-muted">
                                {outreach.email || 'No current email'} ·{' '}
                                {outreach.phone || 'No current phone'}
                            </p>
                            <p className="mt-1 text-[13px] text-muted">
                                {contact.company && contact.company + ' · '}Owner ·{' '}
                                {contact.owner?.name || 'Unassigned'}
                            </p>
                        </>
                    )}
                </div>
                {contact && (
                    <div className="flex flex-wrap gap-2">
                        <Dialer records={records} events={providerEvents} />
                        {tab !== 'Emails' && <RecordEmailAction outreach={outreach} />}
                        <button className="btn" onClick={() => setEdit(true)}>
                            <Pencil size={15} />
                            Edit profile
                        </button>
                        <button className="btn btn-primary" onClick={() => openLead({ contact, full: true })}>
                            <Plus size={16} />
                            New inquiry
                        </button>
                    </div>
                )}
            </header>
            {contact && <FollowUp contact={contact} outreach={outreach} />}
            {contact && (
                <nav className="mb-5 flex gap-6 border-b" aria-label="Contact details">
                    {['Info', 'Timeline', 'Emails'].map((label) => (
                        <button
                            key={label}
                            className="border-b-2 border-transparent py-3 font-medium text-muted aria-pressed:border-brand aria-pressed:text-brand"
                            aria-pressed={tab === label}
                            onClick={() => setTab(label)}
                        >
                            {label}
                        </button>
                    ))}
                </nav>
            )}
            {contact && tab === 'Emails' ? (
                <RecordEmails
                    records={records}
                    contact={outreach}
                    events={withProviderEvents(events, providerEvents)}
                />
            ) : contact && tab === 'Timeline' ? (
                <Timeline
                    events={withProviderEvents(events, providerEvents)}
                    records={records}
                    blocked={outreach.blocked}
                />
            ) : (
                <div className="space-y-5">
                    {contact && (
                        <section className="panel divide-y">
                            <header className="px-5 py-4">
                                <h2 className="text-base font-semibold">
                                    Related jobs{' '}
                                    <span className="text-sm font-normal text-muted">{jobs.length}</span>
                                </h2>
                                <p className="mt-1 text-[13px] text-muted">
                                    Open a job or inquiry to record an activity against it.
                                </p>
                            </header>
                            {jobs.map(({ deal, ...record }) => (
                                <Link
                                    key={deal.id}
                                    href={'/deals/' + deal.id + '?return_to=' + encodeURIComponent(url)}
                                    className="flex flex-wrap items-center gap-3 px-5 py-3 hover:bg-canvas"
                                >
                                    <div className="min-w-0 flex-1 basis-48">
                                        <h3 className="font-medium wrap-anywhere text-brand">{deal.name}</h3>
                                        <div className="mt-1 text-[13px] text-muted">
                                            {record.broker?.name || record.source} · Owner {record.owner.name}
                                        </div>
                                    </div>
                                    <Stage lead={record} />
                                    <FollowUpStatus deal={deal} />
                                    <span className="min-w-24 text-right font-semibold tabular-nums">
                                        {deal.current_quote ? money(deal.current_quote.amount_cents) : '—'}
                                    </span>
                                    <ArrowUpRight size={16} />
                                </Link>
                            ))}
                            {!jobs.length && <p className="p-5 text-muted">No converted inquiries yet.</p>}
                        </section>
                    )}
                    {contact &&
                        invoices.map((invoice) => <InvoiceStrip key={invoice.id} invoice={invoice} />)}
                    {contact && <SampleFiles contactId={contact.id} dealId={null} />}
                    <section className="panel">
                        <h2 className="px-5 py-4 text-base font-semibold">
                            {contact ? 'Unconverted inquiries' : 'Referrals'}{' '}
                            <span className="ml-1 text-sm font-normal text-muted">{inquiries.length}</span>
                        </h2>
                        {contact && !inquiries.length ? (
                            <p className="border-t p-5 text-muted">No unconverted inquiries.</p>
                        ) : (
                            <ReferralTable records={inquiries} />
                        )}
                    </section>
                    {contact && (
                        <section className="panel">
                            <h2 className="border-b px-5 py-4 text-base font-semibold">Quotes</h2>
                            <QuoteVersions quotes={quotes} />
                        </section>
                    )}
                </div>
            )}
            {edit && <EditContact contact={contact} onClose={() => setEdit(false)} />}
        </>
    );
}
