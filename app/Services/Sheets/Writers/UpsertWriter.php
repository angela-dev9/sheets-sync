<?php

namespace App\Services\Sheets\Writers;

use App\DTO\WriteResult;
use App\Models\ColumnMapping;
use App\Models\TableMapping;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Updates rows by their key columns and inserts new ones. Running a sync twice
 * never creates duplicates. With prune_missing, rows that disappeared from the
 * sheet are deleted.
 */
final class UpsertWriter implements RowWriter
{
    use InsertsInChunks;

    public function write(string $table, TableMapping $mapping, array $records, CarbonInterface $syncedAt): WriteResult
    {
        $keyColumns = $mapping->keyColumns()->map(fn (ColumnMapping $c) => $c->target_column)->all();

        $keyed = [];
        $emptyKeys = 0;
        foreach ($records as $record) {
            $keyValues = array_map(fn (string $column) => $record[$column], $keyColumns);

            if (array_filter($keyValues, fn ($value) => $value !== null) === []) {
                $emptyKeys++;

                continue;
            }

            $record['_row_key'] = self::rowKey($mapping->id, $keyValues);
            $keyed[$record['_row_key']] = $record; // a key repeated in the sheet: the last row wins
        }

        $warnings = [];
        if ($emptyKeys > 0) {
            $warnings[] = "{$emptyKeys} row(s) skipped because all key columns were empty.";
        }
        if (($duplicates = count($records) - $emptyKeys - count($keyed)) > 0) {
            $warnings[] = "{$duplicates} row(s) had duplicate key values; the last occurrence was kept.";
        }

        $updateColumns = [...$mapping->columns->pluck('target_column')->all(), '_mapping_id', '_sheet_row', '_synced_at'];

        $deleted = DB::transaction(function () use ($table, $mapping, $keyed, $updateColumns, $syncedAt) {
            foreach ($this->chunks(array_values($keyed)) as $batch) {
                DB::table($table)->upsert($batch, ['_row_key'], $updateColumns);
            }

            if (! $mapping->prune_missing) {
                return 0;
            }

            // Every row still in the sheet was just stamped with $syncedAt; older rows are gone from the sheet.
            return DB::table($table)
                ->where('_mapping_id', $mapping->id)
                ->where(fn ($q) => $q->where('_synced_at', '<', $syncedAt)->orWhereNull('_synced_at'))
                ->delete();
        });

        return new WriteResult(written: count($keyed), deleted: $deleted, skipped: $emptyKeys, warnings: $warnings);
    }

    /**
     * Identifies a sheet row across syncs: the mapping id plus the values of its key columns.
     *
     * @param  list<mixed>  $keyValues
     */
    public static function rowKey(int $mappingId, array $keyValues): string
    {
        return sha1($mappingId.'|'.json_encode(array_values($keyValues)));
    }
}
