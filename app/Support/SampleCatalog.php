<?php

namespace App\Support;

use App\Models\User;

/** The catalog keys are internal identifiers, never paths, links or file names. */
final class SampleCatalog
{
    public const CATEGORIES = [
        'id' => 'ID',
        'ss_card' => 'Social Security card',
        'credit' => 'Credit reports',
        'invoice' => 'Invoices',
        'agreement' => 'Agreements',
    ];

    private const TEMPLATES = [
        'id_example' => ['id', 'Identification placeholder', 'This fictional identity placeholder contains no photograph, address or document number.'],
        'card_example' => ['ss_card', 'Social Security card placeholder', 'This fictional placeholder contains no Social Security number or other identifiers.'],
        'credit_example' => ['credit', 'Credit report example', 'A fictional report for reviewing the filing process. No credit data has been requested or supplied.'],
        'invoice_example' => ['invoice', 'Invoice example', 'This fictional invoice is a filing example only. It has no balance and records no payment.'],
        'agreement_example' => ['agreement', 'Agreement example', 'A fictional service agreement for staff training. This sample carries no signature and cannot accept a quote.'],
    ];

    /** @return array<string,string> */
    public static function categories(User $actor): array
    {
        return $actor->can('admin') ? self::CATEGORIES : array_diff_key(self::CATEGORIES, ['id' => true, 'ss_card' => true]);
    }

    /** @return array<string,array{category:string,name:string}> */
    public static function templates(User $actor): array
    {
        $allowed = self::categories($actor);
        $templates = [];
        foreach (self::TEMPLATES as $key => [$category,$name]) {
            if (isset($allowed[$category])) {
                $templates[$key] = compact('category', 'name');
            }
        }

        return $templates;
    }

    public static function description(string $key): string
    {
        return self::TEMPLATES[$key][2];
    }
}
