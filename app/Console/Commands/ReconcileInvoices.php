<?php

namespace App\Console\Commands;

use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\DemoDataset;
use App\Support\InvoiceLedger;
use App\Support\InvoiceSummary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReconcileInvoices extends Command
{
    protected $signature = 'invoices:reconcile {--invoice= : Limit to one invoice ID}
        {--apply : Review and confirm changes to one invoice} {--actor= : Admin user ID for the audit history}';

    protected $description = 'Preview differences between stored and chronological payment splits';

    public function handle(DemoDataset $dataset, BusinessClock $clock): int
    {
        $dataset->assertStorage();
        $id = $this->option('invoice');
        $apply = $this->option('apply');
        if ($id !== null && (! ctype_digit($id) || ! Invoice::whereKey($id)->exists())) {
            $this->error('Choose an existing invoice ID.');

            return self::FAILURE;
        }
        if ($apply) {
            $actor = User::find($this->option('actor'));
            if (! $id || ! $actor?->can('admin')) {
                $this->error('Applying changes requires one --invoice ID and an active admin --actor ID.');

                return self::FAILURE;
            }
        } else {
            $this->info('Dry run. No changes will be made.');
        }
        $generation = DemoState::sole()->generation;
        $found = false;
        $invoices = Invoice::with(['dues', 'receipts.allocations'])->when($id, fn ($query) => $query->whereKey($id));
        foreach ($invoices->lazyById(100) as $invoice) {
            try {
                $changes = InvoiceSummary::allocate($invoice)['changes'];
                if (! $changes) {
                    continue;
                }
                $found = true;
                foreach ($changes as $receipt => $change) {
                    $this->line("{$invoice->number} · receipt #{$receipt} · ".InvoiceLedger::describeSplit($change['old']).' → '.InvoiceLedger::describeSplit($change['new']));
                }
                if (! $apply || ! $this->confirm("Apply these changes to {$invoice->number}?")) {
                    continue;
                }

                DB::transaction(function () use ($invoice, $generation, $changes, $actor, $clock): void {
                    $current = Invoice::lockForUpdate()->find($invoice->id);
                    if (! $current || DemoState::sole()->generation !== $generation || InvoiceSummary::allocate($current)['changes'] !== $changes) {
                        throw ValidationException::withMessages(['save' => 'The invoice changed. Run the review again.']);
                    }
                    if (! $actor->fresh()?->can('admin')) {
                        throw ValidationException::withMessages(['save' => 'The admin account is no longer authorized.']);
                    }
                    InvoiceLedger::applySplits($current, $actor, $changes, (string) Str::uuid(), $clock->now()->utc());
                });
                $this->info('Payment splits reconciled and logged.');
            } catch (ValidationException $error) {
                $this->error($invoice->number.' · '.$error->getMessage());

                return self::FAILURE;
            }
        }
        if (! $found) {
            $this->info('No differences found.');
        }

        return self::SUCCESS;
    }
}
