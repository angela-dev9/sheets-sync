<?php

namespace App\Services\Sheets\Writers;

use App\DTO\WriteResult;
use App\Models\TableMapping;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Deletes the rows this mapping wrote before and inserts the current sheet
 * content: the table always holds a fresh snapshot of the tab.
 */
final class ReplaceWriter implements RowWriter
{
    use InsertsInChunks;

    public function write(string $table, TableMapping $mapping, array $records, CarbonInterface $syncedAt): WriteResult
    {
        $deleted = DB::transaction(function () use ($table, $mapping, $records) {
            $deleted = DB::table($table)->where('_mapping_id', $mapping->id)->delete();

            foreach ($this->chunks($records) as $batch) {
                DB::table($table)->insert($batch);
            }

            return $deleted;
        });

        return new WriteResult(written: count($records), deleted: $deleted);
    }
}
