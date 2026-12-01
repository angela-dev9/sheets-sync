<?php

namespace App\Console\Commands;

use App\Services\Sheets\Config\ConfigImporter;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ImportConfigCommand extends Command
{
    protected $signature = 'sheets:config:import
        {file? : JSON config file (default: config("sheets.config_file"))}
        {--prune : Delete spreadsheets that are not present in the file}';

    protected $description = 'Import spreadsheets / tabs / column mappings from a JSON configuration file';

    public function handle(ConfigImporter $config): int
    {
        $file = $this->argument('file') ?: config('sheets.config_file');
        $path = str_starts_with($file, '/') ? $file : base_path($file);

        if (! is_file($path)) {
            $this->error("Config file not found: {$path}");

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            $this->error('Invalid JSON: '.json_last_error_msg());

            return self::FAILURE;
        }

        try {
            $result = $config->import($data, (bool) $this->option('prune'));
        } catch (ValidationException $e) {
            $this->error('Configuration is invalid, nothing was imported:');
            foreach ($e->errors() as $key => $messages) {
                $this->line("  - {$key}: ".implode(' ', $messages));
            }

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Imported %d spreadsheet(s), %d tab(s), %d table mapping(s)%s.',
            $result->spreadsheets, $result->tabs, $result->mappings,
            $this->option('prune') ? ", removed {$result->removed} spreadsheet(s)" : ''
        ));

        return self::SUCCESS;
    }
}
