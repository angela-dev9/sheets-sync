<?php

namespace App\Http\Controllers;

use App\Enums\SyncStatus;
use App\Models\Spreadsheet;
use App\Models\SyncRun;
use App\Models\TableMapping;
use App\Services\Sheets\GoogleCredentials;
use Carbon\CarbonImmutable;

class DashboardController extends Controller
{
    public function __invoke(GoogleCredentials $credentials)
    {
        return view('dashboard', [
            'stats' => [
                'spreadsheets' => Spreadsheet::where('is_active', true)->count(),
                'mappings' => TableMapping::where('is_active', true)->count(),
                'tables' => TableMapping::distinct()->count('target_table'),
                'rows_24h' => SyncRun::where('created_at', '>=', now()->subDay())->sum('rows_written'),
            ],
            'runs' => SyncRun::with('spreadsheet')->latest('id')->limit(8)->get(),
            'failing' => Spreadsheet::whereIn('last_sync_status', [SyncStatus::Failed->value, SyncStatus::Partial->value])->get(),
            'serviceAccount' => $credentials->clientEmail(),
            'demoMode' => config('sheets.reader') === 'demo',
            'nextRun' => $this->nextRun(),
        ]);
    }

    private function nextRun(): ?CarbonImmutable
    {
        if (! config('sheets.schedule_enabled')) {
            return null;
        }

        $tz = config('sheets.schedule_timezone');
        $next = CarbonImmutable::now($tz)->setTimeFromTimeString(config('sheets.schedule_time'));

        return $next->isPast() ? $next->addDay() : $next;
    }
}
