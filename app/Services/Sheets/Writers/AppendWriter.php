<?php

namespace App\Services\Sheets\Writers;

use App\DTO\WriteResult;
use App\Models\TableMapping;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Inserts every row on every run, which builds a daily history.
 * Rows from different runs are told apart by _synced_at.
 */
final class AppendWriter implements RowWriter
{
    use InsertsInChunks;

    public function write(string $table, TableMapping $mapping, array $records, CarbonInterface $syncedAt): WriteResult
    {
        DB::transaction(function () use ($table, $records) {
            foreach ($this->chunks($records) as $batch) {
                DB::table($table)->insert($batch);
            }
        });

        return new WriteResult(written: count($records));
    }
}
