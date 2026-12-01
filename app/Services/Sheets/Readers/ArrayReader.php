<?php

namespace App\Services\Sheets\Readers;

use App\DTO\SpreadsheetMetadata;
use RuntimeException;

/**
 * In-memory spreadsheet source. Used by the test-suite and by demo mode
 * (SHEETS_READER=demo), where data is loaded from a JSON file shaped like:
 *   { "<spreadsheet id>": { "title": "...", "tabs": { "<tab>": [[row 1 cells], [row 2 cells], ...] } } }
 */
class ArrayReader implements SpreadsheetReader
{
    /** @param array<string, array{title?: string, tabs: array<string, list<list<mixed>>>}> $spreadsheets */
    public function __construct(private array $spreadsheets = []) {}

    public static function fromFile(string $path): self
    {
        if (! is_file($path)) {
            throw new RuntimeException("Demo data file not found: {$path}");
        }

        return new self(json_decode((string) file_get_contents($path), true) ?: []);
    }

    public function setTab(string $spreadsheetId, string $tab, array $rows, ?string $title = null): self
    {
        $this->spreadsheets[$spreadsheetId]['title'] = $title ?? $this->spreadsheets[$spreadsheetId]['title'] ?? $spreadsheetId;
        $this->spreadsheets[$spreadsheetId]['tabs'][$tab] = $rows;

        return $this;
    }

    public function metadata(string $spreadsheetId): SpreadsheetMetadata
    {
        $s = $this->spreadsheet($spreadsheetId);

        return new SpreadsheetMetadata($s['title'] ?? $spreadsheetId, array_keys($s['tabs'] ?? []));
    }

    public function readTab(string $spreadsheetId, string $tab): array
    {
        $s = $this->spreadsheet($spreadsheetId);

        if (! array_key_exists($tab, $s['tabs'] ?? [])) {
            throw new RuntimeException("Tab \"{$tab}\" does not exist in spreadsheet {$spreadsheetId}.");
        }

        return $s['tabs'][$tab];
    }

    private function spreadsheet(string $id): array
    {
        return $this->spreadsheets[$id] ?? throw new RuntimeException("Spreadsheet {$id} not found (demo data).");
    }
}
