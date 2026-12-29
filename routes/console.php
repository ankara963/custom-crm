<?php

use App\Support\OutlookForwarder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('outlook:sync')->everyFiveMinutes()->withoutOverlapping()
    ->when(fn (): bool => app(OutlookForwarder::class)->configured());

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
