import { useForm, usePage } from '@inertiajs/react';
import { CalendarDays, CheckCheck, LoaderCircle, Phone, X } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { pretty } from './Common';
import { requestKey } from './LeadForm';

const titles = {
    call: 'Log call',
    email: 'Log past email',
    note: 'Add note',
    schedule: 'Schedule',
    complete: 'Complete task',
    reassign: 'Reassign',
    cancel: 'Cancel task',
    reschedule: 'Reschedule',
};

export function TaskActions({ lead, task }) {
    const [action, setAction] = useState(null);
    if (task.state !== 'open' || lead.parked_at) return null;
    const call = task.kind === 'call';
    if ((call || task.sales_follow_up) && lead.outreach.blocked) {
        const href = lead.deal?.id ? '/deals/' + lead.deal.id + '#follow-up' : '#follow-up';
        return (
            <a className="text-[13px] font-medium text-brand underline" href={href}>
                Review paused follow-up
            </a>
        );
    }
    return (
        <div className="flex flex-wrap items-center gap-1">
            <button className="btn" onClick={() => setAction(call ? 'call' : 'complete')}>
                {call ? <Phone size={14} /> : <CheckCheck size={15} />}
                {call ? titles.call : titles.complete}
            </button>
            {['reschedule', 'reassign', 'cancel'].map((key) => (
                <button key={key} className="btn btn-ghost px-2" onClick={() => setAction(key)}>
                    {titles[key]}
                </button>
            ))}
            {action && (
                <ActivityPanel lead={lead} task={task} action={action} onClose={() => setAction(null)} />
            )}
        </div>
    );
}

function initialData(props, lead, action, task, cold) {
    const { now, today, auth, generation } = props;
    const tomorrow = new Date(today + 'T00:00Z');
    tomorrow.setUTCDate(tomorrow.getUTCDate() + 1);
    const due = tomorrow.toISOString().slice(0, 10) + 'T10:00';
    const common = { generation, request_key: requestKey(), ...(task && { revision: task.revision }) };
    const assigned = task?.assignee_id ?? lead.owner_id;
    const contact = {
        direction: lead.outreach.blocked ? 'inbound' : 'outbound',
        participant_id: task?.assignee_id ?? auth.user.id,
        occurred_at: now,
        summary: '',
        outcome: '',
    };
    switch (action) {
        case 'schedule':
            return {
                ...common,
                cold,
                kind: cold ? 'call' : 'task',
                subject: cold ? 'Call ' + lead.name : '',
                assignee_id: assigned,
                due_at: due,
            };
        case 'reschedule':
            return { ...common, due_at: due };
        case 'reassign':
            return { ...common, assignee_id: '' };
        case 'cancel':
            return { ...common, reason: '' };
        case 'complete':
            return { ...common, disposition: '' };
        case 'note':
            return { ...common, kind: action, summary: '' };
        case 'email':
            return { ...common, ...contact, kind: action, subject: '' };
        case 'call':
            return {
                ...common,
                ...contact,
                kind: action,
                task_id: task?.id ?? null,
                cold,
                next: 'none',
                reason: '',
                due_at: due,
                assignee_id: assigned,
            };
    }
}

