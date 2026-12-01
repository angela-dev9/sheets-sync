<?php

namespace App\Providers;

use App\Services\Sheets\Readers\ArrayReader;
use App\Services\Sheets\Readers\GoogleSheetsReader;
use App\Services\Sheets\Readers\SpreadsheetReader;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Demo mode reads sample data from a JSON file; otherwise the Google Sheets API is used.
        $this->app->singleton(SpreadsheetReader::class, function ($app) {
            if (config('sheets.reader') === 'demo') {
                $file = config('sheets.demo_file');

                return ArrayReader::fromFile(str_starts_with($file, '/') ? $file : base_path($file));
            }

            return $app->make(GoogleSheetsReader::class);
        });
    }

    public function boot(): void
    {
        Paginator::useTailwind();
    }
}
