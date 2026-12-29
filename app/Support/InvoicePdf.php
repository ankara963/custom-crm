<?php

namespace App\Support;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final readonly class InvoicePdf
{
    public function __construct(private BusinessClock $clock) {}

    /** @param array<string,mixed> $invoice */
    public function render(array $invoice): string
    {
        $html = view('invoices.pdf', [
            'invoice' => $invoice, 'asOf' => $this->clock->now()->toDateString(),
        ])->render();
        $result = Process::path(base_path())->timeout(25)->input($html)
            ->run(['node', resource_path('js/render-invoice.mjs')]);
        if (! $result->successful() || ! str_starts_with($result->output(), '%PDF-')) {
            throw new RuntimeException('Unable to print the local sample. Check Node and Playwright Chromium or Chrome.');
        }

        return $result->output();
    }
}
