<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Records sit in the Nikah recycle bin for 30 days, then this erases them
// (photos included). Needs the usual `* * * * * php artisan schedule:run` cron.
\Illuminate\Support\Facades\Schedule::command('nikah:purge-trash')->dailyAt('02:00')->onOneServer();

// Same for the Divorce recycle bin.
\Illuminate\Support\Facades\Schedule::command('divorce:purge-trash')->dailyAt('02:10')->onOneServer();

// And the Inheritance recycle bin (documents included).
\Illuminate\Support\Facades\Schedule::command('inheritance:purge-trash')->dailyAt('02:20')->onOneServer();

// And the Converts recycle bin (photograph and signature included).
\Illuminate\Support\Facades\Schedule::command('convert:purge-trash')->dailyAt('02:30')->onOneServer();

// And the Guardianship recycle bin (photos and documents included).
\Illuminate\Support\Facades\Schedule::command('guardianship:purge-trash')->dailyAt('02:40')->onOneServer();

// And the Consultancy recycle bin (ID copies and attachments included).
\Illuminate\Support\Facades\Schedule::command('consultancy:purge-trash')->dailyAt('02:50')->onOneServer();

// Approval engine: escalate steps past their deadline and flag steps nobody can act on.
\Illuminate\Support\Facades\Schedule::command('approvals:sla')->hourly()->onOneServer();

// Nightly proof that no approval trail has been altered.
\Illuminate\Support\Facades\Schedule::command('approvals:verify')->dailyAt('03:00')->onOneServer();

// Payments: settle collections whose browser was closed before the mobile money prompt was answered.
\Illuminate\Support\Facades\Schedule::command('payments:reconcile')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
