<?php

use App\Models\SyncRun;
use Illuminate\Support\Facades\Schedule;

/*
| Daily Google Sheets sync. Requires the system cron entry
|   * * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
| (installed by scripts/setup-ubuntu.sh). Time/timezone: SHEETS_SYNC_TIME / SHEETS_SYNC_TIMEZONE.
*/
if (config('sheets.schedule_enabled')) {
    Schedule::command('sheets:sync --trigger=schedule')
        ->dailyAt(config('sheets.schedule_time'))
        ->timezone(config('sheets.schedule_timezone'))
        ->withoutOverlapping(120)
        ->appendOutputTo(storage_path('logs/sheets-sync.log'));
}

// Keep the run history table small.
Schedule::command('model:prune', ['--model' => [SyncRun::class]])->weekly();
