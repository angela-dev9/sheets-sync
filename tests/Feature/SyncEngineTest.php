<?php

namespace Tests\Feature;

use App\DTO\MappingData;
use App\Enums\SyncStatus;
use App\Models\SheetTab;
use App\Models\Spreadsheet;
use App\Models\SyncRun;
use App\Models\TableMapping;
use App\Services\Sheets\MappingService;
use App\Services\Sheets\Readers\ArrayReader;
use App\Services\Sheets\Readers\SpreadsheetReader;
use App\Services\Sheets\SyncService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SyncEngineTest extends TestCase
{
    use RefreshDatabase;

    private ArrayReader $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new ArrayReader;
        $this->app->instance(SpreadsheetReader::class, $this->reader);
    }

    protected function tearDown(): void
    {
        foreach (['sales', 'products', 'gs_sales'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    private function tab(string $googleId, string $tab = 'Sheet1'): SheetTab
    {
        $spreadsheet = Spreadsheet::firstOrCreate(['google_id' => $googleId], ['name' => $googleId]);

        return $spreadsheet->tabs()->firstOrCreate(['name' => $tab]);
    }

    private function map(SheetTab $tab, string $table, array $columns, string $mode = 'upsert', array $extra = []): TableMapping
    {
        $data = MappingData::fromArray([
            'target_table' => $table,
            'sync_mode' => $mode,
            'columns' => collect($columns)->map(fn ($c) => [
                'source_column' => $c[0], 'target_column' => $c[1], 'data_type' => $c[2] ?? 'string', 'is_key' => $c[3] ?? false,
            ])->all(),
        ] + $extra);

        return app(MappingService::class)->save($tab, $data, $tab->mappings()->where('target_table', $table)->first())->mapping;
    }

    private function sync(string $googleId): SyncRun
    {
        return app(SyncService::class)->sync(Spreadsheet::where('google_id', $googleId)->firstOrFail());
    }

    private function salesColumns(): array
    {
        return [
            ['date', 'date', 'date', true],
            ['product_name', 'name', 'string', true],
            ['price', 'product_price', 'decimal'],
            ['amount', 'amount', 'integer'],
        ];
    }

    public function test_it_creates_the_table_and_stores_rows_with_renamed_columns(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [
            ['date', 'product_name', 'price', 'amount'],
            ['2026-11-01', 'Mouse', '24.99', 3],
            ['2026-11-01', 'Keyboard', 89, 1],
        ]);
        $this->map($this->tab('file-a'), 'sales', $this->salesColumns());

        $run = $this->sync('file-a');

        $this->assertSame(SyncStatus::Success, $run->status, json_encode($run->details));
        $this->assertTrue(Schema::hasColumns('sales', ['date', 'name', 'product_price', 'amount', '_row_key']));
        $this->assertSame(2, DB::table('sales')->count());
        $row = DB::table('sales')->where('name', 'Mouse')->first();
        $this->assertSame('2026-11-01', $row->date);
        $this->assertEquals(24.99, (float) $row->product_price);
        $this->assertEquals(3, $row->amount);
    }

    public function test_files_with_different_column_positions_and_extra_columns_land_in_the_same_table(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [
            ['date', 'product_name', 'price', 'amount'],
            ['2026-11-01', 'Mouse', 10, 1],
        ]);
        $this->reader->setTab('file-b', 'Data', [
            ['Notes', 'Amount', 'PRICE', 'Region', 'Product Name', 'Date'],   // shuffled, different case, extra columns
            ['promo', 7, 12.5, 'West', 'Mouse', '11/02/2026'],
        ]);
        $this->map($this->tab('file-a'), 'sales', $this->salesColumns());
        $this->map($this->tab('file-b', 'Data'), 'sales', [
            ['Date', 'date', 'date', true], ['Product Name', 'name', 'string', true], ['PRICE', 'product_price', 'decimal'], ['Amount', 'amount', 'integer'],
        ]);

        $this->sync('file-a');
        $this->sync('file-b');

        $this->assertSame(2, DB::table('sales')->count());
        $b = DB::table('sales')->where('amount', 7)->first();
        $this->assertSame('2026-11-02', $b->date);
        $this->assertEquals(12.5, (float) $b->product_price);
        $this->assertFalse(Schema::hasColumn('sales', 'region'), 'Unmapped columns are not stored');
    }

    public function test_one_tab_can_feed_several_tables_with_different_structures(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [
            ['date', 'product_name', 'price', 'amount', 'category'],
            ['2026-11-01', 'Mouse', 10, 1, 'Accessories'],
            ['2026-11-02', 'Mouse', 11, 2, 'Accessories'],
            ['2026-11-02', 'Monitor', 250, 1, 'Displays'],
        ]);
        $tab = $this->tab('file-a');
        $this->map($tab, 'sales', $this->salesColumns());
        $this->map($tab, 'products', [['product_name', 'name', 'string', true], ['category', 'category'], ['price', 'list_price', 'decimal']]);

        $run = $this->sync('file-a');

        $this->assertSame(SyncStatus::Success, $run->status);
        $this->assertSame(3, DB::table('sales')->count());
        $this->assertSame(2, DB::table('products')->count());
        $this->assertEquals(11, (float) DB::table('products')->where('name', 'Mouse')->value('list_price'), 'last occurrence wins');
        $this->assertFalse(Schema::hasColumn('products', 'amount'));
    }

    public function test_a_new_column_in_the_configuration_alters_the_table_and_is_filled(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [
            ['date', 'product_name', 'price', 'amount', 'discount'],
            ['2026-11-01', 'Mouse', 10, 1, '5%'],
        ]);
        $tab = $this->tab('file-a');
        $this->map($tab, 'sales', $this->salesColumns());
        $this->sync('file-a');
        $this->assertFalse(Schema::hasColumn('sales', 'discount_pct'));

        $this->map($tab, 'sales', [...$this->salesColumns(), ['discount', 'discount_pct', 'decimal']]);
        $run = $this->sync('file-a');

        $this->assertTrue(Schema::hasColumn('sales', 'discount_pct'));
        $this->assertSame(['discount_pct'], $run->details[0]['columns_added']);
        $this->assertSame(1, DB::table('sales')->count(), 'existing row updated, not duplicated');
        $this->assertEquals(5, (float) DB::table('sales')->value('discount_pct'));
    }

    public function test_upsert_updates_existing_rows_and_can_prune_rows_removed_from_the_sheet(): void
    {
        $header = ['date', 'product_name', 'price', 'amount'];
        $this->reader->setTab('file-a', 'Sheet1', [$header, ['2026-11-01', 'Mouse', 10, 1], ['2026-11-01', 'Keyboard', 50, 1]]);
        $tab = $this->tab('file-a');
        $this->map($tab, 'sales', $this->salesColumns(), 'upsert', ['prune_missing' => true]);
        $this->sync('file-a');

        $this->travel(5)->seconds();
        $this->reader->setTab('file-a', 'Sheet1', [$header, ['2026-11-01', 'Mouse', 10, 99]]); // keyboard removed, amount changed
        $run = $this->sync('file-a');

        $this->assertSame(1, DB::table('sales')->count());
        $this->assertEquals(99, DB::table('sales')->value('amount'));
        $this->assertSame(1, $run->details[0]['rows_deleted']);
    }

    public function test_replace_and_append_modes(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [['name', 'qty'], ['a', 1], ['b', 2]]);
        $tab = $this->tab('file-a');
        $this->map($tab, 'sales', [['name', 'name'], ['qty', 'qty', 'integer']], 'replace');
        $this->sync('file-a');
        $this->sync('file-a');
        $this->assertSame(2, DB::table('sales')->count());

        $this->map($tab, 'sales', [['name', 'name'], ['qty', 'qty', 'integer']], 'append');
        $this->sync('file-a');
        $this->assertSame(4, DB::table('sales')->count());
    }

    public function test_header_row_offset_empty_rows_and_missing_columns(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [
            ['Monthly report'],
            [],
            ['product_name', 'amount'],
            ['Mouse', 3],
            ['', ''],
            ['Keyboard'],            // Google omits trailing empty cells
        ]);
        $tab = $this->tab('file-a');
        $tab->update(['header_row' => 3]);
        $this->map($tab, 'sales', [['product_name', 'name', 'string', true], ['amount', 'amount', 'integer'], ['price', 'price', 'decimal']]);

        $run = $this->sync('file-a');

        $this->assertSame(SyncStatus::Success, $run->status);
        $this->assertSame(2, DB::table('sales')->count());
        $this->assertNull(DB::table('sales')->where('name', 'Keyboard')->value('amount'));
        $this->assertStringContainsString('"price" not found', implode(' ', $run->details[0]['warnings']));
    }

    public function test_errors_are_isolated_per_mapping_and_recorded(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [['product_name', 'amount'], ['Mouse', 1]]);
        $tab = $this->tab('file-a');
        $this->map($tab, 'sales', [['product_name', 'name', 'string', true]]);
        $this->map($tab, 'products', [['sku', 'sku', 'string', true]]); // key column missing in the sheet
        $this->tab('file-a', 'Missing tab');
        $this->map(SheetTab::where('name', 'Missing tab')->first(), 'gs_sales', [['x', 'x', 'string', true]]);

        $run = $this->sync('file-a');

        $this->assertSame(SyncStatus::Partial, $run->status);
        $byTable = collect($run->details)->keyBy('table');
        $this->assertSame('success', $byTable['sales']['status']);
        $this->assertStringContainsString('Key column "sku"', $byTable['products']['error']);
        $this->assertStringContainsString('does not exist', $byTable['gs_sales']['error']);
        $this->assertSame(1, DB::table('sales')->count());
    }

    public function test_invalid_or_reserved_table_and_column_names_are_rejected(): void
    {
        $tab = $this->tab('file-a');

        foreach (['users', 'Sales; DROP TABLE x', 'sync_runs'] as $bad) {
            try {
                $this->map($tab, $bad, [['a', 'a']]);
                $this->fail("Table [{$bad}] should be rejected");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(ValidationException::class);
        $this->map($tab, 'sales', [['a', '_row_key', 'string', true]]);
    }

    public function test_upsert_requires_a_key_column(): void
    {
        $this->expectException(ValidationException::class);
        $this->map($this->tab('file-a'), 'sales', [['a', 'a']], 'upsert');
    }

    public function test_sync_command_and_scheduler_registration(): void
    {
        $this->reader->setTab('file-a', 'Sheet1', [['product_name'], ['Mouse']]);
        $this->map($this->tab('file-a'), 'sales', [['product_name', 'name', 'string', true]]);

        $this->artisan('sheets:sync')->assertSuccessful();
        $this->assertSame(1, DB::table('sales')->count());

        $events = collect(app(Schedule::class)->events());
        $this->assertTrue($events->contains(fn ($e) => str_contains($e->command, 'sheets:sync') && $e->expression === '0 2 * * *'));
    }
}
