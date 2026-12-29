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
        $logo = $this->logo();
        $streams = [];

        foreach ($pages as $index => $rows) {
            $page = $logo ? "q 144 0 0 24 40 738 cm /Logo Do Q\n" : $this->text(40, 746, 'Leviosa Boost', 15, true);
            $page .= $this->text(435, 746, 'Issued '.$invoice['issued_on'].' · USD');
            $page .= "0.231 0.561 0.784 rg 40 726 532 1.5 re f\n";
            $page .= $this->text(40, 699, 'Invoice '.$invoice['number'], 19, true);
            foreach ([[40, 'Customer', $customer], [274, 'Service', $service]] as [$x, $label, $lines]) {
                $page .= $this->text($x, 678, $label, 9);
                foreach ($lines as $line => $value) {
                    $page .= $this->text($x, 663 - $line * 14, $value, 10, true);
                }
            }
            $page .= $this->text(40, $summaryY, 'As of '.$asOf.' · '.$invoice['status']);
            $page .= '0.91 0.96 0.99 rg 40 '.($summaryY - 61)." 532 50 re f\n";
            foreach (['total', 'paid', 'balance', 'overdue'] as $i => $key) {
                $x = 52 + 132 * $i;
                $page .= $this->text($x, $summaryY - 28, ucfirst($key), 9);
                $page .= $this->text($x, $summaryY - 47, QuoteTerms::dollars($invoice[$key.'_cents']), 12, true);
            }
            if ($invoice['allocation_review']) {
                $page .= $this->text(40, $summaryY - 79, 'Payment splits need review. Verify the schedule before using this statement for collections.', 10, true);
            }
            $page .= $this->text(40, $tableY + 4, 'Payment schedule', 13, true);
            $page .= '0.96 0.97 0.98 rg 40 '.($tableY - 30)." 532 22 re f\n";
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
                $page .= '0.86 0.90 0.93 rg 40 '.($y - 8)." 532 0.5 re f\n";
            }
            $page .= $this->text(40, 36, 'Leviosa Boost', 9, true);
            $streams[] = $page.$this->text(508, 36, 'Page '.($index + 1).' of '.count($pages), 9);
        }

        return $this->document($streams, $logo);
    }

    /** Reuse the bundled indexed PNG's compressed pixels in PDF without an image library. */
    private function logo(): ?string
    {
        $path = public_path('leviosa-boost.png');
        $png = is_readable($path) ? file_get_contents($path) : '';
        if (! $png || strlen($png) < 33 || substr($png, 24, 5) !== "\x08\x03\x00\x00\x00") {
            return null;
        }
        ['width' => $width, 'height' => $height] = unpack('Nwidth/Nheight', $png, 16);
        $palette = $pixels = '';
        for ($offset = 33; $offset + 12 <= strlen($png); $offset += 12 + $length) {
            $length = unpack('N', $png, $offset)[1];
            $type = substr($png, $offset + 4, 4);
            if ($type === 'PLTE') {
                $palette = substr($png, $offset + 8, $length);
            } elseif ($type === 'IDAT') {
                $pixels .= substr($png, $offset + 8, $length);
            }
        }
        if ($palette === '' || $pixels === '') {
            return null;
        }
        $last = intdiv(strlen($palette), 3) - 1;

        return "<< /Type /XObject /Subtype /Image /Width $width /Height $height /BitsPerComponent 8 "
            ."/ColorSpace [/Indexed /DeviceRGB $last <".bin2hex($palette).'>] /Filter /FlateDecode '
            ."/DecodeParms << /Predictor 15 /Columns $width >> /Length ".strlen($pixels)." >>\nstream\n".$pixels."\nendstream";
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

        return "BT 0.204 0.286 0.369 rg /$font $size Tf $x $y Td ($value) Tj ET\n";
    }

    /** @param list<string> $streams */
    private function document(array $streams, ?string $logo): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $resources = '/Font << /F1 3 0 R /F2 4 0 R >>';
        if ($logo) {
            $objects[5] = $logo;
            $resources .= ' /XObject << /Logo 5 0 R >>';
        }
        $children = [];
        foreach ($streams as $stream) {
            $id = count($objects) + 1;
            $children[] = "$id 0 R";
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << '.$resources.' >> /Contents '.($id + 1).' 0 R >>';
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
