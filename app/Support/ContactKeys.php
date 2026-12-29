<?php

namespace App\Support;

use Illuminate\Support\Str;

final class ContactKeys
{
    public static function email(?string $value): ?string
    {
        return filled($value) ? Str::lower(trim($value)) : null;
    }

    public static function phone(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        return $digits === '' ? null : $digits;
    }
}
