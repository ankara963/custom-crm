<?php

use App\Support\LocalTime;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('keeps local wall time distinct from the UTC offset across DST changes', function (): void {
    config(['leviosa.timezone' => 'America/New_York']);
    expect(LocalTime::parse('2027-11-07T01:30', '-04:00')->toIso8601String())->toBe('2027-11-07T05:30:00+00:00')
        ->and(LocalTime::parse('2027-11-07T01:30', '-05:00')->toIso8601String())->toBe('2027-11-07T06:30:00+00:00');
    foreach (['2027-02-29T10:00', '2027-03-14T02:30', '2027-11-07T01:30', '2027-01-01T24:00', 'not a date'] as $invalid) {
        expect(fn () => LocalTime::parse($invalid))->toThrow(ValidationException::class);
    }
    expect(fn () => LocalTime::parse('2027-11-07T01:30', '-06:00'))->toThrow(ValidationException::class);
});

it('supports zones with half hour transitions', function (): void {
    config(['leviosa.timezone' => 'Australia/Lord_Howe']);
    expect(fn () => LocalTime::parse('2027-04-04T01:45'))->toThrow(ValidationException::class);
    expect(LocalTime::parse('2027-04-04T01:45', '+10:30')->format('Y-m-d H:i'))->toBe('2027-04-03 15:15');
});
