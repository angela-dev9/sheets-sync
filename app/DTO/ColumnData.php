<?php

namespace App\DTO;

use App\Enums\ColumnType;
use App\Services\Sheets\SchemaManager;

/**
 * One configured column: which sheet header it reads and which database column it writes.
 */
final readonly class ColumnData
{
    public function __construct(
        public string $source,
        public string $target,
        public ColumnType $type = ColumnType::String,
        public ?string $dateFormat = null,
        public bool $isKey = false,
    ) {}

    /**
     * Builds the column from form/config input. An empty target column name is derived from the header.
     *
     * @param  array{source_column?: mixed, target_column?: mixed, data_type?: mixed, date_format?: mixed, is_key?: mixed}  $data
     */
    public static function fromArray(array $data): self
    {
        $source = trim((string) ($data['source_column'] ?? ''));
        $target = trim((string) ($data['target_column'] ?? ''));
        $type = $data['data_type'] ?? null;

        return new self(
            source: $source,
            target: $target !== '' ? $target : SchemaManager::suggestColumnName($source),
            type: $type instanceof ColumnType ? $type : (filled($type) ? ColumnType::from((string) $type) : ColumnType::String),
            dateFormat: filled($data['date_format'] ?? null) ? trim((string) $data['date_format']) : null,
            isKey: filter_var($data['is_key'] ?? false, FILTER_VALIDATE_BOOL),
        );
    }

    /** @return array<string, mixed> attributes for the column_mappings table */
    public function toAttributes(int $position): array
    {
        return [
            'source_column' => $this->source,
            'target_column' => $this->target,
            'data_type' => $this->type,
            'date_format' => $this->dateFormat,
            'is_key' => $this->isKey,
            'position' => $position,
        ];
    }
}
