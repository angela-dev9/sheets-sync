<?php

namespace App\Services\Sheets;

use App\Enums\ColumnType;
use App\Models\ColumnMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates target tables and adds missing columns so that the database always
 * matches the configured mappings.
 */
class SchemaManager
{
    /** System columns added to every target table. */
    public const SYSTEM_COLUMNS = ['id', '_mapping_id', '_row_key', '_sheet_row', '_synced_at'];

    private const IDENTIFIER = '/^[a-z][a-z0-9_]{0,63}$/';

    /**
     * Turns a sheet header into a valid column name: "Price ($)" -> "price", "2026 total" -> "col_2026_total".
     */
    public static function suggestColumnName(string $header): string
    {
        $name = Str::of(Str::ascii($header))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(60, '')->toString();

        if ($name === '' || ! preg_match('/^[a-z]/', $name)) {
            $name = 'col_'.$name;
        }

        return in_array($name, self::SYSTEM_COLUMNS, true) ? 'sheet_'.$name : $name;
    }

    public function physicalTable(string $table): string
    {
        return config('sheets.table_prefix', '').$table;
    }

    public function assertValidTable(string $table): void
    {
        $physical = $this->physicalTable($table);

        if (! preg_match(self::IDENTIFIER, $physical)) {
            throw new InvalidArgumentException("Invalid table name [{$table}]: use lowercase letters, digits and underscores, starting with a letter.");
        }

        if (in_array($physical, config('sheets.reserved_tables', []), true)) {
            throw new InvalidArgumentException("Table [{$physical}] is used by the application itself and cannot be a sync target.");
        }
    }

    public function assertValidColumn(string $column): void
    {
        if (! preg_match(self::IDENTIFIER, $column)) {
            throw new InvalidArgumentException("Invalid column name [{$column}]: use lowercase letters, digits and underscores, starting with a letter.");
        }

        if (in_array($column, self::SYSTEM_COLUMNS, true)) {
            throw new InvalidArgumentException("Column name [{$column}] is reserved.");
        }
    }

    /**
     * Make sure the table exists and has every mapped column.
     *
     * @param  Collection<int, ColumnMapping>  $columns
     * @return list<string> names of the columns that were added (or all columns when the table was created)
     */
    public function ensure(string $table, Collection $columns): array
    {
        $this->assertValidTable($table);
        $columns->each(fn (ColumnMapping $c) => $this->assertValidColumn($c->target_column));

        $physical = $this->physicalTable($table);

        if (! Schema::hasTable($physical)) {
            Schema::create($physical, function (Blueprint $t) use ($columns) {
                $t->id();
                $this->addSystemColumns($t, []);
                foreach ($columns as $column) {
                    $this->addColumn($t, $column);
                }
            });

            return $columns->pluck('target_column')->all();
        }

        $existing = array_map('strtolower', Schema::getColumnListing($physical));
        $missing = $columns->reject(fn (ColumnMapping $c) => in_array($c->target_column, $existing, true))
            ->unique('target_column')->values();
        $missingSystem = array_diff(array_slice(self::SYSTEM_COLUMNS, 1), $existing);

        if ($missing->isEmpty() && $missingSystem === []) {
            return [];
        }

        // ALTER TABLE ... ADD COLUMN - new configuration columns are created automatically.
        Schema::table($physical, function (Blueprint $t) use ($missing, $existing) {
            $this->addSystemColumns($t, $existing);
            foreach ($missing as $column) {
                $this->addColumn($t, $column);
            }
        });

        return $missing->pluck('target_column')->all();
    }

    /** @return list<string> */
    public function managedTables(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn ($t) => Schema::hasColumn($t, '_mapping_id'))
            ->values()->all();
    }

    private function addSystemColumns(Blueprint $t, array $existing): void
    {
        $missing = fn (string $c) => ! in_array($c, $existing, true);

        if ($missing('_mapping_id')) {
            $t->unsignedBigInteger('_mapping_id')->nullable()->index()->comment('table_mappings.id that wrote this row');
        }
        if ($missing('_row_key')) {
            $t->string('_row_key', 40)->nullable()->unique()->comment('sha1(mapping id + key column values), used for upserts');
        }
        if ($missing('_sheet_row')) {
            $t->unsignedInteger('_sheet_row')->nullable()->comment('row number in the source tab');
        }
        if ($missing('_synced_at')) {
            $t->timestamp('_synced_at')->nullable()->index();
        }
    }

    private function addColumn(Blueprint $t, ColumnMapping $column): void
    {
        $name = $column->target_column;

        $definition = match ($column->data_type) {
            ColumnType::String => $t->string($name),
            ColumnType::Text => $t->text($name),
            ColumnType::Integer => $t->bigInteger($name),
            ColumnType::Decimal => $t->decimal($name, 18, 4),
            ColumnType::Boolean => $t->boolean($name),
            ColumnType::Date => $t->date($name),
            ColumnType::DateTime => $t->dateTime($name),
        };

        $definition->nullable()->comment('Sheet column: '.mb_substr($column->source_column, 0, 200));
    }
}
