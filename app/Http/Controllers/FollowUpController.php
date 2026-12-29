<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Task;
use App\Support\ActionReceipt;
use App\Support\ActivityWriter;
use App\Support\BusinessClock;
use App\Support\DealStages;
use App\Support\History;
use App\Support\Outreach;
use App\Support\QuoteWorkflow;
use App\Support\SalesOutreach;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FollowUpController extends Controller
{
    public function __construct(private readonly BusinessClock $clock) {}

    public function update(Request $request, Deal $deal): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:decline,postpone,resume'],
            'version' => ['required', 'integer', 'min:1'],
            'quote_id' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required_if:action,decline', 'nullable', 'string', 'max:500'],
            'due_at' => ['required_if:action,postpone', 'nullable', 'string'],
            'due_offset' => ['nullable', 'string'],
            'assignee_id' => ['required_if:action,postpone', 'nullable', 'integer', 'min:1'],
        ]);

        ActionReceipt::run($request, "follow-up:{$deal->id}", function () use ($request, $deal, $data): array {
            $lead = Lead::lockForUpdate()->findOrFail($deal->lead_id);
            $job = Deal::where('contact_id', $lead->contact_id)->lockForUpdate()->findOrFail($deal->id);
            $lead->setRelation('deal', $job);
            $before = $job->follow_up_status;
            $resume = $data['action'] === 'resume';
            $canChange = $resume ? $before !== 'active' : $before === 'active';
            if ($job->version !== (int) $data['version'] || (int) ($data['quote_id'] ?? 0) !== (int) $job->current_quote_id
                || ! DealStages::canQuote($lead) || $job->accepted_quote_id || ! $canChange) {
                throw ValidationException::withMessages(['version' => 'This deal changed. Reload and review its current status.']);
            }

            $actor = $request->user();
            $key = $request->input('request_key');
            $source = $job;
            $changes = [];
            $now = $this->clock->now();
            if ($data['action'] !== 'postpone') {
                $job->follow_up_at = null;
            }
            $job->follow_up_reason = $resume ? null : ($data['reason'] ?? null);
            if ($resume) {
                $type = $before === 'declined' ? 'reopened' : 'resumed';
                $job->follow_up_status = 'active';
                if ($before === 'postponed') {
                    $changes['Canceled reminders'] = SalesOutreach::cancel($lead, 'Resumed early');
                }
            } elseif ($data['action'] === 'decline') {
                $quote = QuoteWorkflow::currentGiven($job, (int) $job->current_quote_id);
                if ($lead->stage !== 'Pending' || $quote->declined_at) {
                    throw ValidationException::withMessages(['quote_id' => 'Choose a current, undecided quote.']);
                }
                $source = $quote;
                $quote->update(['declined_at' => $now->utc(), 'revision' => $quote->revision + 1]);
                $changes['Quote version'] = $quote->version;
                $changes['Canceled follow-ups'] = SalesOutreach::cancel($lead, 'Quote declined');
                $job->follow_up_status = $type = 'declined';
            } else {
                SalesOutreach::ensureAllowed($lead);
                $changes['Canceled follow-ups'] = SalesOutreach::cancel($lead, 'Replaced by agreed follow-up');
                $call = filled(Outreach::for($lead)['phone']);
                $result = (new ActivityWriter($lead, $actor, $key, $now))->execute('schedule', [
                    ...$data, 'kind' => $call ? 'call' : 'task', 'subject' => 'Follow up on postponed deal',
                ], null);
                $task = Task::findOrFail($result['task_id']);
                if (! $call) {
                    $task->update(['sales_follow_up' => true]);
                }
                $job->follow_up_at = $task->due_at;
                $changes['Due'] = $task->due_at->setTimezone($now->timezone)->format('M j, Y g:i a T');
                $changes['Assignee'] = $task->assignee->name;
                $job->follow_up_status = $type = 'postponed';
            }

            $job->version++;
            $job->save();
            if ($type !== 'postponed') {
                $lead->increment('version');
            }
            History::record($lead, $actor, $type, array_filter([
                'Follow-up' => ['old' => ucfirst($before), 'new' => ucfirst($job->follow_up_status)],
                'Reason' => $job->follow_up_reason, ...$changes,
            ], fn ($value) => $value !== null), $source, $key);

            return ['deal_id' => $job->id];
        });

        return back()->with('success', 'Follow-up updated.');
    }

    public function preference(Request $request, Contact $contact): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:restrict,allow'],
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['required_if:action,allow', 'nullable', 'string', 'max:500'],
        ]);

        ActionReceipt::run($request, "preference:{$contact->id}", function () use ($request, $contact, $data): array {
            $person = Contact::lockForUpdate()->findOrFail($contact->id);
            $restrict = $data['action'] === 'restrict';
            if ($person->version !== (int) $data['version'] || $restrict === (bool) $person->do_not_contact_at) {
                throw ValidationException::withMessages(['version' => 'Reload to review the latest contact preference.']);
            }
            $person->do_not_contact_at = $restrict ? $this->clock->now()->utc() : null;
            $person->version++;
            $person->save();
            foreach ($person->leads()->orderBy('id')->lockForUpdate()->get() as $lead) {
                $changes = $restrict ? ['Canceled follow-ups' => SalesOutreach::cancel($lead, 'Do not contact')] : [];
                if (isset($data['reason'])) {
                    $changes[$restrict ? 'Reason' : 'Documented permission'] = $data['reason'];
                }
                $lead->increment('version');
                History::record($lead, $request->user(), $restrict ? 'restricted' : 'permission', $changes, $person, $request->input('request_key'));
            }

            return ['contact_id' => $person->id];
        });

        return back()->with('success', 'Customer preference updated across all linked inquiries.');
    }
}
