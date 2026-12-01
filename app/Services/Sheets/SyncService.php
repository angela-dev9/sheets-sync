<?php

namespace App\Services\Sheets;

use App\DTO\MappingResult;
use App\Enums\SyncStatus;
use App\Models\SheetTab;
use App\Models\Spreadsheet;
use App\Models\SyncRun;
use App\Services\Sheets\Readers\SpreadsheetReader;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Runs a sync of one spreadsheet: reads each configured tab once and runs every
 * mapping of that tab. A failing tab or mapping doesn't stop the others.
 */
class SyncService
{
    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly MappingProcessor $processor,
    ) {}

    public function queue(Spreadsheet $spreadsheet, string $trigger): SyncRun
    {
        return $spreadsheet->runs()->create(['triggered_by' => $trigger, 'status' => SyncStatus::Queued]);
    }

    public function sync(Spreadsheet $spreadsheet, string $trigger = 'cli', ?SyncRun $run = null): SyncRun
    {
        $run ??= $this->queue($spreadsheet, $trigger);
        $run->update(['status' => SyncStatus::Running, 'started_at' => now()]);

        $lock = Cache::lock('sheets-sync:spreadsheet:'.$spreadsheet->id, 3600);
        if (! $lock->get()) {
            return $this->finish($run, $spreadsheet, [], 'Another sync of this spreadsheet is already running.');
        }

        try {
            return $this->finish($run, $spreadsheet, $this->syncTabs($spreadsheet));
        } catch (Throwable $e) {
            report($e);

            return $this->finish($run, $spreadsheet, [], $e->getMessage());
        } finally {
            $lock->release();
        }
    }

    /** @return list<MappingResult> */
    private function syncTabs(Spreadsheet $spreadsheet): array
    {
        $tabs = $spreadsheet->tabs()->where('is_active', true)
            ->with(['mappings' => fn ($q) => $q->where('is_active', true)->with('columns')])
            ->get()
            ->filter(fn (SheetTab $tab) => $tab->mappings->isNotEmpty());

        if ($tabs->isEmpty()) {
            throw new RuntimeException('Nothing to sync: add at least one active tab with an active table mapping.');
        }

        $syncedAt = now()->startOfSecond();
        $results = [];

        foreach ($tabs as $tab) {
            try {
                // One API call per tab, however many tables it feeds.
                $rows = $this->reader->readTab($spreadsheet->google_id, $tab->name);
            } catch (Throwable $e) {
                foreach ($tab->mappings as $mapping) {
                    $results[] = MappingResult::failed($tab, $mapping, $e);
                }

                continue;
            }

            foreach ($tab->mappings as $mapping) {
                try {
                    $results[] = $this->processor->process($tab, $mapping, $rows, $syncedAt);
                } catch (Throwable $e) {
                    report($e);
                    $results[] = MappingResult::failed($tab, $mapping, $e);
                }
            }
        }

        return $results;
    }

    /**
     * @param  list<MappingResult>  $results
     */
    private function finish(SyncRun $run, Spreadsheet $spreadsheet, array $results, ?string $error = null): SyncRun
    {
        $failed = count(array_filter($results, fn (MappingResult $r) => $r->isFailed()));

        $status = match (true) {
            $error !== null, $failed > 0 && $failed === count($results) => SyncStatus::Failed,
            $failed > 0 => SyncStatus::Partial,
            default => SyncStatus::Success,
        };

        $run->update([
            'status' => $status,
            'details' => array_map(fn (MappingResult $r) => $r->toArray(), $results),
            'message' => $error,
            'rows_read' => array_sum(array_map(fn (MappingResult $r) => $r->rowsRead, $results)),
            'rows_written' => array_sum(array_map(fn (MappingResult $r) => $r->rowsWritten, $results)),
            'finished_at' => now(),
        ]);

        $spreadsheet->update(['last_synced_at' => now(), 'last_sync_status' => $status]);

        Log::info("Sheets sync [{$spreadsheet->name}] finished: {$status->value}", ['run' => $run->id, 'rows_written' => $run->rows_written]);

        return $run;
    }
}
