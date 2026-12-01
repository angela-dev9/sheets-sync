<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSheetTabRequest;
use App\Http\Requests\UpdateSheetTabRequest;
use App\Models\SheetTab;
use App\Models\Spreadsheet;
use App\Services\Sheets\Readers\SpreadsheetReader;
use App\Services\Sheets\SchemaManager;
use Illuminate\Http\Request;

class SheetTabController extends Controller
{
    public function store(StoreSheetTabRequest $request, Spreadsheet $spreadsheet)
    {
        $tab = $spreadsheet->tabs()->create($request->validated());

        return redirect()->route('mappings.create', $tab)->with('success', "Tab \"{$tab->name}\" added. Map its columns to a database table.");
    }

    public function update(UpdateSheetTabRequest $request, SheetTab $tab)
    {
        $tab->update($request->toAttributes());

        return back()->with('success', "Tab \"{$tab->name}\" updated.");
    }

    public function destroy(SheetTab $tab)
    {
        $spreadsheet = $tab->spreadsheet;
        $tab->delete();

        return redirect()->route('spreadsheets.show', $spreadsheet)->with('success', 'Tab removed (already synced data was kept).');
    }

    /** JSON: header row + a few sample rows, used by the mapping editor. */
    public function preview(Request $request, SheetTab $tab, SpreadsheetReader $reader)
    {
        $headerRow = max(1, (int) $request->query('header_row', $tab->header_row));

        try {
            $rows = $reader->readTab($tab->spreadsheet->google_id, $tab->name);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $headers = array_map(fn ($h) => trim((string) $h), $rows[$headerRow - 1] ?? []);

        return response()->json([
            'headers' => collect($headers)->map(fn ($h, $i) => [
                'name' => $h,
                'suggested' => $h === '' ? null : SchemaManager::suggestColumnName($h),
                'samples' => collect(array_slice($rows, $headerRow, 5))->map(fn ($r) => $r[$i] ?? null)->all(),
            ])->filter(fn ($h) => $h['name'] !== '')->values(),
            'total_rows' => max(0, count($rows) - $headerRow),
        ]);
    }
}
