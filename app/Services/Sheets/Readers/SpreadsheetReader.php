<?php

namespace App\Services\Sheets\Readers;

use App\DTO\SpreadsheetMetadata;

/**
 * Source of spreadsheet data. The production implementation talks to the
 * Google Sheets API; tests bind an in-memory fake.
 */
interface SpreadsheetReader
{
    public function metadata(string $spreadsheetId): SpreadsheetMetadata;

    /**
     * Returns every non-empty row of a tab as a list of cell values (row 1 first).
     *
     * @return list<list<mixed>>
     */
    public function readTab(string $spreadsheetId, string $tab): array;
}
