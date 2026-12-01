<?php

namespace Tests\Unit;

use App\DTO\MappingData;
use App\Enums\ColumnType;
use App\Enums\SyncMode;
use App\Enums\SyncStatus;
use App\Services\Sheets\Writers\AppendWriter;
use App\Services\Sheets\Writers\ReplaceWriter;
use App\Services\Sheets\Writers\RowWriterFactory;
use App\Services\Sheets\Writers\UpsertWriter;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class MappingDataTest extends TestCase
{
    public function test_form_input_becomes_typed_mapping_data(): void
    {
        $data = MappingData::fromArray([
            'target_table' => '  Sales ',
            'sync_mode' => 'replace',
            'prune_missing' => '1',
            'columns' => [
                ['source_column' => 'Date', 'target_column' => 'date', 'data_type' => 'date', 'date_format' => 'd.m.Y', 'is_key' => '1'],
                ['source_column' => 'Price ($)', 'target_column' => '', 'data_type' => 'decimal', 'is_key' => '0'],
                ['source_column' => '   ', 'target_column' => 'ignored'], // blank editor row
            ],
        ]);

        $this->assertSame('sales', $data->table);
        $this->assertSame(SyncMode::Replace, $data->mode);
        $this->assertTrue($data->pruneMissing);
        $this->assertTrue($data->skipEmptyRows, 'defaults to true');
        $this->assertCount(2, $data->columns);
        $this->assertSame(ColumnType::Date, $data->columns[0]->type);
        $this->assertSame('d.m.Y', $data->columns[0]->dateFormat);
        $this->assertSame('price', $data->columns[1]->target, 'empty target is derived from the header');
        $this->assertSame(['date'], $data->keyColumnNames());
    }

    public function test_defaults_when_mode_and_type_are_missing(): void
    {
        $data = MappingData::fromArray(['target_table' => 'sales', 'columns' => [['source_column' => 'name']]]);

        $this->assertSame(SyncMode::Upsert, $data->mode);
        $this->assertSame(ColumnType::String, $data->columns[0]->type);
        $this->assertFalse($data->columns[0]->isKey);
    }

    public function test_each_sync_mode_has_its_own_writer(): void
    {
        $writers = new RowWriterFactory(new Container);

        $this->assertInstanceOf(UpsertWriter::class, $writers->for(SyncMode::Upsert));
        $this->assertInstanceOf(ReplaceWriter::class, $writers->for(SyncMode::Replace));
        $this->assertInstanceOf(AppendWriter::class, $writers->for(SyncMode::Append));
    }

    public function test_row_key_format_is_stable(): void
    {
        // Existing rows are matched by this hash; changing the format would duplicate data on the next sync.
        $this->assertSame(sha1('4|["2026-12-01","Mouse"]'), UpsertWriter::rowKey(4, ['2026-12-01', 'Mouse']));
    }

    public function test_finished_statuses(): void
    {
        $this->assertTrue(SyncStatus::Partial->isFinished());
        $this->assertFalse(SyncStatus::Running->isFinished());
        $this->assertTrue(ColumnType::DateTime->isDate());
        $this->assertArrayHasKey('upsert', SyncMode::options());
    }
}
