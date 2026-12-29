import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarRange,
    PauseCircle,
    UsersRound,
    ArrowUpRight,
    ArrowRight,
    Phone,
    ListChecks,
    Clock3,
    PhoneOutgoing,
    PhoneForwarded,
} from 'lucide-react';
import { Management } from '@/Components/ReportTable';
import DirectoryNotice from '@/Components/DirectoryNotice';
import ReferralTable from '@/Components/ReferralTable';

export default function Home({ hour, counts, recent, work, management }) {
    const {
        url,
        props: { auth, today },
    } = usePage();
    const params = new URL(url, location.origin).searchParams;
    const referrals = params.get('recent') === 'broker';
    const date = new Date(today + 'T00:00:00Z').toLocaleDateString('en-US', {
        dateStyle: 'full',
        timeZone: 'UTC',
    });
    const queues = [
        ['today', 'Today’s Calls', Phone, 'bg-emerald-50 text-brand'],
        ['tasks', 'My Tasks', ListChecks, 'bg-blue-50 text-blue-700'],
        ['overdue', 'My Overdue', Clock3, 'bg-amber-50 text-amber-700'],
    ];
    const shortcuts = [
        ['My open leads', UsersRound, counts.mine, '/leads?view=mine'],
        ['New this week', CalendarRange, counts.week, '/leads?view=week'],
        ['Parked leads', PauseCircle, counts.parked, '/leads?view=parked'],
        ['Cold calls', PhoneOutgoing, work.cold.count, work.cold.url],
        ['Follow-ups', PhoneForwarded, work.followups.count, work.followups.url],
    ];
    return (
        <>
            <Head title="Home" />
            <div className="relative flex h-40 flex-col justify-center overflow-hidden rounded-xl bg-[#e7f2ed] px-5 pb-10 sm:px-8 sm:pb-0">
                <div className="absolute inset-0 valley bg-size-[auto_53%] bg-right-bottom bg-no-repeat sm:bg-size-[auto_77%] xl:bg-size-[auto_100%]" />
                <div className="relative text-[#164c3e]">
                    <p className="mb-2 text-[13px] font-medium">{date}</p>
                    <h1 className="text-[clamp(22px,2.35vw,36px)] leading-tight font-semibold tracking-[-.045em]">
                        Good {hour < 12 ? 'morning' : hour < 18 ? 'afternoon' : 'evening'}, {auth.user.name}
                    </h1>
                </div>
            </div>
            <DirectoryNotice home />
            <Management report={management} />
            <section
                aria-label="My work"
                className="panel mt-5 grid divide-y overflow-hidden sm:grid-cols-3 sm:divide-x sm:divide-y-0"
            >
                {queues.map(([key, label, Icon, color]) => (
                    <Link
                        key={key}
                        href={work[key].url}
                        className="group flex items-center gap-3 p-4 hover:bg-canvas focus-visible:-outline-offset-4 sm:flex-wrap sm:p-5 xl:p-6"
                    >
                        <span
                            className={'inline-flex size-9 items-center justify-center rounded-lg ' + color}
                        >
                            <Icon size={18} />
                        </span>
                        <div className="font-medium">{label}</div>
                        <div className="ml-auto text-2xl leading-none font-semibold tracking-[-.04em] sm:text-[30px]">
                            {work[key].count}
                        </div>
                        <ArrowUpRight
                            className="hidden text-muted group-hover:text-brand xl:block"
                            size={17}
                        />
                    </Link>
                ))}
            </section>
            <div className="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_250px]">
                <section className="panel min-w-0">
                    <header className="flex flex-wrap items-center justify-between gap-2 px-4 py-4 sm:px-5">
                        <h2 className="mr-auto text-base font-semibold tracking-tight">Recent work</h2>
                        <select
                            aria-label="Recent work source"
                            className="field w-auto text-[13px]"
                            value={referrals ? 'broker' : 'all'}
                            onChange={(event) => {
                                if (event.target.value === 'broker') params.set('recent', 'broker');
                                else params.delete('recent');
                                router.get('/', Object.fromEntries(params), { preserveScroll: true });
                            }}
                        >
                            <option value="all">All sources</option>
                            <option value="broker">Broker referrals</option>
                        </select>
                        <Link
                            href={referrals ? '/leads?view=all&source=broker' : '/leads?view=all'}
                            className="inline-flex items-center gap-1.5 text-[13px] font-medium text-brand hover:underline"
                        >
                            {referrals ? 'View all referrals' : 'View all leads'}
                            <ArrowRight size={15} />
                        </Link>
                    </header>
                    <ReferralTable records={recent} recent />
                </section>
                <section className="panel row-start-1 overflow-hidden xl:col-start-2">
                    <h2 className="border-b px-5 py-4 text-base font-semibold tracking-tight">
                        Lead views & calls
                    </h2>
                    <nav aria-label="Lead overview" className="grid divide-y sm:grid-cols-2 xl:grid-cols-1">
                        {shortcuts.map(([label, Icon, count, href]) => (
                            <Link
                                key={label}
                                href={href}
                                className="flex items-center gap-3 px-5 py-3.5 hover:bg-canvas hover:text-brand focus-visible:-outline-offset-4"
                            >
                                <Icon size={16} className="text-muted" />
                                {label}
                                <span className="ml-auto font-semibold tabular-nums">{count}</span>
                            </Link>
                        ))}
                    </nav>
                </section>
            </div>
        </>
    );
}
