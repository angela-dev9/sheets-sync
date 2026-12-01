<?php

namespace App\Services\Sheets;

use App\DTO\MappingData;
use App\DTO\SavedMapping;
use App\Enums\SyncMode;
use App\Models\SheetTab;
use App\Models\TableMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Creates and updates tab → table mappings. Used by the mapping editor and by
 * the JSON config import, so both go through the same rules.
 */
class MappingService
{
    public function __construct(private readonly SchemaManager $schema) {}

    /**
     * Saves the mapping and replaces its columns.
     *
     * @throws ValidationException
     */
    public function save(SheetTab $tab, MappingData $data, ?TableMapping $mapping = null): SavedMapping
    {
        $this->validate($tab, $data, $mapping);

        return DB::transaction(function () use ($tab, $data, $mapping) {
            $previousKeys = $mapping?->columns()->where('is_key', true)->orderBy('target_column')->pluck('target_column')->all();

            $mapping ??= new TableMapping(['sheet_tab_id' => $tab->id]);
            $mapping->fill($data->toAttributes())->save();

            $mapping->columns()->delete();
            foreach ($data->columns as $position => $column) {
                $mapping->columns()->create($column->toAttributes($position));
            }

            return new SavedMapping(
                mapping: $mapping->load('columns'),
                keysChanged: $previousKeys !== null && $previousKeys !== $data->keyColumnNames(),
            );
        });
    }

    /**
     * Rules that need the schema or the database: valid, non-reserved names,
     * one mapping per tab and table, and at least one key column for upserts.
     *
     * @throws ValidationException
     */
    private function validate(SheetTab $tab, MappingData $data, ?TableMapping $mapping): void
    {
        $errors = [];

        try {
            $this->schema->assertValidTable($data->table);
        } catch (InvalidArgumentException $e) {
            $errors['target_table'] = $e->getMessage();
        }

        $alreadyMapped = $tab->mappings()
            ->where('target_table', $data->table)
            ->when($mapping, fn ($q) => $q->whereKeyNot($mapping->id))
            ->exists();
        if ($alreadyMapped && ! isset($errors['target_table'])) {
            $errors['target_table'] = "This tab is already mapped to table [{$data->table}] - add the columns to that mapping instead.";
        }

        $seen = [];
        foreach ($data->columns as $i => $column) {
            try {
                $this->schema->assertValidColumn($column->target);
            } catch (InvalidArgumentException $e) {
                $errors["columns.{$i}.target_column"] = $e->getMessage();
            }

            if (isset($seen[$column->target])) {
                $errors["columns.{$i}.target_column"] = "Database column [{$column->target}] is mapped twice.";
            }
            $seen[$column->target] = true;
        }

        if ($data->columns === []) {
            $errors['columns'] = 'Map at least one column.';
        } elseif ($data->mode === SyncMode::Upsert && $data->keyColumnNames() === []) {
            $errors['columns'] = 'Upsert mode needs at least one key column (the values that identify a row, e.g. date + product).';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
