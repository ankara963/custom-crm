<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Letter-size invoices, rendered in memory with the standard PDF fonts. */
class InvoicePdf
{
    public function __construct(private readonly BusinessClock $clock) {}

    public static function isComplete(string $bytes): bool
    {
        return str_starts_with($bytes, '%PDF-') && str_contains($bytes, '/Type /Page ')
            && str_ends_with(rtrim($bytes), '%%EOF');
    }

    /** @param array<string,mixed> $invoice */
    public function render(array $invoice): string
    {
        $asOf = $this->clock->now()->toDateString();
        $customer = $this->lines($invoice['customer_name'], 21);
        $service = $this->lines($invoice['service_name'], 28);
        $summaryY = 654 - max(count($customer), count($service)) * 14;
        $tableY = $summaryY - ($invoice['allocation_review'] ? 116 : 94);
        $perPage = max(1, intdiv($tableY - 86, 23));
        $pages = array_chunk($invoice['dues'], $perPage) ?: [[]];
        $hasDeposit = ($invoice['dues'][0]['kind'] ?? null) === 'deposit';
        $streams = [];

        foreach ($pages as $index => $rows) {
            $page = "0.06 0.38 0.30 rg 40 749 532 3 re f\n";
            $page .= $this->text(40, 712, 'Invoice '.$invoice['number'], 21, true);
            $page .= $this->text(435, 713, 'Issued '.$invoice['issued_on'].' · USD');
            foreach ([[40, 'Customer', $customer], [274, 'Service', $service]] as [$x, $label, $lines]) {
                $page .= $this->text($x, 683, $label, 9);
                foreach ($lines as $line => $value) {
                    $page .= $this->text($x, 667 - $line * 14, $value, 10, true);
                }
            }
            $page .= $this->text(40, $summaryY, 'As of '.$asOf.' · '.$invoice['status']);
            $page .= '0.92 0.97 0.95 rg 40 '.($summaryY - 61)." 532 50 re f\n";
            foreach (['total', 'paid', 'balance', 'overdue'] as $i => $key) {
                $x = 52 + 132 * $i;
                $page .= $this->text($x, $summaryY - 28, ucfirst($key), 9);
                $page .= $this->text($x, $summaryY - 47, QuoteTerms::dollars($invoice[$key.'_cents']), 12, true);
            }
            if ($invoice['allocation_review']) {
                $page .= $this->text(40, $summaryY - 79, 'Payment splits need review. Verify the schedule before using this statement for collections.', 10, true);
            }
            $page .= $this->text(40, $tableY + 4, 'Payment schedule', 13, true);
            $page .= '0.95 0.97 0.96 rg 40 '.($tableY - 30)." 532 22 re f\n";
            $columns = [47, 180, 282, 385, 480];
            foreach (['Payment', 'Due date', 'Scheduled', 'Paid', 'Remaining'] as $i => $label) {
                $page .= $this->text($columns[$i], $tableY - 23, $label, 9, true);
            }
            foreach ($rows as $pos => $row) {
                $y = $tableY - 46 - $pos * 23;
                $page .= $this->text($columns[0], $y, QuoteTerms::rowName($row['kind'], $row['position'], $hasDeposit));
                $page .= $this->text($columns[1], $y, $row['due_date']);
                foreach (['amount_cents', 'paid_cents', 'balance_cents'] as $i => $key) {
                    $page .= $this->text($columns[$i + 2], $y, QuoteTerms::dollars($row[$key]), 9);
                }
                $page .= '0.85 0.90 0.88 rg 40 '.($y - 8)." 532 0.5 re f\n";
            }
            $page .= $this->text(40, 36, 'Leviosa Boost', 9, true);
            $streams[] = $page.$this->text(508, 36, 'Page '.($index + 1).' of '.count($pages), 9);
        }

        return $this->document($streams);
    }

    /** @return list<string> */
    private function lines(string $value, int $limit): array
    {
        $value = preg_replace('/\s+/u', ' ', trim($value));
        // Preserve Latin names and punctuation. Use a readable spelling for unsupported glyphs.
        $value = preg_replace_callback('/./u', function (array $match): string {
            $char = $match[0];
            $byte = mb_convert_encoding($char, 'Windows-1252', 'UTF-8');

            return mb_convert_encoding($byte, 'UTF-8', 'Windows-1252') === $char ? $char : Str::transliterate($char);
        }, $value);
        $encoded = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');

        return explode("\n", mb_convert_encoding(wordwrap($encoded, $limit, "\n", true), 'UTF-8', 'Windows-1252'));
    }

    private function text(int $x, int $y, string $value, int $size = 10, bool $bold = false): string
    {
        $font = $bold ? 'F2' : 'F1';
        $value = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
        $value = addcslashes(preg_replace('/[\x00-\x1f\x7f]/', ' ', $value), '\\()');

        return "BT 0.08 0.19 0.16 rg /$font $size Tf $x $y Td ($value) Tj ET\n";
    }

    /** @param list<string> $streams */
    private function document(array $streams): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $children = [];
        foreach ($streams as $stream) {
            $id = count($objects) + 1;
            $children[] = "$id 0 R";
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.($id + 1).' 0 R >>';
            $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $objects[2] = '<< /Type /Pages /Count '.count($streams).' /Kids ['.implode(' ', $children).'] >>';

        // PDF cross-references are byte offsets from the start of the document.
        $pdf = "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";
        $count = count($objects) + 1;
        $xref = "xref\n0 $count\n0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "$id 0 obj\n$object\nendobj\n";
        }

        return $pdf.$xref."trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
