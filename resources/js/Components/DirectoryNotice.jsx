import { router, usePage } from '@inertiajs/react';
import { ArrowUpRight, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';

const channel = 'leviosa-directory-change';

export function notifyDirectoryChange() {
    if (!window.BroadcastChannel) return;
    const updates = new BroadcastChannel(channel);
    updates.postMessage('refresh');
    updates.close();
}

function RefreshOptions() {
    const [refreshing, setRefreshing] = useState(false);
    function refresh() {
        setRefreshing(true);
        router.reload({
            only: ['brokers', 'services'],
            preserveErrors: true,
            onFinish: () => setRefreshing(false),
        });
    }
    useEffect(() => {
        if (!window.BroadcastChannel) return;
        const updates = new BroadcastChannel(channel);
        updates.onmessage = refresh;
        return () => updates.close();
    }, []);

    return (
        <button
            type="button"
            className="inline-flex items-center gap-1 font-medium underline underline-offset-2"
            onClick={refresh}
            disabled={refreshing}
        >
            <RefreshCw size={13} />
            {refreshing ? 'Refreshing…' : 'Refresh options'}
        </button>
    );
}

export default function DirectoryNotice({ home = false, referral = false, conversion = false }) {
    const { auth, brokers, services } = usePage().props;
    const admin = auth.user.role === 'admin';
    const missing = [];
    if ((home || referral) && !brokers.some((broker) => broker.active)) {
        missing.push(['brokers', 'Broker referrals can’t be saved. Direct and Unknown are still available.']);
    }
    if (!services.some((service) => service.active)) {
        missing.push([
            'services',
            conversion
                ? 'Choose an active service before converting this lead.'
                : 'You can save inquiries, but conversion requires an active service.',
        ]);
    }
    if (!missing.length) return null;

    return (
        <section
            aria-label="Workspace setup"
            aria-live="polite"
            className={
                'space-y-2 rounded-lg border border-amber-200 bg-amber-50 text-amber-950 ' +
                (home ? 'mt-5 px-5 py-4 text-sm' : 'p-3 text-[13px]')
            }
        >
            {missing.map(([directory, effect]) => (
                <div key={directory} className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                    <p>
                        <strong>No active {directory}.</strong> {effect}
                    </p>
                    {admin && (
                        <a
                            className="inline-flex items-center gap-1 font-semibold underline underline-offset-2"
                            href={'/setup#' + directory}
                            target={home ? undefined : '_blank'}
                            rel="noopener noreferrer"
                        >
                            Set up {directory}
                            {!home && <ArrowUpRight size={14} />}
                        </a>
                    )}
                </div>
            ))}
            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs">
                {admin ? (
                    !home && <p>Setup opens in a new tab. Your draft stays here.</p>
                ) : (
                    <p>Ask your administrator to add or reactivate the missing options in Setup.</p>
                )}
                {!home && <RefreshOptions />}
            </div>
        </section>
    );
}
