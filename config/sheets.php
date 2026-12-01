<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Google credentials
    |--------------------------------------------------------------------------
    |
    | Path to the Google Cloud service-account JSON key. Relative paths are
    | resolved from the project root. The key can also be uploaded from the
    | UI (Settings page), which stores it at the default location below.
    |
    */

    'credentials_path' => env('GOOGLE_APPLICATION_CREDENTIALS', 'storage/app/private/google/service-account.json'),

    'application_name' => env('GOOGLE_APP_NAME', 'Sheets Sync'),

    // "google" (real Google Sheets API) or "demo" (reads database/demo/sheets.json - for trying the app without Google).
    'reader' => env('SHEETS_READER', 'google'),

    'demo_file' => env('SHEETS_DEMO_FILE', 'database/demo/sheets.json'),

    /*
    |--------------------------------------------------------------------------
    | Daily schedule
    |--------------------------------------------------------------------------
    |
    | Time of day (HH:MM, 24h) and timezone of the automatic daily sync. The
    | Laravel scheduler must be triggered every minute by cron (the setup
    | script installs that entry): * * * * * php artisan schedule:run
    |
    */

    'schedule_enabled' => (bool) env('SHEETS_SYNC_ENABLED', true),

    'schedule_time' => env('SHEETS_SYNC_TIME', '02:00'),

    'schedule_timezone' => env('SHEETS_SYNC_TIMEZONE', env('APP_TIMEZONE', 'UTC')),

    /*
    |--------------------------------------------------------------------------
    | Configuration file
    |--------------------------------------------------------------------------
    |
    | The sync configuration lives in database tables (editable in the UI).
    | It can be imported from / exported to this JSON file with
    | `php artisan sheets:config:import` and `sheets:config:export`.
    |
    */

    'config_file' => env('SHEETS_CONFIG_FILE', 'sheets-config.json'),

    /*
    |--------------------------------------------------------------------------
    | Writing
    |--------------------------------------------------------------------------
    */

    // Rows per INSERT / UPSERT statement.
    'chunk_size' => (int) env('SHEETS_SYNC_CHUNK', 500),

    // Optional prefix applied to every target table name (e.g. "gs_").
    'table_prefix' => env('SHEETS_TABLE_PREFIX', ''),

    // Application tables that can never be used as a sync target.
    'reserved_tables' => [
        'migrations', 'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks',
        'jobs', 'job_batches', 'failed_jobs', 'spreadsheets', 'sheet_tabs', 'table_mappings',
        'column_mappings', 'sync_runs',
    ],
];
