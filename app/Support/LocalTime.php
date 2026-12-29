<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

final class LocalTime
{
    public static function parse(string $value, ?string $offset = null, string $field = 'occurred_at'): CarbonImmutable
    {
        $value = str_replace('T', ' ', $value);
        $invalid = static fn () => ValidationException::withMessages([$field => 'Choose a valid local date and time.']);
        if (! preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d$/D', $value)) {
            throw $invalid();
        }
        $wall = CarbonImmutable::createFromFormat('!Y-m-d H:i', $value, 'UTC');
        if (! $wall || $wall->format('Y-m-d H:i') !== $value) {
            throw $invalid();
        }
        $zone = new DateTimeZone(config('leviosa.timezone'));
        // Resolve both sides of a clock change and keep only instants that round-trip.
        $offsets = [$zone->getOffset($wall->subDays(2)), $zone->getOffset($wall), $zone->getOffset($wall->addDays(2))];
        $candidates = [];
        foreach (array_unique($offsets) as $seconds) {
            $instant = $wall->subSeconds($seconds);
            $local = $instant->setTimezone($zone);
            if ($local->format('Y-m-d H:i') === $value) {
                $candidates[$local->format('P')] = $instant;
            }
        }
        if (! $candidates) {
            throw ValidationException::withMessages([$field => 'This local time does not exist because the clocks change. Choose another time.']);
        }
        if (isset($candidates[$offset])) {
            return $candidates[$offset];
        }
        if (count($candidates) > 1 || filled($offset)) {
            throw ValidationException::withMessages([$field => 'Choose the UTC offset for this time ('.implode(' or ', array_keys($candidates)).').']);
        }

        return reset($candidates);
    }
}
