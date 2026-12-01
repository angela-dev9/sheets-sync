<?php

namespace App\DTO;

use App\Enums\ColumnType;
use App\Enums\SyncMode;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A tab → table mapping as entered in the UI or in the JSON config file.
 */
final readonly class MappingData
{
    /**
     * @param  list<ColumnData>  $columns
     */
    public function __construct(
        public string $table,
        public SyncMode $mode,
        public array $columns,
        public bool $pruneMissing = false,
        public bool $skipEmptyRows = true,
        public bool $isActive = true,
    ) {}

    /**
     * Input shape and type rules, shared by the mapping form and the config import.
     * Naming rules (valid identifiers, reserved tables, key columns) live in MappingService.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'target_table' => ['required', 'string', 'max:64'],
            'sync_mode' => ['nullable', Rule::enum(SyncMode::class)],
            'prune_missing' => ['nullable', 'boolean'],
            'skip_empty_rows' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'columns' => ['nullable', 'array'],
            'columns.*.source_column' => ['nullable', 'string', 'max:255'],
            'columns.*.target_column' => ['nullable', 'string', 'max:64'],
            'columns.*.data_type' => ['nullable', Rule::enum(ColumnType::class)],
            'columns.*.date_format' => ['nullable', 'string', 'max:50'],
            'columns.*.is_key' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Rows without a sheet column (blank rows in the editor) are dropped.
     *
     * @param  array<string, mixed>  $data  input that passed rules()
     */
    public static function fromArray(array $data): self
    {
        $mode = $data['sync_mode'] ?? null;

        return new self(
            table: Str::lower(trim((string) ($data['target_table'] ?? ''))),
            mode: $mode instanceof SyncMode ? $mode : (filled($mode) ? SyncMode::from((string) $mode) : SyncMode::Upsert),
            columns: collect($data['columns'] ?? [])
                ->filter(fn ($column) => trim((string) ($column['source_column'] ?? '')) !== '')
                ->map(fn ($column) => ColumnData::fromArray((array) $column))
                ->values()->all(),
            pruneMissing: filter_var($data['prune_missing'] ?? false, FILTER_VALIDATE_BOOL),
            skipEmptyRows: filter_var($data['skip_empty_rows'] ?? true, FILTER_VALIDATE_BOOL),
            isActive: filter_var($data['is_active'] ?? true, FILTER_VALIDATE_BOOL),
        );
    }

    /** @return list<string> sorted names of the key columns */
    public function keyColumnNames(): array
    {
        return collect($this->columns)->filter(fn (ColumnData $c) => $c->isKey)->pluck('target')->sort()->values()->all();
    }

    /** @return array<string, mixed> attributes for the table_mappings table */
    public function toAttributes(): array
    {
        return [
            'target_table' => $this->table,
            'sync_mode' => $this->mode,
            'prune_missing' => $this->pruneMissing,
            'skip_empty_rows' => $this->skipEmptyRows,
            'is_active' => $this->isActive,
        ];
    }
}
