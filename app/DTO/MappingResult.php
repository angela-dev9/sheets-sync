<?php

namespace App\DTO;

use App\Enums\SyncMode;
use App\Enums\SyncStatus;
use App\Models\SheetTab;
use App\Models\TableMapping;
use Throwable;

/**
 * Outcome of one mapping (tab → table) inside a sync run.
 */
final readonly class MappingResult
{
    /**
     * @param  list<string>  $columnsAdded
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $tab,
        public int $mappingId,
        public string $table,
        public SyncMode $mode,
        public SyncStatus $status,
        public int $rowsRead = 0,
        public int $rowsWritten = 0,
        public int $rowsSkipped = 0,
        public int $rowsDeleted = 0,
        public array $columnsAdded = [],
        public array $warnings = [],
        public ?string $error = null,
    ) {}

    public static function failed(SheetTab $tab, TableMapping $mapping, Throwable $e): self
    {
        return new self(
            tab: $tab->name,
            mappingId: $mapping->id,
            table: $mapping->target_table,
            mode: $mapping->sync_mode,
            status: SyncStatus::Failed,
            error: $e->getMessage(),
        );
    }

    public function isFailed(): bool
    {
        return $this->status === SyncStatus::Failed;
    }

    /**
     * Stored as JSON in sync_runs.details and read by the run pages and the CLI report.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'tab' => $this->tab,
            'status' => $this->status->value,
            'mapping_id' => $this->mappingId,
            'table' => $this->table,
            'mode' => $this->mode->value,
            'rows_read' => $this->rowsRead,
            'rows_written' => $this->rowsWritten,
            'rows_skipped' => $this->rowsSkipped,
            'rows_deleted' => $this->rowsDeleted,
            'columns_added' => $this->columnsAdded,
            'warnings' => $this->warnings,
            'error' => $this->error,
        ], fn ($value) => $value !== null);
    }
}
