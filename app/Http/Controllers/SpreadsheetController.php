<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSpreadsheetRequest;
use App\Http\Requests\UpdateSpreadsheetRequest;
use App\Jobs\SyncSpreadsheetJob;
use App\Models\Spreadsheet;
use App\Services\Sheets\GoogleCredentials;
use App\Services\Sheets\Readers\SpreadsheetReader;
use App\Services\Sheets\SyncService;
use Illuminate\Http\Request;

class SpreadsheetController extends Controller
{
    public function index()
    {
        return view('spreadsheets.index', [
            'spreadsheets' => Spreadsheet::withCount(['tabs', 'mappings'])->orderBy('name')->get(),
        ]);
    }

    public function create(GoogleCredentials $credentials)
    {
        return view('spreadsheets.create', ['serviceAccount' => $credentials->clientEmail()]);
    }

    public function store(StoreSpreadsheetRequest $request, SpreadsheetReader $reader)
    {
        $data = ['google_id' => $request->validated('google_id'), 'name' => $request->validated('name')];
        $tabs = [];
        try {
            $meta = $reader->metadata($data['google_id']);
            $data['name'] = $data['name'] ?: $meta->title;
            $tabs = $meta->tabs;
        } catch (\Throwable $e) {
            if (! $data['name']) {
                return back()->withInput()->withErrors(['google_id' => 'Could not read the spreadsheet: '.$e->getMessage().' Enter a name to save it anyway.']);
            }
            session()->flash('warning', 'Saved, but the spreadsheet could not be read yet: '.$e->getMessage());
        }

        $spreadsheet = Spreadsheet::create($data);

        // Pre-create the first tab for convenience - more can be added on the next page.
        if ($tabs) {
            $spreadsheet->tabs()->create(['name' => $tabs[0]]);
        }

        return redirect()->route('spreadsheets.show', $spreadsheet)->with('success', 'Spreadsheet added. Now map its tab(s) to database tables.');
    }

    public function show(Spreadsheet $spreadsheet, GoogleCredentials $credentials)
    {
        $spreadsheet->load('tabs.mappings.columns');

        return view('spreadsheets.show', [
            'spreadsheet' => $spreadsheet,
            'runs' => $spreadsheet->runs()->limit(5)->get(),
            'serviceAccount' => $credentials->clientEmail(),
        ]);
    }

    public function update(UpdateSpreadsheetRequest $request, Spreadsheet $spreadsheet)
    {
        $spreadsheet->update($request->toAttributes());

        return back()->with('success', 'Spreadsheet updated.');
    }

    public function destroy(Request $request, Spreadsheet $spreadsheet)
    {
        $purged = 0;
        if ($request->boolean('purge')) {
            foreach ($spreadsheet->mappings as $mapping) {
                $purged += $mapping->purgeRows();
            }
        }
        $spreadsheet->delete();

        return redirect()->route('spreadsheets.index')->with('success', 'Spreadsheet removed from the sync configuration.'.($purged ? " {$purged} synced rows deleted." : ''));
    }

    public function sync(Spreadsheet $spreadsheet, SyncService $sync)
    {
        $run = $sync->queue($spreadsheet, 'manual');
        SyncSpreadsheetJob::dispatch($run->id);

        return redirect()->route('runs.show', $run)->with('success', 'Sync started.');
    }

    public function syncAll(SyncService $sync)
    {
        $count = 0;
        foreach (Spreadsheet::where('is_active', true)->get() as $spreadsheet) {
            SyncSpreadsheetJob::dispatch($sync->queue($spreadsheet, 'manual')->id);
            $count++;
        }

        return redirect()->route('runs.index')->with('success', "{$count} sync job(s) started.");
    }

    /** JSON: tabs that exist in the Google spreadsheet (for the "add tab" picker). */
    public function googleTabs(Spreadsheet $spreadsheet, SpreadsheetReader $reader)
    {
        try {
            return response()->json($reader->metadata($spreadsheet->google_id));
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
