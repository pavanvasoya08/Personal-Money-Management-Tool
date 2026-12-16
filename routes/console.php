<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled jobs. Locally run `php artisan schedule:work`; the production scheduler is deferred (D-19).
*/

// Retention of Phase 5 security and notification records (D-02, U-4, N-7).
Schedule::command('pmm:prune-security-records')->dailyAt('01:30')->withoutOverlapping()->onOneServer();

// Recycle Bin: records deleted more than 60 days ago are deleted permanently (Phase 14; MRD Part 25).
Schedule::command('pmm:purge-recycle-bin')->dailyAt('01:45')->withoutOverlapping()->onOneServer();

// Recompute cached account balances and card outstanding amounts and repair differences (Calculation Rules).
Schedule::command('pmm:verify-balances')->dailyAt('02:15')->withoutOverlapping()->onOneServer();

// Budget history for ended periods and budget alerts (Phase 8). Safe to repeat: once per period.
Schedule::command('pmm:planning-daily')->dailyAt('00:20')->withoutOverlapping()->onOneServer();

// Phase 9: subscription charges, recurring occurrences, due/overdue states and payment reminders. Hourly, so each
// account's own midnight is picked up; idempotent, and it never records a transaction.
Schedule::command('pmm:obligations-daily')->hourlyAt(25)->withoutOverlapping()->onOneServer();

// Phase 11: export files are available for 24 hours, then deleted (R-8). Hourly; idempotent.
Schedule::command('pmm:expire-exports')->hourlyAt(40)->withoutOverlapping()->onOneServer();

// Phase 12: last month's snapshot at 02:00 on the 5th in each user's timezone (D-11, U-7). Every 15 minutes so
// every timezone offset is met; idempotent and retried until it succeeds.
Schedule::command('pmm:generate-snapshots')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
