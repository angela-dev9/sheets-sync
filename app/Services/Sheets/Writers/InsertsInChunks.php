<?php

namespace App\Services\Sheets\Writers;

trait InsertsInChunks
{
    /**
     * Splits records into batches so a large sheet doesn't become one huge INSERT.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<list<array<string, mixed>>>
     */
    protected function chunks(array $records): array
    {
        return array_chunk($records, max(1, (int) config('sheets.chunk_size', 500)));
    }
}
