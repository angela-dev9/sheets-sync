<?php

namespace App\Http\Controllers;

use App\Models\Spreadsheet;
use App\Models\SyncRun;
use Illuminate\Http\Request;

class SyncRunController extends Controller
{
    public function index(Request $request)
    {
        $runs = SyncRun::with('spreadsheet')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('spreadsheet'), fn ($q, $id) => $q->where('spreadsheet_id', $id))
            ->latest('id')->paginate(25)->withQueryString();

        return view('runs.index', [
            'runs' => $runs,
            'spreadsheets' => Spreadsheet::orderBy('name')->pluck('name', 'id'),
            'hasPending' => $runs->contains(fn (SyncRun $r) => ! $r->isFinished()),
        ]);
    }

    public function show(SyncRun $run)
    {
        return view('runs.show', ['run' => $run->load('spreadsheet')]);
    }
}
