<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expired Idempotency-Key records (kept 24 hours, system architecture §7).
Schedule::command('idempotency:prune')->daily()->withoutOverlapping()->onOneServer();
