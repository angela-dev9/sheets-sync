<?php

namespace App\Services\Sheets\Writers;

use App\DTO\WriteResult;
use App\Models\TableMapping;
use Carbon\CarbonInterface;

/**
 * Writes the records of one mapping into its target table. There is one
 * implementation per SyncMode (strategy pattern), picked by RowWriterFactory.
 */
interface RowWriter
{
    /**
     * @param  string  $table  physical table name
     * @param  list<array<string, mixed>>  $records  data columns plus _mapping_id, _sheet_row and _synced_at
     */
    public function write(string $table, TableMapping $mapping, array $records, CarbonInterface $syncedAt): WriteResult;
}
