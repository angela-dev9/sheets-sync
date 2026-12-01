<?php

namespace App\Services\Sheets;

use App\DTO\MappingResult;
use App\Enums\SyncMode;
use App\Enums\SyncStatus;
use App\Models\ColumnMapping;
use App\Models\SheetTab;
use App\Models\TableMapping;
use App\Services\Sheets\Writers\RowWriterFactory;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Writes the rows of one tab into one target table according to a TableMapping:
 * finds the configured columns in the header row, casts the values, makes sure
 * the table has every column, and hands the records to the writer for the mapping's mode.
 */
class MappingProcessor
{
    public function __construct(
        private readonly SchemaManager $schema,
        private readonly ValueCaster $caster,
        private readonly RowWriterFactory $writers,
    ) {}

    /** Header comparison ignores case, repeated spaces and non-breaking spaces. */
    public static function normalizeHeader(mixed $header): string
    {
        return Str::of((string) $header)->replace("\u{00A0}", ' ')->squish()->lower()->toString();
    }

    /**
     * @param  list<list<mixed>>  $rows  all rows of the tab (row 1 first)
     */
    public function process(SheetTab $tab, TableMapping $mapping, array $rows, CarbonInterface $syncedAt): MappingResult
    {
        $columns = $mapping->loadMissing('columns')->columns;
        if ($columns->isEmpty()) {
            throw new RuntimeException('The mapping has no columns.');
        }

        $positions = $this->locateColumns($columns, $rows[$tab->header_row - 1] ?? [], $tab->header_row);
        $warnings = $columns
            ->filter(fn (ColumnMapping $c) => $positions[$c->target_column] === null)
            ->map(fn (ColumnMapping $c) => "Column \"{$c->source_column}\" not found in the sheet; \"{$c->target_column}\" left empty.")
            ->values()->all();

        // DDL runs before (and outside) the data transaction: MySQL commits implicitly on ALTER TABLE.
        $columnsAdded = $this->schema->ensure($mapping->target_table, $columns);

        $dataRows = array_slice($rows, $tab->header_row, null, true);
        $records = $this->buildRecords($mapping, $columns, $positions, $dataRows, $syncedAt);

        $mode = $mapping->sync_mode;
        if ($mode === SyncMode::Upsert && $mapping->keyColumns()->isEmpty()) {
            $mode = SyncMode::Replace;
            $warnings[] = 'Upsert mode needs at least one key column - fell back to replace mode.';
        }

        $write = $this->writers->for($mode)->write($this->schema->physicalTable($mapping->target_table), $mapping, $records, $syncedAt);

        return new MappingResult(
            tab: $tab->name,
            mappingId: $mapping->id,
            table: $mapping->target_table,
            mode: $mapping->sync_mode,
            status: SyncStatus::Success,
            rowsRead: count($dataRows),
            rowsWritten: $write->written,
            rowsSkipped: count($dataRows) - count($records) + $write->skipped,
            rowsDeleted: $write->deleted,
            columnsAdded: $columnsAdded,
            warnings: [...$warnings, ...$write->warnings],
        );
    }

    /**
     * Finds each configured column in the header row by name, so the column order in the sheet doesn't matter.
     *
     * @param  Collection<int, ColumnMapping>  $columns
     * @param  list<mixed>  $headerCells
     * @return array<string, int|null> target column => position in the row (null when the header is missing)
     */
    private function locateColumns(Collection $columns, array $headerCells, int $headerRow): array
    {
        $headers = array_map(self::normalizeHeader(...), $headerCells);
        if ($headers === []) {
            throw new RuntimeException("Header row {$headerRow} is empty.");
        }

        $positions = [];
        foreach ($columns as $column) {
            $index = array_search(self::normalizeHeader($column->source_column), $headers, true);

            if ($index === false && $column->is_key) {
                throw new RuntimeException("Key column \"{$column->source_column}\" was not found in the header row.");
            }

            $positions[$column->target_column] = $index === false ? null : $index;
        }

        return $positions;
    }

    /**
     * Casts each data row to the configured column types and adds the system columns.
     * Rows where every mapped value is empty are dropped when the mapping says so.
     *
     * @param  Collection<int, ColumnMapping>  $columns
     * @param  array<string, int|null>  $positions
     * @param  array<int, list<mixed>>  $dataRows  keyed by 0-based row index in the tab
     * @return list<array<string, mixed>>
     */
    private function buildRecords(TableMapping $mapping, Collection $columns, array $positions, array $dataRows, CarbonInterface $syncedAt): array
    {
        $records = [];

        foreach ($dataRows as $index => $row) {
            $record = [];
            foreach ($columns as $column) {
                $position = $positions[$column->target_column];
                $record[$column->target_column] = $position === null
                    ? null
                    : $this->caster->cast($row[$position] ?? null, $column->data_type, $column->date_format);
            }

            if ($mapping->skip_empty_rows && array_filter($record, fn ($value) => $value !== null) === []) {
                continue;
            }

            $records[] = $record + [
                '_mapping_id' => $mapping->id,
                '_sheet_row' => $index + 1,
                '_synced_at' => $syncedAt,
            ];
        }

        return $records;
    }
}
