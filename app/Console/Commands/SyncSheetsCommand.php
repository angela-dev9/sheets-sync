<?php

namespace App\Console\Commands;

use App\Enums\SyncStatus;
use App\Models\Spreadsheet;
use App\Services\Sheets\SyncService;
use Illuminate\Console\Command;

class SyncSheetsCommand extends Command
{
    protected $signature = 'sheets:sync
        {spreadsheet?* : Spreadsheet DB ids or Google ids (default: all active)}
        {--trigger=cli : Recorded in the run history (cli|schedule)}';

    protected $description = 'Read the configured Google Sheets tabs and store their data in the mapped database tables';

    public function handle(SyncService $sync): int
    {
        $ids = $this->argument('spreadsheet');

        $spreadsheets = Spreadsheet::query()
            ->when($ids, fn ($q) => $q->where(fn ($q) => $q->whereIn('id', array_filter($ids, 'is_numeric'))->orWhereIn('google_id', $ids)))
            ->when(! $ids, fn ($q) => $q->where('is_active', true))
            ->orderBy('id')->get();

        if ($spreadsheets->isEmpty()) {
            $this->warn('No spreadsheets to sync. Add one in the UI or import a config file (php artisan sheets:config:import).');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($spreadsheets as $spreadsheet) {
            $this->components->task("Syncing <comment>{$spreadsheet->name}</comment>", function () use ($sync, $spreadsheet, &$run) {
                $run = $sync->sync($spreadsheet, (string) $this->option('trigger'));

                return $run->status === SyncStatus::Success;
            });

            if ($run->message) {
                $this->error('  '.$run->message);
            }

            $this->table(
                ['Tab', 'Table', 'Mode', 'Status', 'Read', 'Written', 'Deleted', 'New columns', 'Notes'],
                collect($run->details ?? [])->map(fn ($d) => [
                    $d['tab'], $d['table'], $d['mode'], $d['status'], $d['rows_read'] ?? 0, $d['rows_written'] ?? 0, $d['rows_deleted'] ?? 0,
                    implode(', ', $d['columns_added'] ?? []),
                    $d['error'] ?? implode(' ', $d['warnings'] ?? []),
                ])->all()
            );

            $failed += $run->status === SyncStatus::Success ? 0 : 1;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
