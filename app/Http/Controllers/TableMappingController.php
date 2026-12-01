<?php

namespace App\Http\Controllers;

use App\Enums\ColumnType;
use App\Enums\SyncMode;
use App\Http\Requests\SaveMappingRequest;
use App\Models\ColumnMapping;
use App\Models\SheetTab;
use App\Models\TableMapping;
use App\Services\Sheets\MappingService;
use App\Services\Sheets\SchemaManager;
use Illuminate\Http\Request;

class TableMappingController extends Controller
{
    public function create(SheetTab $tab, SchemaManager $schema)
    {
        return $this->form($tab, new TableMapping(['sync_mode' => SyncMode::Upsert, 'skip_empty_rows' => true, 'is_active' => true]), $schema);
    }

    public function edit(TableMapping $mapping, SchemaManager $schema)
    {
        return $this->form($mapping->tab, $mapping->load('columns'), $schema);
    }

    public function store(SaveMappingRequest $request, SheetTab $tab, MappingService $mappings)
    {
        $mappings->save($tab, $request->toData());

        return redirect()->route('spreadsheets.show', $tab->spreadsheet_id)
            ->with('success', 'Mapping saved. Missing tables/columns are created on the next sync.');
    }

    public function update(SaveMappingRequest $request, TableMapping $mapping, MappingService $mappings)
    {
        $saved = $mappings->save($mapping->tab, $request->toData(), $mapping);

        $redirect = redirect()->route('spreadsheets.show', $saved->mapping->tab->spreadsheet_id)->with('success', 'Mapping saved.');

        return $saved->keysChanged
            ? $redirect->with('warning', 'Key columns changed: rows synced with the old key will not be updated any more. Use "Delete synced rows" on this mapping (or enable "prune missing") to avoid duplicates.')
            : $redirect;
    }

    public function destroy(Request $request, TableMapping $mapping)
    {
        $spreadsheetId = $mapping->tab->spreadsheet_id;
        $purged = $request->boolean('purge') ? $mapping->purgeRows() : 0;
        $mapping->delete();

        return redirect()->route('spreadsheets.show', $spreadsheetId)
            ->with('success', 'Mapping deleted.'.($purged ? " {$purged} rows removed from {$mapping->target_table}." : ''));
    }

    public function purge(TableMapping $mapping)
    {
        $count = $mapping->purgeRows();

        return back()->with('success', "{$count} rows written by this mapping were deleted from {$mapping->target_table}. They will be re-created on the next sync.");
    }

    private function form(SheetTab $tab, TableMapping $mapping, SchemaManager $schema)
    {
        $tab->load('spreadsheet');

        $columns = $mapping->columns?->map(fn (ColumnMapping $c) => [
            'source_column' => $c->source_column,
            'target_column' => $c->target_column,
            'data_type' => $c->data_type->value,
            'date_format' => $c->date_format,
            'is_key' => $c->is_key,
        ])->values()->all() ?? [];

        return view('mappings.form', [
            'tab' => $tab,
            'mapping' => $mapping,
            'columns' => old('columns', $columns),
            'types' => ColumnType::options(),
            'modes' => SyncMode::options(),
            'existingTables' => TableMapping::distinct()->orderBy('target_table')->pluck('target_table')
                ->merge($schema->managedTables())->unique()->values(),
        ]);
    }
}
