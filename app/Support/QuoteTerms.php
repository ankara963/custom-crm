<?php

namespace App\Support;

use App\Models\Quote;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class QuoteTerms
{
    public const MAX_ROWS = 120;

    /**
     * @param  list<array{kind:string,position:int,amount_cents:int,due_date:string}>  $rows
     */
    private function __construct(public int $cents, public string $type, public array $rows) {}

    public static function decimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public static function dollars(int $cents): string
    {
        return '$'.number_format(intdiv($cents, 100)).'.'.sprintf('%02d', $cents % 100);
    }

    public static function rowName(string $kind, int $position, bool $hasDeposit): string
    {
        return match ($kind) {
            'deposit' => 'Deposit',
            'full' => 'Pay in full',
            default => 'Installment '.($position - (int) $hasDeposit),
        };
    }

    public static function cents(string $text, string $field): int
    {
        if (! preg_match('/^([0-9]{1,9})(?:\.([0-9]{1,2}))?$/D', $text, $parts)) {
            throw ValidationException::withMessages([$field => 'Enter a USD amount with up to nine whole digits and two decimal places.']);
        }
        $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($cents < 1) {
            throw ValidationException::withMessages([$field => 'Enter an amount greater than zero.']);
        }

        return $cents;
    }

    /**
     * Validate draft input and persisted terms through the same path. Never
     * accept a client total in cents, a calculated remainder or row indexes.
     *
     * @param  array<string,mixed>  $input
     */
    public static function calculate(array $input): self
    {
        $data = Validator::make($input, [
            'amount' => ['required', 'string'],
            'payment_type' => ['required', 'in:full,installments'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_ROWS],
            'rows.*' => ['array:amount,due_date,kind'],
            'rows.*.kind' => ['required', 'in:full,deposit,installment'],
            'rows.*.amount' => ['required', 'string'],
            'rows.*.due_date' => ['required', 'date_format:Y-m-d'],
        ], [
            'rows.*.due_date.date_format' => 'Enter a valid due date.',
            'rows.*.due_date.required' => 'Choose a due date.',
            'rows.*.amount.required' => 'Enter the payment amount.',
        ])->validate();
        $total = self::cents($data['amount'], 'amount');
        $full = $data['payment_type'] === 'full';
        if ($full && count($data['rows']) !== 1) {
            throw ValidationException::withMessages(['rows' => 'Pay in full requires one payment.']);
        }

        $rows = [];
        $scheduled = 0;
        $lastDate = null;
        foreach ($data['rows'] as $index => $row) {
            $amount = self::cents($row['amount'], "rows.$index.amount");
            $date = $row['due_date'];
            if ($lastDate && $date <= $lastDate) {
                throw ValidationException::withMessages(["rows.$index.due_date" => 'Use a date after the previous payment.']);
            }
            if (! $full && $index === 0 && $row['kind'] === 'deposit') {
                if ($amount >= $total || count($data['rows']) < 2) {
                    throw ValidationException::withMessages(['rows.0.amount' => 'Leave a positive balance for at least one installment.']);
                }
            } elseif ($row['kind'] !== ($full ? 'full' : 'installment')) {
                throw ValidationException::withMessages(['rows' => 'Only one deposit is allowed, before all installments.']);
            }
            $rows[] = ['position' => $index + 1, 'kind' => $row['kind'], 'amount_cents' => $amount, 'due_date' => $date];
            $scheduled += $amount;
            $lastDate = $date;
        }
        if ($scheduled !== $total) {
            $difference = self::dollars(abs($total - $scheduled));
            throw ValidationException::withMessages(['rows' => $scheduled < $total
                ? $difference.' remaining. Schedule the full amount.'
                : 'Over by '.$difference.'. Reduce the payments.']);
        }

        return new self($total, $data['payment_type'], $rows);
    }

    public static function recheck(Quote $quote): self
    {
        $rows = [];
        foreach ($quote->rows()->orderBy('position')->lockForUpdate()->get() as $i => $row) {
            if ($row->position !== $i + 1 || $row->amount_cents <= 0) {
                throw ValidationException::withMessages(['rows' => 'Review the saved payment schedule before continuing.']);
            }
            $rows[] = ['kind' => $row->kind, 'amount' => self::decimal($row->amount_cents), 'due_date' => $row->due_date->toDateString()];
        }

        return self::calculate(['amount' => self::decimal($quote->amount_cents), 'payment_type' => $quote->payment_type, 'rows' => $rows]);
    }
}
