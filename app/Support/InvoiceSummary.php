<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Validation\ValidationException;

final class InvoiceSummary
{
    /**
     * Replay only eligible receipts in received date / ID order against the immutable due schedule.
     * Stored splits are evidence to compare, never an input to the allocation calculation.
     *
     * @return array{
     *     dues:list<array<string,mixed>>, splits:array<int,array<int,int>>,
     *     changes:array<int,array{old:array<int,int>,new:array<int,int>}>
     * }
     */
    public static function allocate(Invoice $invoice, string $asOf = '9999-12-31'): array
    {
        $invoice->loadMissing(['dues', 'receipts.allocations']);
        $dues = [];
        $positions = [];
        foreach ($invoice->dues as $due) {
            $positions[$due->id] = $due->position;
            $dues[] = [
                'id' => $due->id, 'position' => $due->position, 'kind' => $due->kind,
                'due_date' => $due->due_date->toDateString(), 'amount_cents' => $due->amount_cents,
                'paid_cents' => 0, 'balance_cents' => $due->amount_cents,
            ];
        }
        if (array_sum(array_column($dues, 'amount_cents')) !== $invoice->total_cents) {
            self::mismatch();
        }

        $splits = $changes = [];
        $index = 0;
        foreach ($invoice->receipts as $receipt) {
            if ($receipt->received_on->toDateString() > $asOf) {
                break;
            }
            $remaining = $receipt->amount_cents;
            $new = [];
            while ($remaining > 0) {
                if (! isset($dues[$index])) {
                    self::mismatch();
                }
                $part = min($remaining, $dues[$index]['balance_cents']);
                $new[$dues[$index]['position']] = $part;
                $dues[$index]['paid_cents'] += $part;
                $dues[$index]['balance_cents'] -= $part;
                $remaining -= $part;
                if (! $dues[$index]['balance_cents']) {
                    $index++;
                }
            }
            $splits[$receipt->id] = $new;
            $old = [];
            foreach ($receipt->allocations as $portion) {
                if (! isset($positions[$portion->due_id]) || $portion->amount_cents < 1) {
                    self::mismatch();
                }
                $old[$positions[$portion->due_id]] = $portion->amount_cents;
            }
            if ($old != $new) {
                $changes[$receipt->id] = compact('old', 'new');
            }
        }

        return compact('dues', 'splits', 'changes');
    }

    /**
     * Total receipts independently from dues so a split payment only counts once.
     *
     * @return array{
     *     total_cents:int, paid_cents:int, balance_cents:int, overdue_cents:int, today_cents:int,
     *     status:string, next_due:?array{due_date:string, balance_cents:int, overdue:bool},
     *     dues:list<array<string,mixed>>, receipts:list<array<string,mixed>>, allocation_review:bool
     * }|null
     */
    public static function forInvoice(Invoice $invoice, string $asOf): ?array
    {
        if ($invoice->issued_on->toDateString() > $asOf) {
            return null;
        }
        $invoice->loadMissing('receipts.actor:id,name');
        $projection = self::allocate($invoice, $asOf);
        $paid = 0;
        $receipts = [];
        foreach ($invoice->receipts as $receipt) {
            if (! isset($projection['splits'][$receipt->id])) {
                break;
            }
            if (isset($projection['changes'][$receipt->id]) && array_sum($projection['changes'][$receipt->id]['old']) !== $receipt->amount_cents) {
                self::mismatch();
            }
            $parts = [];
            foreach ($projection['splits'][$receipt->id] as $position => $cents) {
                $parts[] = ['position' => $position, 'amount_cents' => $cents];
            }
            $paid += $receipt->amount_cents;
            $receipts[] = [
                'id' => $receipt->id, 'amount_cents' => $receipt->amount_cents, 'received_on' => $receipt->received_on->toDateString(),
                'reference' => $receipt->reference, 'actor' => $receipt->actor->name, 'allocations' => $parts,
            ];
        }

        $overdue = $today = 0;
        $next = null;
        foreach ($projection['dues'] as $row) {
            $balance = $row['balance_cents'];
            if (! $balance) {
                continue;
            }
            $date = $row['due_date'];
            $next ??= ['due_date' => $date, 'balance_cents' => $balance, 'overdue' => $date < $asOf];
            if ($date < $asOf) {
                $overdue += $balance;
            } elseif ($date === $asOf) {
                $today += $balance;
            }
        }

        return [
            'total_cents' => $invoice->total_cents,
            'paid_cents' => $paid,
            'balance_cents' => $invoice->total_cents - $paid,
            'overdue_cents' => $overdue,
            'today_cents' => $today,
            'status' => $paid === 0 ? 'Unpaid' : ($paid === $invoice->total_cents ? 'Paid' : 'Part paid'),
            'next_due' => $next,
            'dues' => $projection['dues'],
            'receipts' => $receipts,
            'allocation_review' => (bool) $projection['changes'],
        ];
    }

    private static function mismatch(): never
    {
        throw ValidationException::withMessages(['save' => 'The stored amounts do not reconcile. Review billing history before continuing.']);
    }
}
