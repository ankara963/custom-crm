<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class BusinessClock
{
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::parse(config('leviosa.now'), config('leviosa.timezone'))
            ->setTimezone(config('leviosa.timezone'));
    }
}
