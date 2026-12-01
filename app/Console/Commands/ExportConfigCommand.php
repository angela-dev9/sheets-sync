<?php

namespace App\Console\Commands;

use App\Services\Sheets\Config\ConfigExporter;
use Illuminate\Console\Command;

class ExportConfigCommand extends Command
{
    protected $signature = 'sheets:config:export {file? : Output path (default: print to stdout)}';

    protected $description = 'Export the current sync configuration as JSON';

    public function handle(ConfigExporter $config): int
    {
        $json = json_encode($config->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";

        if ($file = $this->argument('file')) {
            file_put_contents(str_starts_with($file, '/') ? $file : base_path($file), $json);
            $this->components->info("Configuration written to {$file}");
        } else {
            $this->output->write($json);
        }

        return self::SUCCESS;
    }
}
