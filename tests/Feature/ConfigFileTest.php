<?php

namespace Tests\Feature;

use App\Models\Spreadsheet;
use App\Models\TableMapping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfigFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_example_config_file_imports_and_round_trips(): void
    {
        $this->artisan('sheets:config:import', ['file' => 'sheets-config.example.json'])->assertSuccessful();

        $this->assertSame(2, Spreadsheet::count());
        $this->assertSame(3, TableMapping::count());
        $eu = Spreadsheet::where('name', 'Sales EU')->first()->load('tabs.mappings.columns');
        $sales = $eu->tabs->first()->mappings->firstWhere('target_table', 'sales');
        $this->assertSame(
            ['Date' => 'date', 'Product Name' => 'name', 'Price' => 'product_price', 'Amount' => 'amount'],
            $sales->columns->pluck('target_column', 'source_column')->all()
        );

        $ids = TableMapping::orderBy('id')->pluck('id')->all();
        $path = storage_path('framework/testing-config.json');
        $this->artisan('sheets:config:export', ['file' => $path])->assertSuccessful();
        $this->artisan('sheets:config:import', ['file' => $path])->assertSuccessful();
        @unlink($path);

        $this->assertSame($ids, TableMapping::orderBy('id')->pluck('id')->all(), 'mapping ids are stable on re-import');
    }

    public function test_shorthand_column_syntax_and_prune(): void
    {
        Spreadsheet::create(['name' => 'Old', 'google_id' => 'old-file']);
        $file = storage_path('framework/short.json');
        file_put_contents($file, json_encode(['spreadsheets' => [[
            'spreadsheet_id' => 'https://docs.google.com/spreadsheets/d/1AbC_def-123/edit#gid=0',
            'tabs' => [['name' => 'Sheet1', 'mappings' => [[
                'table' => 'sales', 'mode' => 'replace',
                'columns' => ['date' => 'date', 'product_name' => 'name', 'price' => 'product_price', 'amount' => 'amount'],
            ]]]],
        ]]]));

        $this->artisan('sheets:config:import', ['file' => $file, '--prune' => true])->assertSuccessful();
        @unlink($file);

        $this->assertSame(['1AbC_def-123'], Spreadsheet::pluck('google_id')->all());
        $this->assertSame(4, TableMapping::first()->columns()->count());
    }

    public function test_invalid_config_is_rejected_without_changes(): void
    {
        $file = storage_path('framework/bad.json');
        file_put_contents($file, json_encode(['spreadsheets' => [[
            'spreadsheet_id' => 'abc', 'tabs' => [['name' => 'S', 'mappings' => [['table' => 'users', 'columns' => ['a' => 'a']]]]],
        ]]]));

        $this->artisan('sheets:config:import', ['file' => $file])->assertFailed();
        @unlink($file);
        $this->assertSame(0, Spreadsheet::count());
    }
}
