<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automated 1–2 year data retention policy for unhired jobseekers (Soft Delete)
Schedule::command('jobseekers:prune-unhired')->daily();

