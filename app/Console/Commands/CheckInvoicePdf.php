<?php

namespace App\Console\Commands;

use App\Support\InvoicePdf;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('invoices:check-pdf')]
#[Description('Render a synthetic invoice in PHP without reading or writing CRM records')]
class CheckInvoicePdf extends Command
{
    public function handle(InvoicePdf $renderer): int
    {
        $dues = [];
        foreach (['2027-01-15', '2027-01-22', '2027-02-22', '2027-03-22'] as $i => $date) {
            $dues[] = [
                'position' => $i + 1, 'kind' => $i === 0 ? 'deposit' : 'installment',
                'due_date' => $date, 'amount_cents' => 25000,
                'paid_cents' => $i === 0 ? 25000 : 0, 'balance_cents' => $i === 0 ? 0 : 25000,
            ];
        }

        try {
            $pdf = $renderer->render([
                'number' => 'SAMPLE-0001', 'customer_name' => 'QA Riley Demo', 'service_name' => 'Quick credit repair',
                'issued_on' => '2027-01-15', 'status' => 'Part paid', 'allocation_review' => false,
                'total_cents' => 100000, 'paid_cents' => 25000, 'balance_cents' => 75000, 'overdue_cents' => 0, 'dues' => $dues,
            ]);
            if (! InvoicePdf::isComplete($pdf)) {
                $this->error('Invalid invoice PDF.');

                return self::FAILURE;
            }
        } catch (Throwable) {
            $this->error('Invoice PDF generation failed.');

            return self::FAILURE;
        }
        $this->info('Invoice PDF rendered successfully. No records were accessed.');

        return self::SUCCESS;
    }
}
