<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SheetTabController;
use App\Http\Controllers\SpreadsheetController;
use App\Http\Controllers\SyncRunController;
use App\Http\Controllers\TableMappingController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Spreadsheets (files)
    Route::post('/spreadsheets/sync-all', [SpreadsheetController::class, 'syncAll'])->name('spreadsheets.sync-all');
    Route::resource('spreadsheets', SpreadsheetController::class)->except(['edit']);
    Route::post('/spreadsheets/{spreadsheet}/sync', [SpreadsheetController::class, 'sync'])->name('spreadsheets.sync');
    Route::get('/spreadsheets/{spreadsheet}/google-tabs', [SpreadsheetController::class, 'googleTabs'])->name('spreadsheets.google-tabs');

    // Tabs
    Route::post('/spreadsheets/{spreadsheet}/tabs', [SheetTabController::class, 'store'])->name('tabs.store');
    Route::put('/tabs/{tab}', [SheetTabController::class, 'update'])->name('tabs.update');
    Route::delete('/tabs/{tab}', [SheetTabController::class, 'destroy'])->name('tabs.destroy');
    Route::get('/tabs/{tab}/preview', [SheetTabController::class, 'preview'])->name('tabs.preview');

    // Tab -> table mappings
    Route::get('/tabs/{tab}/mappings/create', [TableMappingController::class, 'create'])->name('mappings.create');
    Route::post('/tabs/{tab}/mappings', [TableMappingController::class, 'store'])->name('mappings.store');
    Route::get('/mappings/{mapping}/edit', [TableMappingController::class, 'edit'])->name('mappings.edit');
    Route::put('/mappings/{mapping}', [TableMappingController::class, 'update'])->name('mappings.update');
    Route::delete('/mappings/{mapping}', [TableMappingController::class, 'destroy'])->name('mappings.destroy');
    Route::post('/mappings/{mapping}/purge', [TableMappingController::class, 'purge'])->name('mappings.purge');

    // History & data
    Route::get('/runs', [SyncRunController::class, 'index'])->name('runs.index');
    Route::get('/runs/{run}', [SyncRunController::class, 'show'])->name('runs.show');
    Route::get('/data', [DataController::class, 'index'])->name('data.index');
    Route::get('/data/{table}', [DataController::class, 'show'])->name('data.show')->where('table', '[a-z][a-z0-9_]*');

    // Settings
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::post('/settings/credentials', [SettingsController::class, 'uploadCredentials'])->name('settings.credentials');
    Route::post('/settings/test', [SettingsController::class, 'testConnection'])->name('settings.test');
    Route::get('/settings/config/export', [SettingsController::class, 'exportConfig'])->name('settings.export');
    Route::post('/settings/config/import', [SettingsController::class, 'importConfig'])->name('settings.import');
});
