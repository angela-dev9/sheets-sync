<?php

namespace App\Http\Controllers;

use App\Models\TableMapping;
use App\Services\Sheets\SchemaManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only browser for the tables the sync writes to. */
class DataController extends Controller
{
    public function index(SchemaManager $schema)
    {
        $tables = collect($schema->managedTables())->map(fn ($t) => [
            'name' => $t,
            'rows' => DB::table($t)->count(),
            'columns' => count(Schema::getColumnListing($t)),
            'last_synced_at' => DB::table($t)->max('_synced_at'),
            'mappings' => TableMapping::with('tab.spreadsheet')->get()
                ->filter(fn ($m) => $schema->physicalTable($m->target_table) === $t)->values(),
        ]);

        return view('data.index', ['tables' => $tables]);
    }

    public function show(Request $request, string $table, SchemaManager $schema)
    {
        abort_unless(in_array($table, $schema->managedTables(), true), 404);

        // Data columns first, system columns (_mapping_id, _row_key, ...) last.
        $columns = collect(Schema::getColumns($table))
            ->sortBy(fn ($c) => [str_starts_with($c['name'], '_') ? 1 : 0, $c['name'] === 'id' ? 0 : 1])
            ->values()->all();
        $names = array_column($columns, 'name');
        $sort = in_array($request->query('sort'), $names, true) ? $request->query('sort') : 'id';
        $direction = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $query = DB::table($table)->orderBy($sort, $direction);
        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($columns, $search) {
                foreach ($columns as $c) {
                    if (! str_starts_with($c['name'], '_') && in_array($c['type_name'], ['varchar', 'text', 'char', 'longtext', 'mediumtext'], true)) {
                        $q->orWhere($c['name'], 'like', "%{$search}%");
                    }
                }
            });
        }
        if ($mapping = $request->query('mapping')) {
            $query->where('_mapping_id', $mapping);
        }

        return view('data.show', [
            'table' => $table,
            'columns' => $columns,
            'rows' => $query->paginate(50)->withQueryString(),
            'sort' => $sort,
            'direction' => $direction,
        ]);
    }
}
