<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;

final class DocumentUpload
{
    /** @return array{fileKb:int,totalKb:int} */
    public static function limits(int $fileCount = 1, int $overheadKb = 8): array
    {
        $fileKb = config('leviosa.document_max_kb');
        $fileBytes = ini_parse_quantity(ini_get('upload_max_filesize'));
        $postBytes = ini_parse_quantity(ini_get('post_max_size'));

        if ($fileBytes > 0) {
            $fileKb = min($fileKb, intdiv($fileBytes, 1024));
        }

        $totalKb = $fileCount * $fileKb;
        if ($postBytes > 0) {
            $totalKb = max(0, min($totalKb, intdiv($postBytes, 1024) - $overheadKb));
        }

        return ['fileKb' => min($fileKb, $totalKb), 'totalKb' => $totalKb];
    }

    /** @return list<string|Closure> */
    public static function rules(int $maxKb): array
    {
        return ['bail', 'file', 'max:'.$maxKb, 'extensions:pdf,jpg,jpeg,png', self::validateContent(...)];
    }

    private static function validateContent(string $attribute, UploadedFile $file, Closure $fail): void
    {
        $name = $file->getClientOriginalName();
        if (! mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 200 || preg_match('/[\p{C}\/\\\\]/u', $name)) {
            $fail('Use a shorter file name without special control characters.');

            return;
        }

        $path = $file->getRealPath();
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = strtolower($file->getClientOriginalExtension());
        $tail = file_get_contents($path, false, null, max(0, $file->getSize() - 1024));
        $valid = match ($type) {
            'application/pdf' => $extension === 'pdf' && str_starts_with(file_get_contents($path, false, null, 0, 5), '%PDF-')
                && str_ends_with(rtrim($tail), '%%EOF'),
            'image/jpeg' => in_array($extension, ['jpeg', 'jpg'], true) && (@getimagesize($path)[2] ?? null) === IMAGETYPE_JPEG
                && str_ends_with(rtrim($tail), "\xff\xd9"),
            'image/png' => $extension === 'png' && (@getimagesize($path)[2] ?? null) === IMAGETYPE_PNG
                && str_ends_with(rtrim($tail), "\x00\x00\x00\x00IEND\xae\x42\x60\x82"),
            default => false,
        };
        if (! $valid) {
            $fail('Choose a complete PDF, JPEG or PNG with a matching file extension.');
        }
    }
}
