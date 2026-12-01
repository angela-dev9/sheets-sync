<?php

namespace App\Jobs;

use App\Enums\SyncStatus;
use App\Models\SyncRun;
use App\Services\Sheets\SyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncSpreadsheetJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(SyncService $sync): void
    {
        $run = SyncRun::with('spreadsheet')->find($this->runId);

        if (! $run || $run->status !== SyncStatus::Queued) {
            return;
        }

        if (! $run->spreadsheet) {
            $run->update(['status' => SyncStatus::Failed, 'message' => 'Spreadsheet was deleted.', 'finished_at' => now()]);

            return;
        }

        $sync->sync($run->spreadsheet, $run->triggered_by, $run);
    }

    public function failed(\Throwable $e): void
    {
        SyncRun::whereKey($this->runId)->whereIn('status', [SyncStatus::Queued->value, SyncStatus::Running->value])
            ->update(['status' => SyncStatus::Failed->value, 'message' => $e->getMessage(), 'finished_at' => now()]);
    }
}
