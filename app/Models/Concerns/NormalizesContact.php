<?php

namespace App\Models\Concerns;

use App\Support\ContactKeys;

trait NormalizesContact
{
    protected static function bootNormalizesContact(): void
    {
        static::saving(static function (self $record): void {
            $record->normalized_email = ContactKeys::email($record->email);
            $record->normalized_phone = ContactKeys::phone($record->phone);
        });
    }
}