export default function ActivityPanel({
    lead,
    task = null,
    callChoices = [],
    action,
    cold = false,
    previous,
    onClose,
}) {
    const { props } = usePage();
    const { staff, timezone, callOutcomes } = props;
    const dialog = useRef(null);
    const focusError = useRef(false);
    const [initial] = useState(() => initialData(props, lead, action, task, cold && !lead.outreach.blocked));
    const form = useForm(initial);
    const { data, errors, processing, isDirty } = form;
    const stale = errors.generation || errors.revision || errors.request_key;
    const general = stale || errors.save || errors.outreach || errors.phone || errors.task_id || errors.cold;
    const blocked = lead.outreach.blocked;
    const phoneRequired =
        (action === 'schedule' && data.kind === 'call') ||
        (action === 'reschedule' && task?.kind === 'call') ||
        data.next === 'callback';
    const missingPhone = phoneRequired && !lead.outreach.phone;
    const prohibited = blocked && (phoneRequired || data.direction === 'outbound' || !!data.task_id);
    const choices = staff.filter((person) => person.active).map((person) => [person.id, person.name]);
    const currentTask = callChoices.length
        ? callChoices.find((item) => item.id === Number(data.task_id))
        : task;
    const last = previous ?? currentTask?.previous_task?.interaction;
    const interaction = ['call', 'email', 'note'].includes(action);

    useLayoutEffect(() => {
        const element = dialog.current;
        element.showModal();
        element.querySelector('.field:not(:disabled)')?.focus();
        return () => element.close();
    }, []);

    useLayoutEffect(() => {
        if (processing || !focusError.current || !Object.keys(errors).length) return;
        dialog.current?.querySelector('[role=alert], [aria-invalid=true]')?.focus();
        focusError.current = false;
    }, [processing, errors]);

    function close() {
        if (processing || (isDirty && !window.confirm('Discard these unsaved activity details?'))) return;
        onClose();
    }

    function change(event) {
        const { name, value } = event.target;
        const patch = { [name]: value };
        if (name === 'outcome' && action === 'call') patch.next = value === 'No answer' ? '' : 'none';
        if (name === 'task_id') {
            const selected = callChoices.find((item) => item.id === Number(value));
            patch.task_id = selected?.id ?? null;
            patch.revision = selected?.revision;
            patch.participant_id = selected?.assignee_id ?? props.auth.user.id;
        }
        if (name === 'due_at') patch.due_offset = '';
        if (name === 'occurred_at') patch.occurred_offset = '';
        form.setData((current) => ({ ...current, ...patch }));
        form.clearErrors(...Object.keys(patch), 'save');
    }

    function submit(event) {
        event.preventDefault();
        if (processing || stale || missingPhone || prohibited) return;
        const resource = interaction ? 'interactions' : task ? 'tasks/' + task.id + '/' + action : 'tasks';
        form.transform((values) => {
            if (action !== 'call') return values;
            const { due_at, due_offset, assignee_id, reason, ...base } = values;
            if (values.next === 'callback') return { ...base, due_at, due_offset, assignee_id };
            if (values.next === 'stop') return { ...base, reason };
            return base;
        });
        form.post('/leads/' + lead.id + '/' + resource, {
            preserveScroll: true,
            onSuccess: () => onClose(true),
            onError: () => {
                focusError.current = true;
            },
            onNetworkError: () => {
                focusError.current = true;
                form.setError(
                    'save',
                    'Connection lost. Retry with the same details to check whether this activity was saved.',
                );
                return false;
            },
        });
    }

    function field(name, label, { options, lines, optional, ...attributes } = {}) {
        const id = 'activity-' + name;
        const Tag = options ? 'select' : lines ? 'textarea' : 'input';
        return (
            <div className="min-w-0">
                <label className="label" htmlFor={id}>
                    {label}
                    {optional && <span className="ml-1 font-normal text-muted">(optional)</span>}
                </label>
                <Tag
                    className="field"
                    id={id}
                    name={name}
                    value={data[name] ?? ''}
                    onChange={change}
                    rows={lines}
                    required={!optional}
                    aria-invalid={!!errors[name]}
                    aria-describedby={errors[name] ? id + '-error' : undefined}
                    {...attributes}
                >
                    {options
                        ? options.map(([value, text]) => (
                              <option key={value} value={value}>
                                  {text}
                              </option>
                          ))
                        : undefined}
                </Tag>
                {errors[name] && (
                    <p className="error" id={id + '-error'}>
                        {errors[name]}
                    </p>
                )}
            </div>
        );
    }

    function instant(name, label) {
        const offsets = errors[name]?.match(/[+-]\d\d:\d\d/g);
        return (
            <>
                {field(name, label, { type: 'datetime-local' })}
                {offsets &&
                    field(name.replace('_at', '_offset'), 'UTC offset', {
                        options: [
                            ['', 'Choose offset'],
                            ...offsets.map((offset) => [offset, 'UTC' + offset]),
                        ],
                    })}
            </>
        );
    }

    const schedule = (
        <>
            {instant('due_at', 'Due date and time')}
            {field('assignee_id', 'Assignee', { options: choices })}
        </>
    );
    return (
        <dialog
            ref={dialog}
            aria-labelledby="activity-title"
            className="fixed inset-y-0 right-0 left-auto m-0 h-dvh max-h-dvh w-[30rem] max-w-full bg-white text-ink shadow-xl backdrop:backdrop-blur-none"
            onCancel={(event) => {
                event.preventDefault();
                close();
            }}
        >
            <form className="flex h-full flex-col" noValidate onSubmit={submit}>
                <header className="dialog-header">
                    <h2 id="activity-title">{titles[action]}</h2>
                    <button
                        type="button"
                        disabled={processing}
                        className="icon-btn"
                        aria-label="Close activity"
                        onClick={close}
                    >
                        <X size={17} />
                    </button>
                </header>
                <div className="min-h-0 flex-1 overflow-y-auto">
                    <div className="space-y-1 border-b bg-canvas px-5 py-4 text-[13px] text-muted">
                        <div className="text-base font-semibold text-ink">
                            {lead.outreach.name || lead.name}
                        </div>
                        {task && !callChoices.length && (
                            <div className="flex items-center gap-2">
                                <CalendarDays size={14} />
                                {task.subject} · {pretty(task.due_at, timezone, true)}
                            </div>
                        )}
                        {blocked && ['call', 'email', 'schedule'].includes(action) && (
                            <p className="text-amber-900">
                                {action === 'schedule'
                                    ? 'Internal work only. Outbound contact and sales reminders are paused.'
                                    : 'Outbound contact is paused. You can record incoming calls and emails.'}
                            </p>
                        )}
                        {!blocked && (action === 'call' || phoneRequired) && (
                            <>
                                <p>{lead.outreach.phone || 'No current phone'}</p>
                                {lead.outreach.phone_conflict && (
                                    <p className="text-amber-800">
                                        Phone differs from the original inquiry. Review before calling.
                                    </p>
                                )}
                                {missingPhone && (
                                    <p role="alert" className="error">
                                        Add a phone to the{' '}
                                        {lead.outreach.contact_id ? 'linked contact' : 'inquiry'} to schedule
                                        a call.
                                    </p>
                                )}
                            </>
                        )}
                        {action === 'email' && (
                            <div className="wrap-anywhere">
                                <p>{lead.outreach.email || 'No current email'}</p>
                                <p>
                                    {lead.deal
                                        ? 'Deal #' + lead.deal.id + ' · ' + lead.deal.name
                                        : 'Lead #' + lead.id}
                                </p>
                            </div>
                        )}
                        {last && (
                            <p>
                                Previous call · {last.outcome} · {pretty(last.occurred_at, timezone, true)}
                            </p>
                        )}
                        {action === 'email' && <p>Record a past email here. No message will be sent.</p>}
                        {action === 'reschedule' && <p>Change the time without recording an attempt.</p>}
                        {action === 'cancel' && (
                            <p>This will move the task to Closed Activities and keep its history.</p>
                        )}
                    </div>
                    <fieldset disabled={processing} className="dialog-body min-w-0">
                        {general && (
                            <div
                                role="alert"
                                tabIndex={-1}
                                className="rounded-md bg-red-50 p-3 text-sm text-red-900"
                            >
                                {general}{' '}
                                {stale && (
                                    <button
                                        type="button"
                                        className="font-semibold underline"
                                        onClick={() => location.reload()}
                                    >
                                        Reload
                                    </button>
                                )}
                            </div>
                        )}
                        {callChoices.length > 0 &&
                            field('task_id', 'Scheduled call to complete', {
                                optional: true,
                                options: [
                                    ['', 'Separate call · keep scheduled calls open'],
                                    ...callChoices.map((t) => [
                                        t.id,
                                        t.subject +
                                            ' · ' +
                                            pretty(t.due_at, timezone, true) +
                                            ' · ' +
                                            t.assignee.name,
                                    ]),
                                ],
                            })}
                        {action === 'note' &&
                            field('summary', 'Note', {
                                lines: 6,
                                maxLength: 4000,
                                placeholder: 'Add context for the team',
                            })}
                        {(action === 'call' || action === 'email') && (
                            <>
                                <div className="grid grid-cols-2 gap-3">
                                    {field('direction', 'Direction', {
                                        disabled: blocked,
                                        options: blocked
                                            ? [['inbound', 'Inbound']]
                                            : [
                                                  ['outbound', 'Outbound'],
                                                  ['inbound', 'Inbound'],
                                              ],
                                    })}
                                    {field(
                                        'participant_id',
                                        action === 'email'
                                            ? data.direction === 'inbound'
                                                ? 'To (staff)'
                                                : 'From (staff)'
                                            : 'Performed by',
                                        { options: choices },
                                    )}
                                </div>
                                {action === 'email' && (
                                    <p className="text-[13px] wrap-anywhere">
                                        {data.direction === 'inbound' ? 'From' : 'To'}{' '}
                                        {lead.outreach.name || lead.name}
                                    </p>
                                )}
                                <p className="text-[13px] text-muted">
                                    Recorded by {props.auth.user.name} · {timezone.replaceAll('_', ' ')}
                                </p>
                                {instant('occurred_at', 'Occurred at')}
                                {action === 'email' && field('subject', 'Subject', { maxLength: 200 })}
                                {action === 'email'
                                    ? field('outcome', 'Outcome', { maxLength: 100 })
                                    : field('outcome', 'Outcome', {
                                          options: [
                                              ['', 'Choose outcome'],
                                              ...callOutcomes.map((value) => [value, value]),
                                          ],
                                      })}
                                {field('summary', 'Summary', { lines: 3, optional: true, maxLength: 2000 })}
                            </>
                        )}
                        {action === 'call' && (
                            <>
                                {field('next', 'Next step', {
                                    options: [
                                        ...(data.outcome === 'No answer'
                                            ? [['', 'Choose next step']]
                                            : [['none', 'No callback']]),
                                        ...(!blocked ? [['callback', 'Schedule callback']] : []),
                                        ['stop', 'Stop attempts'],
                                    ],
                                })}
                                {data.next === 'callback' && schedule}
                                {data.next === 'stop' &&
                                    field('reason', 'Reason to stop', { lines: 2, maxLength: 500 })}
                            </>
                        )}
                        {action === 'schedule' && (
                            <>
                                {field('kind', 'Activity type', {
                                    options: blocked
                                        ? [['task', 'Internal task']]
                                        : [
                                              ['task', 'Task'],
                                              ['call', 'Call'],
                                          ],
                                    disabled: cold || blocked,
                                })}
                                {field('subject', 'Subject', { maxLength: 200 })}
                                {schedule}
                            </>
                        )}
                        {action === 'reschedule' && instant('due_at', 'Due date and time')}
                        {action === 'cancel' &&
                            field('reason', 'Cancellation reason', { lines: 3, maxLength: 500 })}
                        {action === 'complete' &&
                            field('disposition', 'Result', { lines: 3, maxLength: 500, optional: true })}
                        {action === 'reassign' &&
                            field('assignee_id', 'New assignee', {
                                options: [
                                    ['', 'Choose assignee'],
                                    ...choices.filter(([id]) => id !== task.assignee_id),
                                ],
                            })}
                        {!['email', 'call'].includes(action) && (
                            <p className="text-xs leading-5 text-muted">
                                Recorded by {props.auth.user.name} · {timezone.replaceAll('_', ' ')}
                            </p>
                        )}
                    </fieldset>
                </div>
                <footer className="dialog-footer">
                    <button type="button" className="btn btn-ghost" onClick={close} disabled={processing}>
                        Back
                    </button>
                    <button
                        className={'btn ' + (action === 'cancel' ? 'btn-danger' : 'btn-primary')}
                        type="submit"
                        disabled={processing || !!stale || missingPhone || prohibited}
                    >
                        {processing && <LoaderCircle className="animate-spin" size={16} />}
                        {action === 'cancel' ? 'Cancel task' : 'Save'}
                    </button>
                </footer>
            </form>
        </dialog>
    );
}
