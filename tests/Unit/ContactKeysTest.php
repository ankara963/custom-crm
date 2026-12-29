<?php

use App\Support\ContactKeys;

it('matches US phone formats without dropping foreign prefixes or leading zeroes', function (): void {
    expect(ContactKeys::phone('+1 (202) 555-0101'))->toBe('2025550101')
        ->and(ContactKeys::phone('202.555.0101'))->toBe('2025550101')
        ->and(ContactKeys::phone('+44 7700 900123'))->toBe('447700900123')
        ->and(ContactKeys::phone('07700 900123'))->toBe('07700900123')
        ->and(ContactKeys::phone(null))->toBeNull();
});

it('normalizes email without collapsing distinct aliases', function (): void {
    expect(ContactKeys::email('  MAYA+Demo@example.TEST '))->toBe('maya+demo@example.test')
        ->and(ContactKeys::email('  '))->toBeNull();
});
