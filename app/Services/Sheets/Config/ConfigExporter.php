<?php

namespace App\Services\Sheets\Config;

use App\Models\ColumnMapping;
use App\Models\SheetTab;
use App\Models\Spreadsheet;
use App\Models\TableMapping;

/**
 * Writes the current configuration in the same JSON format that ConfigImporter reads.
 */
class ConfigExporter
{
    /** @return array<string, mixed> */
    public function export(): array
    {
        $spreadsheets = Spreadsheet::with('tabs.mappings.columns')->orderBy('name')->get();

        return [
            '$schema' => 'Sheets Sync configuration. Import with: php artisan sheets:config:import <file>',
            'spreadsheets' => $spreadsheets->map(fn (Spreadsheet $s) => [
                'name' => $s->name,
                'spreadsheet_id' => $s->google_id,
                'active' => $s->is_active,
                'tabs' => $s->tabs->map(fn (SheetTab $t) => [
                    'name' => $t->name,
                    'header_row' => $t->header_row,
                    'active' => $t->is_active,
                    'mappings' => $t->mappings->map(fn (TableMapping $m) => [
                        'table' => $m->target_table,
                        'mode' => $m->sync_mode->value,
                        'prune_missing' => $m->prune_missing,
                        'skip_empty_rows' => $m->skip_empty_rows,
                        'active' => $m->is_active,
                        'columns' => $m->columns->map(fn (ColumnMapping $c) => array_filter([
                            'from' => $c->source_column,
                            'to' => $c->target_column,
                            'type' => $c->data_type->value,
                            'date_format' => $c->date_format,
                            'key' => $c->is_key ?: null,
                        ], fn ($value) => $value !== null))->values()->all(),
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
