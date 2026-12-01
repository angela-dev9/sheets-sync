<?php

namespace App\Http\Controllers;

use App\Models\Spreadsheet;
use App\Services\Sheets\Config\ConfigExporter;
use App\Services\Sheets\Config\ConfigImporter;
use App\Services\Sheets\GoogleCredentials;
use App\Services\Sheets\Readers\SpreadsheetReader;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function index(GoogleCredentials $credentials)
    {
        $info = null;
        $error = null;
        if ($credentials->exists()) {
            try {
                $info = $credentials->read();
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('settings', [
            'credentialsPath' => $credentials->path(),
            'credentials' => $info ? ['client_email' => $info['client_email'], 'project_id' => $info['project_id'], 'private_key_id' => substr($info['private_key_id'] ?? '', 0, 8).'…'] : null,
            'credentialsError' => $error,
            'demoMode' => config('sheets.reader') === 'demo',
        ]);
    }

    public function uploadCredentials(Request $request, GoogleCredentials $credentials)
    {
        $request->validate(['credentials' => ['required', 'file', 'max:64']]);

        try {
            $data = $credentials->store($request->file('credentials')->get());
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['credentials' => $e->getMessage()]);
        }

        return back()->with('success', "Credentials saved. Share your spreadsheets with {$data['client_email']}.");
    }

    public function testConnection(Request $request, SpreadsheetReader $reader)
    {
        $id = Spreadsheet::extractGoogleId((string) $request->validate(['spreadsheet' => 'required|string'])['spreadsheet']);

        try {
            $meta = $reader->metadata($id);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->withInput()->with('success', "Connection OK - \"{$meta->title}\" is readable. Tabs: ".implode(', ', $meta->tabs));
    }

    public function exportConfig(ConfigExporter $config)
    {
        $json = json_encode($config->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response()->streamDownload(fn () => print ($json), 'sheets-config-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json']);
    }

    public function importConfig(Request $request, ConfigImporter $config)
    {
        $request->validate(['config' => ['required', 'file', 'max:2048']]);
        $data = json_decode($request->file('config')->get(), true);

        if (! is_array($data)) {
            throw ValidationException::withMessages(['config' => 'The file is not valid JSON.']);
        }

        try {
            $result = $config->import($data, $request->boolean('prune'));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['config' => collect($e->errors())->map(fn ($m, $k) => "{$k}: ".implode(' ', $m))->values()->all()]);
        }

        return back()->with('success', "Imported {$result->spreadsheets} spreadsheet(s), {$result->tabs} tab(s), {$result->mappings} mapping(s).");
    }
}
