import { router, usePage } from '@inertiajs/react';
import { Mail, Reply } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import OutlookComposer from './OutlookComposer';
import { outlook } from './outlook';

export function emailTarget(lead) {
    return {
        ...lead.outreach,
        deal_id: lead.deal?.id,
        service: lead.deal?.service?.name ?? lead.service?.name,
        quote_number: lead.deal?.current_quote
            ? '#' + lead.deal.id + ' v' + lead.deal.current_quote.version
            : null,
    };
}

export function readRecordEmail(event, signal) {
    const scope = event.lead_id ? { lead_id: event.lead_id } : { contact_id: event.contact_id };
    return outlook('message', { event_id: event.source_id, ...scope }, { signal });
}

export default function RecordEmailAction({ outreach, event, message, primary = false }) {
    const { auth, emailRestricted, deal, lead, timezone } = usePage().props;
    const [draft, setDraft] = useState(null);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');
    const request = useRef(null);
    useEffect(() => () => request.current?.abort(), []);

    if (!auth.canOutlook || emailRestricted || outreach?.blocked || message?.outreach?.blocked) return null;
    if (!event && !outreach?.email) return null;
    if (event && (event.source_type !== 'outlook' || !event.previewable)) return null;

    function finish(text) {
        setDraft(null);
        setNotice(text || '');
        router.reload({ only: ['providerEvents', 'emailContext', 'emailRestricted'] });
    }

    async function open() {
        if (request.current) return;
        setNotice('');
        setError('');
        if (!event) {
            setDraft({ operation: 'send', recipient: outreach.email, outreach });
            return;
        }
        const controller = new AbortController();
        request.current = controller;
        setNotice('Opening Outlook…');
        try {
            const item = message ?? (await readRecordEmail(event, controller.signal)).data;
            if (controller.signal.aborted) return;
            const target = item.outreach;
            const alternateReply = !target && item.outreach_conflict && item.direction === 'inbound';
            if (
                !alternateReply &&
                (!target?.email ||
                    target.blocked ||
                    (event.lead_id
                        ? target.lead_id !== event.lead_id
                        : target.contact_id !== event.contact_id))
            ) {
                setError('The link or contact preference changed. Check the record before replying.');
                return;
            }
            setDraft({ operation: 'reply', message: item, outreach: target });
        } catch (failure) {
            if (!controller.signal.aborted) setError(failure.message);
        } finally {
            request.current = null;
            if (!controller.signal.aborted) setNotice('');
        }
    }

    return (
        <>
            <button type="button" className={primary ? 'btn btn-primary' : 'btn'} onClick={open}>
                {event ? <Reply size={15} aria-hidden /> : <Mail size={15} aria-hidden />}
                {!event
                    ? 'Send email'
                    : event.changes.Direction === 'outbound'
                      ? 'Follow up with recipient'
                      : message
                        ? 'Reply'
                        : 'Reply in Outlook'}
            </button>
            {draft && (
                <OutlookComposer
                    {...draft}
                    timezone={timezone}
                    returnLabel={deal ? 'Back to deal' : lead ? 'Back to lead' : 'Back to contact'}
                    onClose={(result) => (result?.refresh ? finish() : setDraft(null))}
                    onComplete={finish}
                />
            )}
            {notice && (
                <p className="basis-full text-[13px] text-brand" role="status">
                    {notice}
                </p>
            )}
            {error && (
                <p className="error basis-full" role="alert">
                    {error}
                </p>
            )}
        </>
    );
}
