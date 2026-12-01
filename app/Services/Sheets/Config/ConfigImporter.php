<?php

namespace App\Services\Sheets\Config;

use App\DTO\ImportResult;
use App\DTO\MappingData;
use App\Enums\SyncMode;
use App\Models\SheetTab;
use App\Models\Spreadsheet;
use App\Services\Sheets\MappingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Loads a JSON configuration document (see sheets-config.example.json).
 *
 * Spreadsheets are matched by Google id, tabs by name and mappings by target table,
 * so re-importing updates things in place and mapping ids (part of every row key)
 * stay stable. Everything runs in one transaction: an invalid file changes nothing.
 */
class ConfigImporter
{
    public function __construct(private readonly MappingService $mappings) {}

    /**
     * @param  array<string, mixed>  $config
     *
     * @throws ValidationException
     */
    public function import(array $config, bool $prune = false): ImportResult
    {
        return DB::transaction(function () use ($config, $prune) {
            $counts = ['spreadsheets' => 0, 'tabs' => 0, 'mappings' => 0];
            $seen = [];

            foreach ($config['spreadsheets'] ?? [] as $entry) {
                $spreadsheet = $this->saveSpreadsheet((array) $entry);
                $seen[] = $spreadsheet->id;
                $counts['spreadsheets']++;

                foreach ($entry['tabs'] ?? [] as $tabEntry) {
                    $counts['mappings'] += $this->saveTab($spreadsheet, (array) $tabEntry);
                    $counts['tabs']++;
                }
            }

            $removed = $prune ? Spreadsheet::whereNotIn('id', $seen)->delete() : 0;

            return new ImportResult(...$counts, removed: $removed);
        });
    }

    /** @param  array<string, mixed>  $entry */
    private function saveSpreadsheet(array $entry): Spreadsheet
    {
        $googleId = Spreadsheet::extractGoogleId((string) ($entry['spreadsheet_id'] ?? $entry['google_id'] ?? $entry['url'] ?? ''));

        if ($googleId === '') {
            throw ValidationException::withMessages(['spreadsheet_id' => 'Every spreadsheet needs a "spreadsheet_id".']);
        }

        return Spreadsheet::updateOrCreate(['google_id' => $googleId], [
            'name' => $entry['name'] ?? $googleId,
            'is_active' => $entry['active'] ?? true,
        ]);
    }

    /**
     * Saves the tab and replaces its mappings with the ones in the file.
     *
     * @param  array<string, mixed>  $entry
     * @return int number of mappings saved
     */
    private function saveTab(Spreadsheet $spreadsheet, array $entry): int
    {
        $tab = $spreadsheet->tabs()->updateOrCreate(['name' => $entry['name']], [
            'header_row' => $entry['header_row'] ?? 1,
            'is_active' => $entry['active'] ?? true,
        ]);

        $keep = [];
        foreach ($entry['mappings'] ?? [] as $mappingEntry) {
            $input = $this->normalizeMapping((array) $mappingEntry);
            $table = Str::lower(trim((string) $input['target_table']));

            try {
                Validator::make($input, MappingData::rules())->validate();
                $keep[] = $this->mappings->save(
                    $tab,
                    MappingData::fromArray($input),
                    $tab->mappings()->where('target_table', $table)->first(),
                )->mapping->id;
            } catch (ValidationException $e) {
                throw $this->withLocation($e, $spreadsheet, $tab, $table);
            }
        }

        $tab->mappings()->whereNotIn('id', $keep)->delete();

        return count($keep);
    }

    /**
     * Converts the file format ("table", "mode", "from"/"to") into the form format used by MappingData.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function normalizeMapping(array $entry): array
    {
        return [
            'target_table' => $entry['table'] ?? $entry['target_table'] ?? '',
            'sync_mode' => $entry['mode'] ?? $entry['sync_mode'] ?? SyncMode::Upsert->value,
            'prune_missing' => $entry['prune_missing'] ?? false,
            'skip_empty_rows' => $entry['skip_empty_rows'] ?? true,
            'is_active' => $entry['active'] ?? true,
            'columns' => $this->normalizeColumns((array) ($entry['columns'] ?? [])),
        ];
    }

    /**
     * Columns may be given as
     *   {"price": "product_price"}                                       (shorthand)
     *   {"price": {"to": "product_price", "type": "decimal", "key": false}}
     *   [{"from": "price", "to": "product_price", "type": "decimal"}]
     *
     * @param  array<int|string, mixed>  $columns
     * @return list<array<string, mixed>>
     */
    private function normalizeColumns(array $columns): array
    {
        $normalized = [];

        foreach ($columns as $key => $value) {
            if (is_string($value)) {
                $value = ['from' => $key, 'to' => $value];
            } elseif (is_string($key)) {
                $value['from'] ??= $key;
            }

            $normalized[] = [
                'source_column' => $value['from'] ?? $value['source_column'] ?? '',
                'target_column' => $value['to'] ?? $value['target_column'] ?? null,
                'data_type' => $value['type'] ?? $value['data_type'] ?? 'string',
                'date_format' => $value['date_format'] ?? $value['format'] ?? null,
                'is_key' => $value['key'] ?? $value['is_key'] ?? false,
            ];
        }

        return $normalized;
    }

    /** Prefixes every error with where it is in the file, e.g. "Sales EU / Orders / sales: target_table". */
    private function withLocation(ValidationException $e, Spreadsheet $spreadsheet, SheetTab $tab, string $table): ValidationException
    {
        $where = "{$spreadsheet->name} / {$tab->name} / {$table}";

        return ValidationException::withMessages(
            collect($e->errors())->mapWithKeys(fn ($messages, $key) => ["{$where}: {$key}" => $messages])->all()
        );
    }
}
