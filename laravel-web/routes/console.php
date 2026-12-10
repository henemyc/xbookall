<?php

use Illuminate\Support\Facades\Schedule;

// Cashfree credential commands
use App\Console\Commands\CashfreeSetSandbox;
use App\Console\Commands\CashfreeSetProduction;

// Register Cashfree commands (Laravel 11 safe)
app()->singleton(CashfreeSetSandbox::class);
app()->singleton(CashfreeSetProduction::class);

// Schedule::command('inspire')->hourly();

// Auto checkout members still "inside" 4h+ after check-in (and any open records from earlier days).
Schedule::command('attendance:auto-checkout')->everyFifteenMinutes()->timezone('Asia/Kolkata')->withoutOverlapping();

// Close unpaid subscription payment links older than 24h (also done lazily in API).
Schedule::command('payments:expire-links')->hourly();

// Super Admin scheduled broadcasts (also dispatched lazily without cron).
Schedule::command('push:dispatch-scheduled')->everyMinute()->withoutOverlapping();

// Morning push to gym owners/staff: enquiry follow-ups due today / overdue.
Schedule::command('enquiries:remind')->dailyAt('09:00')->timezone('Asia/Kolkata');
